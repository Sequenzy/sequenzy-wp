<?php
/**
 * Form lead capture integrations and `[sequenzy_form]` shortcode.
 *
 * Supports Contact Form 7, WPForms, Elementor Pro Forms, and Sequenzy hosted signup forms.
 *
 * @package Sequenzy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles form capture hooks and hosted form embeds.
 */
class Sequenzy_Forms {

	/**
	 * Sequenzy API client.
	 *
	 * @var Sequenzy_Client
	 */
	private $client;

	/**
	 * Counter for rendered hosted form embeds in the current request.
	 *
	 * @var int
	 */
	private static $embed_instance = 0;

	/**
	 * Constructor.
	 *
	 * @param Sequenzy_Client $client Sequenzy API client.
	 */
	public function __construct( Sequenzy_Client $client ) {
		$this->client = $client;
	}

	/**
	 * Register form plugin hooks and `[sequenzy_form]` shortcode.
	 */
	public function init() {
		// Gracefully active when these form plugins are installed.
		add_action( 'wpcf7_mail_sent', array( $this, 'handle_cf7_submission' ), 10, 1 );
		add_action( 'wpforms_process_complete', array( $this, 'handle_wpforms_submission' ), 10, 4 );
		add_action( 'elementor_pro/forms/new_record', array( $this, 'handle_elementor_submission' ), 10, 2 );

		// Sequenzy hosted signup form embed shortcode.
		add_shortcode( 'sequenzy_form', array( $this, 'render_form_shortcode' ) );
	}

	/**
	 * Reset shortcode instance counter (useful in tests).
	 */
	public static function reset_embed_counter() {
		self::$embed_instance = 0;
	}

	/**
	 * Capture lead from Contact Form 7 (`wpcf7_mail_sent`).
	 *
	 * @param object $contact_form WPCF7_ContactForm instance.
	 * @return bool True on successful sync, false otherwise.
	 */
	public function handle_cf7_submission( $contact_form ) {
		try {
			if ( ! $this->can_capture_forms() ) {
				return false;
			}

			if ( ! class_exists( 'WPCF7_Submission' ) ) {
				return false;
			}

			$submission = WPCF7_Submission::get_instance();
			if ( ! $submission || ! method_exists( $submission, 'get_posted_data' ) ) {
				return false;
			}

			$posted_data = $submission->get_posted_data();
			if ( ! is_array( $posted_data ) || empty( $posted_data ) ) {
				return false;
			}

			$email = $this->find_email_in_map(
				$posted_data,
				array( 'your-email', 'email', 'user_email', 'email-address', 'e-mail' )
			);
			if ( '' === $email ) {
				return false;
			}

			list( $first_name, $last_name ) = $this->extract_names_from_map( $posted_data );

			$custom_attributes = array(
				'source' => 'contact-form-7',
			);
			if ( is_object( $contact_form ) ) {
				if ( method_exists( $contact_form, 'id' ) ) {
					$custom_attributes['form_id'] = (string) $contact_form->id();
				}
				if ( method_exists( $contact_form, 'title' ) ) {
					$custom_attributes['form_title'] = sanitize_text_field( (string) $contact_form->title() );
				}
			}

			return $this->sync_lead( $email, $first_name, $last_name, array( 'cf7' ), $custom_attributes, 'contact-form-7' );
		} catch ( Throwable $e ) {
			$this->log_error( 'CF7 capture exception: ' . $e->getMessage(), null );
			return false;
		}
	}

