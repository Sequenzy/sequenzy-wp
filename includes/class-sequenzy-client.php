<?php
/**
 * Sequenzy REST API v1 client.
 *
 * Wraps WordPress HTTP API (`wp_safe_remote_post`) with strict redirect
 * blocking (`redirection => 0`) and receipt validation.
 *
 * @package Sequenzy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sequenzy REST API client.
 */
class Sequenzy_Client {

	/**
	 * Base URL for Sequenzy REST API v1.
	 *
	 * @var string
	 */
	private $base_url;

	/**
	 * Explicit API key override (optional).
	 *
	 * @var string|null
	 */
	private $api_key_override;

	/**
	 * Constructor.
	 *
	 * @param string|null $api_key  Optional explicit API key override.
	 * @param string|null $base_url Optional base URL override.
	 */
	public function __construct( $api_key = null, $base_url = null ) {
		$this->api_key_override = is_string( $api_key ) ? trim( $api_key ) : null;
		$resolved_base          = is_string( $base_url ) && '' !== trim( $base_url )
			? trim( $base_url )
			: ( defined( 'SEQUENZY_API_BASE_URL' ) ? SEQUENZY_API_BASE_URL : 'https://api.sequenzy.com/api/v1' );
		$this->base_url         = rtrim( $resolved_base, '/' );
	}

	/**
	 * Resolve the active API key.
	 *
	 * Precedence:
	 * 1. Explicit constructor override (if non-empty)
	 * 2. `SEQUENZY_API_KEY` constant in wp-config.php
	 * 3. Saved `sequenzy_settings['api_key']` option
	 *
	 * @return string
	 */
	public function get_api_key() {
		if ( null !== $this->api_key_override && '' !== $this->api_key_override ) {
			return $this->api_key_override;
		}

		return Sequenzy_Settings::get_api_key();
	}

	/**
	 * Check whether an API key is configured.
	 *
	 * @return bool
	 */
	public function has_api_key() {
		return '' !== $this->get_api_key();
	}

