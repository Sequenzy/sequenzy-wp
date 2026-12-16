<?php
/**
 * WordPress `pre_wp_mail` transactional email router for Sequenzy.
 *
 * Routes WordPress `wp_mail()` calls through POST /api/v1/transactional/send.
 *
 * @package Sequenzy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles `pre_wp_mail` interception and payload mapping.
 */
class Sequenzy_Mailer {

	/**
	 * Maximum attachments accepted by Sequenzy API.
	 *
	 * @var int
	 */
	const MAX_ATTACHMENTS = 10;

	/**
	 * Maximum total raw attachment bytes (15 MB) accepted by Sequenzy API.
	 *
	 * @var int
	 */
	const MAX_TOTAL_ATTACHMENT_BYTES = 15728640;

	/**
	 * Maximum recipients per address field (`to`, `cc`, `bcc`).
	 *
	 * @var int
	 */
	const MAX_RECIPIENTS_PER_FIELD = 50;

	/**
	 * Sequenzy API client.
	 *
	 * @var Sequenzy_Client
	 */
	private $client;

	/**
	 * Constructor.
	 *
	 * @param Sequenzy_Client $client Sequenzy API client.
	 */
	public function __construct( Sequenzy_Client $client ) {
		$this->client = $client;
	}

	/**
	 * Hook into WordPress `pre_wp_mail`.
	 */
	public function init() {
		add_filter( 'pre_wp_mail', array( $this, 'filter_pre_wp_mail' ), 10, 2 );
	}

	/**
	 * Intercept `wp_mail()` and send via Sequenzy when enabled and configured.
	 *
	 * @param null|bool $return Existing short-circuit return value.
	 * @param array     $atts   `wp_mail()` arguments (`to`, `subject`, `message`, `headers`, `attachments`).
	 * @return null|bool Null to pass through, true on verified send, false on failure.
	 */
	public function filter_pre_wp_mail( $return, $atts ) {
		if ( null !== $return ) {
			return $return;
		}

		if ( ! Sequenzy_Settings::is_enabled( 'enable_wp_mail' ) ) {
			return null;
		}

		if ( ! $this->client->has_api_key() ) {
			return null;
		}

		if ( ! is_array( $atts ) ) {
			$atts = array();
		}

		$to          = isset( $atts['to'] ) ? $atts['to'] : '';
		$subject     = isset( $atts['subject'] ) ? (string) $atts['subject'] : '';
		$message     = isset( $atts['message'] ) ? (string) $atts['message'] : '';
		$headers     = isset( $atts['headers'] ) ? $atts['headers'] : array();
		$attachments = isset( $atts['attachments'] ) ? $atts['attachments'] : array();

		$parsed_headers = $this->parse_headers( $headers );
		$to_emails      = $this->parse_email_list( $to );

		$mail_data = array(
			'to'          => $to_emails,
			'subject'     => $subject,
			'message'     => $message,
			'headers'     => $headers,
			'attachments' => $attachments,
		);

		if ( empty( $to_emails ) ) {
			$error = new WP_Error(
				'sequenzy_invalid_recipients',
				__( 'No valid recipient email addresses were provided to wp_mail().', 'sequenzy' ),
				$mail_data
			);
			do_action( 'wp_mail_failed', $error );
			return false;
		}

		if ( count( $to_emails ) > self::MAX_RECIPIENTS_PER_FIELD ) {
			$error = new WP_Error(
				'sequenzy_too_many_recipients',
				__( 'Sequenzy accepts at most 50 recipients in the To field.', 'sequenzy' ),
				$mail_data
			);
			do_action( 'wp_mail_failed', $error );
			return false;
		}

		$content_type = $parsed_headers['content_type'];
		if ( function_exists( 'apply_filters' ) ) {
			$content_type = (string) apply_filters( 'wp_mail_content_type', $content_type );
		}

		$html_body = $this->format_body( $message, $content_type );

		$payload = array(
			'to'      => 1 === count( $to_emails ) ? $to_emails[0] : $to_emails,
			'subject' => '' !== trim( $subject ) ? $subject : __( '(No subject)', 'sequenzy' ),
			'body'    => $html_body,
		);

		$configured_from = Sequenzy_Settings::get_formatted_from();
		$force_from      = Sequenzy_Settings::is_enabled( 'force_from' );

		if ( $force_from && '' !== $configured_from ) {
			$payload['from'] = $configured_from;
		} elseif ( '' !== $parsed_headers['from'] ) {
			$payload['from'] = $parsed_headers['from'];
		} elseif ( '' !== $configured_from ) {
			$payload['from'] = $configured_from;
		}

		if ( '' !== $parsed_headers['reply_to'] ) {
			$payload['replyTo'] = $parsed_headers['reply_to'];
		}

		if ( ! empty( $parsed_headers['cc'] ) ) {
			if ( count( $parsed_headers['cc'] ) > self::MAX_RECIPIENTS_PER_FIELD ) {
				$error = new WP_Error(
					'sequenzy_too_many_cc',
					__( 'Sequenzy accepts at most 50 recipients in the Cc field.', 'sequenzy' ),
					$mail_data
				);
				do_action( 'wp_mail_failed', $error );
				return false;
			}
			$payload['cc'] = 1 === count( $parsed_headers['cc'] ) ? $parsed_headers['cc'][0] : $parsed_headers['cc'];
		}

		if ( ! empty( $parsed_headers['bcc'] ) ) {
			if ( count( $parsed_headers['bcc'] ) > self::MAX_RECIPIENTS_PER_FIELD ) {
				$error = new WP_Error(
					'sequenzy_too_many_bcc',
					__( 'Sequenzy accepts at most 50 recipients in the Bcc field.', 'sequenzy' ),
					$mail_data
				);
				do_action( 'wp_mail_failed', $error );
				return false;
			}
			$payload['bcc'] = 1 === count( $parsed_headers['bcc'] ) ? $parsed_headers['bcc'][0] : $parsed_headers['bcc'];
		}

		$prepared_attachments = $this->prepare_attachments( $attachments );
		if ( is_wp_error( $prepared_attachments ) ) {
			$prepared_attachments->add_data( $mail_data );
			do_action( 'wp_mail_failed', $prepared_attachments );
			return false;
		}
		if ( ! empty( $prepared_attachments ) ) {
			$payload['attachments'] = $prepared_attachments;
		}

		if ( ! empty( $parsed_headers['extra'] ) ) {
			$payload['headers'] = $parsed_headers['extra'];
		}

		$result = $this->client->send_transactional( $payload );
		if ( is_wp_error( $result ) ) {
			$error = new WP_Error(
				$result->get_error_code(),
				$result->get_error_message(),
				array_merge(
					$mail_data,
					array( 'sequenzy_error_data' => $result->get_error_data() )
				)
			);
			do_action( 'wp_mail_failed', $error );
			return false;
		}

		do_action( 'wp_mail_succeeded', $mail_data );
		do_action( 'sequenzy_mail_sent', $result, $payload, $atts );

		return true;
	}