	/**
	 * Capture lead from WPForms (`wpforms_process_complete`).
	 *
	 * @param array $fields    Processed fields.
	 * @param array $entry     Raw entry data.
	 * @param array $form_data Form configuration.
	 * @param int   $entry_id  Entry ID.
	 * @return bool True on successful sync, false otherwise.
	 */
	public function handle_wpforms_submission( $fields, $entry = array(), $form_data = array(), $entry_id = 0 ) {
		try {
			if ( ! $this->can_capture_forms() || ! is_array( $fields ) ) {
				return false;
			}

			$email      = '';
			$first_name = '';
			$last_name  = '';

			foreach ( $fields as $field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}
				$type  = isset( $field['type'] ) ? strtolower( (string) $field['type'] ) : '';
				$value = isset( $field['value'] ) ? trim( (string) $field['value'] ) : '';

				if ( '' === $email && ( 'email' === $type || ( '' !== $value && is_email( sanitize_email( $value ) ) ) ) ) {
					$candidate = sanitize_email( $value );
					if ( is_email( $candidate ) ) {
						$email = $candidate;
					}
				}

				if ( 'name' === $type ) {
					if ( ! empty( $field['first'] ) || ! empty( $field['last'] ) ) {
						$first_name = sanitize_text_field( (string) ( $field['first'] ?? '' ) );
						$last_name  = sanitize_text_field( (string) ( $field['last'] ?? '' ) );
					} elseif ( '' !== $value ) {
						list( $first_name, $last_name ) = $this->split_full_name( $value );
					}
				}
			}

			if ( '' === $email ) {
				return false;
			}

			$custom_attributes = array(
				'source' => 'wpforms',
			);
			if ( is_array( $form_data ) ) {
				if ( isset( $form_data['id'] ) ) {
					$custom_attributes['form_id'] = (string) $form_data['id'];
				}
				if ( isset( $form_data['settings']['form_title'] ) ) {
					$custom_attributes['form_title'] = sanitize_text_field( (string) $form_data['settings']['form_title'] );
				}
			}
			if ( absint( $entry_id ) > 0 ) {
				$custom_attributes['entry_id'] = (string) absint( $entry_id );
			}

			return $this->sync_lead( $email, $first_name, $last_name, array( 'wpforms' ), $custom_attributes, 'wpforms' );
		} catch ( Throwable $e ) {
			$this->log_error( 'WPForms capture exception: ' . $e->getMessage(), null );
			return false;
		}
	}

	/**
	 * Capture lead from Elementor Pro Forms (`elementor_pro/forms/new_record`).
	 *
	 * @param object $record  Elementor Form_Record instance.
	 * @param object $handler Elementor Ajax_Handler instance.
	 * @return bool True on successful sync, false otherwise.
	 */
	public function handle_elementor_submission( $record, $handler = null ) {
		try {
			if ( ! $this->can_capture_forms() || ! is_object( $record ) || ! method_exists( $record, 'get' ) ) {
				return false;
			}

			$raw_fields = $record->get( 'fields' );
			if ( ! is_array( $raw_fields ) || empty( $raw_fields ) ) {
				return false;
			}

			$email      = '';
			$flat_map   = array();

			foreach ( $raw_fields as $field_id => $field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}
				$type  = isset( $field['type'] ) ? strtolower( (string) $field['type'] ) : '';
				$value = isset( $field['value'] ) ? trim( (string) $field['value'] ) : '';
				$key   = is_string( $field_id ) ? strtolower( $field_id ) : '';

				if ( '' !== $key ) {
					$flat_map[ $key ] = $value;
				}
				if ( ! empty( $field['title'] ) && is_string( $field['title'] ) ) {
					$flat_map[ strtolower( trim( $field['title'] ) ) ] = $value;
				}

				if ( '' === $email && 'email' === $type ) {
					$candidate = sanitize_email( $value );
					if ( is_email( $candidate ) ) {
						$email = $candidate;
					}
				}
			}

			if ( '' === $email ) {
				$email = $this->find_email_in_map( $flat_map, array( 'email', 'your-email', 'user_email' ) );
			}

			if ( '' === $email ) {
				return false;
			}

			list( $first_name, $last_name ) = $this->extract_names_from_map( $flat_map );

			$custom_attributes = array(
				'source' => 'elementor-pro',
			);
			if ( method_exists( $record, 'get_form_settings' ) ) {
				$form_name = (string) $record->get_form_settings( 'form_name' );
				$form_id   = (string) $record->get_form_settings( 'id' );
				if ( '' !== $form_name ) {
					$custom_attributes['form_name'] = sanitize_text_field( $form_name );
				}
				if ( '' !== $form_id ) {
					$custom_attributes['form_id'] = sanitize_text_field( $form_id );
				}
			}

			return $this->sync_lead( $email, $first_name, $last_name, array( 'elementor-forms' ), $custom_attributes, 'elementor-pro' );
		} catch ( Throwable $e ) {
			$this->log_error( 'Elementor capture exception: ' . $e->getMessage(), null );
			return false;
		}
	}

	/**
	 * Render `[sequenzy_form id="..."]` shortcode for Sequenzy hosted signup forms.
	 *
	 * Enqueues Sequenzy's official hosted form embed script
	 * (`https://api.sequenzy.com/api/v1/forms/{formId}/embed.js`) via `wp_enqueue_script`
	 * and outputs a strictly escaped placeholder container `<div data-sequenzy-form="..."></div>`.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string Escaped HTML container, or empty string if form ID is missing/invalid.
	 */
	public function render_form_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => '',
				'class' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'sequenzy_form'
		);

		$form_id = trim( (string) $atts['id'] );
		if ( '' === $form_id || ! preg_match( '/^[A-Za-z0-9_-]{1,128}$/', $form_id ) ) {
			return '';
		}

		$classes = array( 'sequenzy-form-container' );
		$raw_cls = trim( (string) $atts['class'] );
		if ( '' !== $raw_cls ) {
			foreach ( preg_split( '/\s+/', $raw_cls ) as $token ) {
				$sanitized_class = sanitize_html_class( $token );
				if ( '' !== $sanitized_class ) {
					$classes[] = $sanitized_class;
				}
			}
		}

		$base_url = defined( 'SEQUENZY_API_BASE_URL' ) ? rtrim( (string) SEQUENZY_API_BASE_URL, '/' ) : 'https://api.sequenzy.com/api/v1';
		$src      = $base_url . '/forms/' . rawurlencode( $form_id ) . '/embed.js';

		++self::$embed_instance;
		$handle = 'sequenzy-form-' . self::$embed_instance;

		if ( function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script(
				$handle,
				esc_url_raw( $src ),
				array(),
				null,
				array(
					'strategy'  => 'async',
					'in_footer' => true,
				)
			);
		}

		return sprintf(
			'<div class="%s" data-sequenzy-form="%s"></div>',
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( $form_id )
		);
	}

	/**
	 * Check whether form capture is enabled and configured.
	 *
	 * @return bool
	 */
	private function can_capture_forms() {
		return Sequenzy_Settings::is_enabled( 'enable_forms' ) && $this->client->has_api_key();
	}

	/**
	 * Upsert a captured form lead into Sequenzy.
	 *
	 * @param string   $email             Validated email address.
	 * @param string   $first_name        Optional first name.
	 * @param string   $last_name         Optional last name.
	 * @param string[] $extra_tags        Integration-specific tags.
	 * @param array    $custom_attributes Custom attributes map.
	 * @param string   $provider          Source provider slug.
	 * @return bool
	 */
	private function sync_lead( $email, $first_name, $last_name, array $extra_tags, array $custom_attributes, $provider ) {
		$tags  = array_values( array_unique( array_merge( Sequenzy_Settings::get_default_tags(), $extra_tags ) ) );
		$lists = Sequenzy_Settings::get_default_list_ids();

		$payload = array(
			'email'             => $email,
			'tags'              => $tags,
			'customAttributes'  => $custom_attributes,
			'duplicateStrategy' => 'merge',
		);

		if ( '' !== $first_name ) {
			$payload['firstName'] = $first_name;
		}
		if ( '' !== $last_name ) {
			$payload['lastName'] = $last_name;
		}
		if ( ! empty( $lists ) ) {
			$payload['lists'] = $lists;
		}

		if ( function_exists( 'apply_filters' ) ) {
			$payload = (array) apply_filters( 'sequenzy_form_subscriber_payload', $payload, $provider );
		}

		$result = $this->client->upsert_subscriber( $payload );
		if ( is_wp_error( $result ) ) {
			$this->log_error( 'Form lead upsert failed (' . $provider . ')', $result );
			return false;
		}

		return true;
	}

	/**
	 * Search a key-value map for a valid email address.
	 *
	 * Checks preferred keys first, then scans remaining scalar values.
	 *
	 * @param array    $map            Key-value submission data.
	 * @param string[] $preferred_keys Preferred field names to check first.
	 * @return string Validated email address or empty string.
	 */
	private function find_email_in_map( array $map, array $preferred_keys ) {
		$lowered = array();
		foreach ( $map as $key => $val ) {
			$lowered[ strtolower( (string) $key ) ] = $val;
		}

		foreach ( $preferred_keys as $preferred ) {
			if ( isset( $lowered[ $preferred ] ) && is_scalar( $lowered[ $preferred ] ) ) {
				$candidate = sanitize_email( (string) $lowered[ $preferred ] );
				if ( is_email( $candidate ) ) {
					return $candidate;
				}
			}
		}

		foreach ( $map as $val ) {
			if ( is_scalar( $val ) ) {
				$candidate = sanitize_email( (string) $val );
				if ( '' !== $candidate && is_email( $candidate ) ) {
					return $candidate;
				}
			}
		}

		return '';
	}

	/**
	 * Extract first and last name from a form field map.
	 *
	 * @param array $map Key-value submission data.
	 * @return array{0:string,1:string} `[ $first_name, $last_name ]`.
	 */
	private function extract_names_from_map( array $map ) {
		$lowered = array();
		foreach ( $map as $key => $val ) {
			if ( is_scalar( $val ) ) {
				$lowered[ strtolower( (string) $key ) ] = trim( (string) $val );
			}
		}

		$first_name = '';
		$last_name  = '';

		foreach ( array( 'first-name', 'first_name', 'firstname', 'fname', 'your-first-name', 'first name' ) as $key ) {
			if ( ! empty( $lowered[ $key ] ) ) {
				$first_name = sanitize_text_field( $lowered[ $key ] );
				break;
			}
		}

		foreach ( array( 'last-name', 'last_name', 'lastname', 'lname', 'your-last-name', 'last name' ) as $key ) {
			if ( ! empty( $lowered[ $key ] ) ) {
				$last_name = sanitize_text_field( $lowered[ $key ] );
				break;
			}
		}

		if ( '' === $first_name && '' === $last_name ) {
			foreach ( array( 'your-name', 'name', 'full-name', 'full_name', 'fullname' ) as $key ) {
				if ( ! empty( $lowered[ $key ] ) ) {
					return $this->split_full_name( $lowered[ $key ] );
				}
			}
		}

		return array( $first_name, $last_name );
	}

	/**
	 * Split a full name string into first and last name components.
	 *
	 * @param string $full_name Raw full name string.
	 * @return array{0:string,1:string}
	 */
	private function split_full_name( $full_name ) {
		$cleaned = sanitize_text_field( trim( (string) $full_name ) );
		if ( '' === $cleaned ) {
			return array( '', '' );
		}

		$parts = preg_split( '/\s+/', $cleaned, 2 );
		$first = isset( $parts[0] ) ? $parts[0] : '';
		$last  = isset( $parts[1] ) ? $parts[1] : '';

		return array( $first, $last );
	}

	/**
	 * Record non-blocking form sync errors without breaking form submissions.
	 *
	 * @param string        $message Context message.
	 * @param WP_Error|null $error   Optional WP_Error instance.
	 */
	private function log_error( $message, $error ) {
		if ( function_exists( 'do_action' ) ) {
			do_action( 'sequenzy_form_sync_error', $message, $error );
		}
	}
}