	/**
	 * Send a transactional email via POST /api/v1/transactional/send.
	 *
	 * Strictly validates that the response has HTTP 2xx, `success === true`,
	 * and a non-empty string `emailSendId`.
	 *
	 * @param array       $payload         Transactional send request payload.
	 * @param string|null $idempotency_key Optional Idempotency-Key header.
	 * @return array|WP_Error Decoded response array on success, WP_Error on failure.
	 */
	public function send_transactional( array $payload, $idempotency_key = null ) {
		$extra_headers = array();
		if ( is_string( $idempotency_key ) && '' !== trim( $idempotency_key ) ) {
			$extra_headers['Idempotency-Key'] = trim( $idempotency_key );
		}

		$result = $this->post( '/transactional/send', $payload, $extra_headers, 15 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if (
			empty( $result['success'] ) ||
			true !== $result['success'] ||
			empty( $result['emailSendId'] ) ||
			! is_string( $result['emailSendId'] ) ||
			'' === trim( $result['emailSendId'] )
		) {
			return new WP_Error(
				'sequenzy_invalid_receipt',
				__( 'Sequenzy API did not return a valid emailSendId receipt.', 'sequenzy' ),
				array( 'response' => $result )
			);
		}

		return $result;
	}

	/**
	 * Create or update a subscriber via POST /api/v1/subscribers.
	 *
	 * @param array $payload Subscriber payload (`email`, `firstName`, `lastName`, `tags`, `lists`, `customAttributes`, `duplicateStrategy`).
	 * @return array|WP_Error Decoded response array on success, WP_Error on failure.
	 */
	public function upsert_subscriber( array $payload ) {
		if ( ! isset( $payload['duplicateStrategy'] ) ) {
			$payload['duplicateStrategy'] = 'merge';
		}

		$result = $this->post( '/subscribers', $payload, array(), 10 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! isset( $result['success'] ) || true !== $result['success'] ) {
			$message = isset( $result['error'] ) && is_string( $result['error'] )
				? $result['error']
				: __( 'Sequenzy subscriber sync failed.', 'sequenzy' );

			return new WP_Error(
				'sequenzy_subscriber_error',
				$message,
				array( 'response' => $result )
			);
		}

		return $result;
	}

	/**
	 * Trigger an event for a subscriber via POST /api/v1/subscribers/events.
	 *
	 * @param array $payload Event payload (`event`, `email`, `eventId`, `properties`).
	 * @return array|WP_Error Decoded response array on success, WP_Error on failure.
	 */
	public function trigger_event( array $payload ) {
		$result = $this->post( '/subscribers/events', $payload, array(), 10 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! isset( $result['success'] ) || true !== $result['success'] ) {
			$message = isset( $result['error'] ) && is_string( $result['error'] )
				? $result['error']
				: __( 'Sequenzy event trigger failed.', 'sequenzy' );

			return new WP_Error(
				'sequenzy_event_error',
				$message,
				array( 'response' => $result )
			);
		}

		return $result;
	}

	/**
	 * Perform an authenticated JSON POST request using wp_safe_remote_post.
	 *
	 * Always sets `redirection => 0` so Authorization headers can never be
	 * forwarded across redirects.
	 *
	 * @param string $path          Endpoint path relative to base URL.
	 * @param array  $payload       JSON-serializable body.
	 * @param array  $extra_headers Optional extra HTTP headers.
	 * @param int    $timeout       Request timeout in seconds.
	 * @return array|WP_Error
	 */
	protected function post( $path, array $payload, array $extra_headers = array(), $timeout = 15 ) {
		$api_key = $this->get_api_key();
		if ( '' === $api_key ) {
			return new WP_Error(
				'sequenzy_missing_api_key',
				__( 'Sequenzy API key is not configured.', 'sequenzy' )
			);
		}

		$encoded_body = wp_json_encode( $payload );
		if ( false === $encoded_body ) {
			return new WP_Error(
				'sequenzy_json_encode_error',
				__( 'Failed to encode Sequenzy API request body.', 'sequenzy' )
			);
		}

		$headers = array_merge(
			array(
				'Authorization' => 'Bearer ' . $api_key,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
				'User-Agent'    => 'sequenzy-wp/' . ( defined( 'SEQUENZY_VERSION' ) ? SEQUENZY_VERSION : '1.0.0' ) . '; WordPress',
			),
			$extra_headers
		);

		$url = $this->base_url . '/' . ltrim( (string) $path, '/' );

		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout'     => (int) $timeout,
				'redirection' => 0,
				'httpversion' => '1.1',
				'headers'     => $headers,
				'body'        => $encoded_body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = (string) wp_remote_retrieve_body( $response );
		$decoded     = '' !== $raw_body ? json_decode( $raw_body, true ) : null;

		if ( $status_code < 200 || $status_code >= 300 ) {
			$error_message = sprintf(
				/* translators: %d: HTTP status code returned by Sequenzy API. */
				__( 'Sequenzy API returned HTTP %d.', 'sequenzy' ),
				$status_code
			);

			if ( is_array( $decoded ) ) {
				if ( ! empty( $decoded['error'] ) && is_string( $decoded['error'] ) ) {
					$error_message = $decoded['error'];
				} elseif ( ! empty( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
					$error_message = $decoded['message'];
				}
			}

			return new WP_Error(
				'sequenzy_api_error',
				$error_message,
				array(
					'status' => $status_code,
					'body'   => $decoded,
				)
			);
		}

		if ( ! is_array( $decoded ) ) {
			return new WP_Error(
				'sequenzy_invalid_json',
				__( 'Sequenzy API returned a non-JSON response.', 'sequenzy' ),
				array(
					'status' => $status_code,
				)
			);
		}

		return $decoded;
	}
}