	/**
	 * Convert plain text messages into escaped `<pre>` HTML, or return HTML directly.
	 *
	 * @param string $message      Raw email body.
	 * @param string $content_type MIME content type (e.g. `text/html`, `text/plain`).
	 * @return string Non-empty HTML string for Sequenzy `body`.
	 */
	public function format_body( $message, $content_type ) {
		$normalized_type = strtolower( trim( strtok( (string) $content_type, ';' ) ?: 'text/plain' ) );

		if ( 'text/html' === $normalized_type ) {
			return '' !== $message ? $message : '<p></p>';
		}

		$escaped = htmlspecialchars( (string) $message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		return '<pre style="font-family:inherit;white-space:pre-wrap;margin:0;">' . $escaped . '</pre>';
	}

	/**
	 * Parse `wp_mail()` headers (string or array).
	 *
	 * @param string|array $headers Raw headers.
	 * @return array{from:string,reply_to:string,cc:string[],bcc:string[],content_type:string,extra:array<string,string>}
	 */
	public function parse_headers( $headers ) {
		$parsed = array(
			'from'         => '',
			'reply_to'     => '',
			'cc'           => array(),
			'bcc'          => array(),
			'content_type' => 'text/plain',
			'extra'        => array(),
		);

		if ( empty( $headers ) ) {
			return $parsed;
		}

		if ( ! is_array( $headers ) ) {
			$lines = explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) );
		} else {
			$lines = array();
			foreach ( $headers as $header ) {
				foreach ( explode( "\n", str_replace( "\r\n", "\n", (string) $header ) ) as $line ) {
					$lines[] = $line;
				}
			}
		}

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}

			list( $name, $value ) = explode( ':', $line, 2 );
			$name                 = trim( $name );
			$value                = trim( str_replace( array( "\r", "\n" ), '', $value ) );
			$lower_name           = strtolower( $name );

			switch ( $lower_name ) {
				case 'from':
					$formatted = $this->sanitize_mailbox_header( $value );
					if ( '' !== $formatted ) {
						$parsed['from'] = $formatted;
					}
					break;

				case 'reply-to':
					$first = $this->extract_first_mailbox_header( $value );
					if ( '' !== $first ) {
						$parsed['reply_to'] = $first;
					}
					break;

				case 'cc':
					$parsed['cc'] = array_values(
						array_unique( array_merge( $parsed['cc'], $this->parse_email_list( $value ) ) )
					);
					break;

				case 'bcc':
					$parsed['bcc'] = array_values(
						array_unique( array_merge( $parsed['bcc'], $this->parse_email_list( $value ) ) )
					);
					break;

				case 'content-type':
					if ( '' !== $value ) {
						$parsed['content_type'] = $value;
					}
					break;

				default:
					if ( '' !== $name && '' !== $value ) {
						$parsed['extra'][ $name ] = $value;
					}
					break;
			}
		}

		return $parsed;
	}

	/**
	 * Parse string or array recipients into deduplicated bare email addresses.
	 *
	 * Sequenzy API validates `to`, `cc`, and `bcc` as bare email strings.
	 *
	 * @param string|array $raw_recipients Raw recipients from `wp_mail()` or headers.
	 * @return string[]
	 */
	public function parse_email_list( $raw_recipients ) {
		$items = array();
		if ( is_array( $raw_recipients ) ) {
			foreach ( $raw_recipients as $recipient ) {
				if ( is_string( $recipient ) ) {
					$items = array_merge( $items, $this->split_address_list( $recipient ) );
				}
			}
		} elseif ( is_string( $raw_recipients ) ) {
			$items = $this->split_address_list( $raw_recipients );
		}

		$emails = array();
		foreach ( $items as $item ) {
			$address = $this->extract_bare_email( $item );
			if ( '' !== $address && ! in_array( $address, $emails, true ) ) {
				$emails[] = $address;
			}
		}

		return $emails;
	}

	/**
	 * Split a comma-separated email list while respecting quoted display names and angle brackets.
	 *
	 * @param string $input Raw address list string.
	 * @return string[]
	 */
	public function split_address_list( $input ) {
		$input       = trim( (string) $input );
		$length      = strlen( $input );
		$parts       = array();
		$current     = '';
		$in_quotes   = false;
		$in_brackets = false;
		$escaped     = false;

		for ( $i = 0; $i < $length; $i++ ) {
			$char = $input[ $i ];

			if ( $escaped ) {
				$current .= $char;
				$escaped  = false;
				continue;
			}

			if ( '\\' === $char && $in_quotes ) {
				$current .= $char;
				$escaped  = true;
				continue;
			}

			if ( '"' === $char ) {
				$in_quotes = ! $in_quotes;
				$current  .= $char;
				continue;
			}

			if ( ! $in_quotes ) {
				if ( '<' === $char ) {
					$in_brackets = true;
				} elseif ( '>' === $char ) {
					$in_brackets = false;
				} elseif ( ',' === $char && ! $in_brackets ) {
					$trimmed = trim( $current );
					if ( '' !== $trimmed ) {
						$parts[] = $trimmed;
					}
					$current = '';
					continue;
				}
			}

			$current .= $char;
		}

		$trimmed = trim( $current );
		if ( '' !== $trimmed ) {
			$parts[] = $trimmed;
		}

		return $parts;
	}

	/**
	 * Extract and validate a bare email address from `"Name <email>"` or `"email"`.
	 *
	 * @param string $mailbox Mailbox string.
	 * @return string Valid email address, or empty string if invalid.
	 */
	private function extract_bare_email( $mailbox ) {
		$mailbox = trim( str_replace( array( "\r", "\n" ), '', (string) $mailbox ) );
		if ( '' === $mailbox ) {
			return '';
		}

		if ( preg_match( '/<([^<>]+)>/', $mailbox, $matches ) ) {
			$candidate = trim( $matches[1] );
		} else {
			$candidate = $mailbox;
		}

		$candidate = sanitize_email( $candidate );
		return is_email( $candidate ) ? $candidate : '';
	}

	/**
	 * Sanitize a single mailbox header value (`"Name <email>"` or `"email"`).
	 *
	 * @param string $value Raw header value.
	 * @return string
	 */
	private function sanitize_mailbox_header( $value ) {
		$value = trim( str_replace( array( "\r", "\n" ), '', (string) $value ) );
		$email = $this->extract_bare_email( $value );
		if ( '' === $email ) {
			return '';
		}

		if ( preg_match( '/^(.*)<([^<>]+)>$/', $value, $matches ) ) {
			$display_name = trim( $matches[1] );
			if ( '' !== $display_name ) {
				return sprintf( '%s <%s>', $display_name, $email );
			}
		}

		return $email;
	}

	/**
	 * Extract the first valid mailbox from a potentially comma-separated header (e.g. Reply-To).
	 *
	 * @param string $value Raw header value.
	 * @return string
	 */
	private function extract_first_mailbox_header( $value ) {
		foreach ( $this->split_address_list( $value ) as $item ) {
			$sanitized = $this->sanitize_mailbox_header( $item );
			if ( '' !== $sanitized ) {
				return $sanitized;
			}
		}
		return '';
	}

	/**
	 * Read and Base64-encode `wp_mail()` attachments for Sequenzy API.
	 *
	 * @param string|array $attachments File path(s) passed to `wp_mail()`.
	 * @return array|WP_Error List of `{filename, content, contentType}` arrays, or WP_Error.
	 */
	public function prepare_attachments( $attachments ) {
		if ( empty( $attachments ) ) {
			return array();
		}

		$paths = array();
		if ( ! is_array( $attachments ) ) {
			$raw_lines = explode( "\n", str_replace( "\r\n", "\n", (string) $attachments ) );
			foreach ( $raw_lines as $line ) {
				$trimmed = trim( $line );
				if ( '' !== $trimmed ) {
					$paths[] = array(
						'filename' => '',
						'path'     => $trimmed,
					);
				}
			}
		} else {
			foreach ( $attachments as $key => $path ) {
				if ( ! is_string( $path ) || '' === trim( $path ) ) {
					continue;
				}
				$paths[] = array(
					'filename' => is_string( $key ) && '' !== trim( $key ) ? basename( trim( $key ) ) : '',
					'path'     => trim( $path ),
				);
			}
		}

		if ( empty( $paths ) ) {
			return array();
		}

		if ( count( $paths ) > self::MAX_ATTACHMENTS ) {
			return new WP_Error(
				'sequenzy_too_many_attachments',
				__( 'Sequenzy supports at most 10 attachments per email.', 'sequenzy' )
			);
		}

		$prepared    = array();
		$total_bytes = 0;

		foreach ( $paths as $entry ) {
			$file_path = $entry['path'];
			if ( ! is_file( $file_path ) || ! is_readable( $file_path ) ) {
				return new WP_Error(
					'sequenzy_unreadable_attachment',
					sprintf(
						/* translators: %s: Attachment filename. */
						__( 'Attachment file is missing or unreadable: %s', 'sequenzy' ),
						basename( $file_path )
					)
				);
			}

			$contents = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $contents ) {
				return new WP_Error(
					'sequenzy_attachment_read_failed',
					sprintf(
						/* translators: %s: Attachment filename. */
						__( 'Failed to read attachment file: %s', 'sequenzy' ),
						basename( $file_path )
					)
				);
			}

			$total_bytes += strlen( $contents );
			if ( $total_bytes > self::MAX_TOTAL_ATTACHMENT_BYTES ) {
				return new WP_Error(
					'sequenzy_attachments_too_large',
					__( 'Total email attachment size exceeds Sequenzy limit of 15 MB.', 'sequenzy' )
				);
			}

			$filename     = '' !== $entry['filename'] ? $entry['filename'] : basename( $file_path );
			$content_type = $this->detect_mime_type( $file_path, $filename );

			$prepared[] = array(
				'filename'    => $filename,
				'content'     => base64_encode( $contents ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'contentType' => $content_type,
			);
		}

		return $prepared;
	}

	/**
	 * Detect MIME content type for an attachment file.
	 *
	 * @param string $file_path Full filesystem path.
	 * @param string $filename  Attachment filename.
	 * @return string
	 */
	private function detect_mime_type( $file_path, $filename ) {
		if ( function_exists( 'wp_check_filetype' ) ) {
			$filetype = wp_check_filetype( $filename );
			if ( ! empty( $filetype['type'] ) && is_string( $filetype['type'] ) ) {
				return $filetype['type'];
			}
		}

		if ( function_exists( 'mime_content_type' ) ) {
			$detected = @mime_content_type( $file_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_string( $detected ) && '' !== $detected ) {
				return $detected;
			}
		}

		return 'application/octet-stream';
	}
}
