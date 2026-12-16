<?php
/**
 * Admin settings page and configuration helpers for Sequenzy.
 *
 * @package Sequenzy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages plugin settings under Settings -> Sequenzy.
 */
class Sequenzy_Settings {

	/**
	 * WordPress option key storing plugin settings.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'sequenzy_settings';

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'sequenzy';

	/**
	 * Nonce action for the Send Test Email form.
	 *
	 * @var string
	 */
	const TEST_EMAIL_NONCE_ACTION = 'sequenzy_send_test_email';

	/**
	 * Nonce field name for the Send Test Email form.
	 *
	 * @var string
	 */
	const TEST_EMAIL_NONCE_FIELD = 'sequenzy_test_email_nonce';

	/**
	 * Sequenzy API client.
	 *
	 * @var Sequenzy_Client
	 */
	private $client;

	/**
	 * Constructor.
	 *
	 * @param Sequenzy_Client $client Sequenzy API client instance.
	 */
	public function __construct( Sequenzy_Client $client ) {
		$this->client = $client;
	}

	/**
	 * Register WordPress admin hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_sequenzy_send_test_email', array( $this, 'handle_send_test_email' ) );

		if ( defined( 'SEQUENZY_PLUGIN_BASENAME' ) ) {
			add_filter( 'plugin_action_links_' . SEQUENZY_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
		}
	}

	/**
	 * Default option values.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'api_key'            => '',
			'from_email'         => '',
			'from_name'          => '',
			'force_from'         => false,
			'enable_wp_mail'     => true,
			'enable_woocommerce' => true,
			'enable_forms'       => true,
			'default_tags'       => '',
			'default_list_ids'   => '',
		);
	}

	/**
	 * Retrieve merged plugin options.
	 *
	 * @return array
	 */
	public static function get_options() {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return array_merge( self::get_defaults(), $saved );
	}

	/**
	 * Check whether SEQUENZY_API_KEY constant is defined and non-empty.
	 *
	 * @return bool
	 */
	public static function is_api_key_constant_defined() {
		return defined( 'SEQUENZY_API_KEY' ) && is_string( SEQUENZY_API_KEY ) && '' !== trim( SEQUENZY_API_KEY );
	}

	/**
	 * Retrieve the active API key (wp-config.php constant overrides database option).
	 *
	 * @return string
	 */
	public static function get_api_key() {
		if ( self::is_api_key_constant_defined() ) {
			return trim( SEQUENZY_API_KEY );
		}

		$options = self::get_options();
		return isset( $options['api_key'] ) && is_string( $options['api_key'] ) ? trim( $options['api_key'] ) : '';
	}

	/**
	 * Return whether a boolean feature toggle is enabled.
	 *
	 * @param string $key Setting key (`enable_wp_mail`, `enable_woocommerce`, `enable_forms`, `force_from`).
	 * @return bool
	 */
	public static function is_enabled( $key ) {
		$options = self::get_options();
		return ! empty( $options[ $key ] );
	}

	/**
	 * Parse comma-separated default signup tags into a clean array.
	 *
	 * @return string[]
	 */
	public static function get_default_tags() {
		$options = self::get_options();
		return self::parse_csv_list( isset( $options['default_tags'] ) ? (string) $options['default_tags'] : '' );
	}

	/**
	 * Parse comma-separated default Sequenzy list IDs into a clean array.
	 *
	 * @return string[]
	 */
	public static function get_default_list_ids() {
		$options = self::get_options();
		return self::parse_csv_list( isset( $options['default_list_ids'] ) ? (string) $options['default_list_ids'] : '' );
	}

	/**
	 * Build a formatted From address ("Name <email>" or "email") from settings.
	 *
	 * @return string Empty string if no valid From Email is configured.
	 */
	public static function get_formatted_from() {
		$options    = self::get_options();
		$from_email = isset( $options['from_email'] ) ? trim( (string) $options['from_email'] ) : '';
		if ( '' === $from_email || ! is_email( $from_email ) ) {
			return '';
		}

		$from_name = isset( $options['from_name'] ) ? trim( (string) $options['from_name'] ) : '';
		$from_name = str_replace( array( "\r", "\n" ), '', $from_name );

		if ( '' === $from_name ) {
			return $from_email;
		}

		if ( preg_match( '/[",;<>]/', $from_name ) ) {
			$from_name = '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $from_name ) . '"';
		}

		return sprintf( '%s <%s>', $from_name, $from_email );
	}

	/**
	 * Parse a comma-separated string into unique, non-empty trimmed tokens.
	 *
	 * @param string $value Raw CSV string.
	 * @return string[]
	 */
	public static function parse_csv_list( $value ) {
		$parts = explode( ',', (string) $value );
		$clean = array();
		foreach ( $parts as $part ) {
			$trimmed = trim( $part );
			if ( '' !== $trimmed && ! in_array( $trimmed, $clean, true ) ) {
				$clean[] = $trimmed;
			}
		}
		return $clean;
	}

	/**
	 * Add a Settings link on the Plugins list screen.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function add_plugin_action_links( $links ) {
		$settings_url  = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $settings_url ),
			esc_html__( 'Settings', 'sequenzy' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Register Settings -> Sequenzy menu item.
	 */
	public function register_menu_page() {
		add_options_page(
			__( 'Sequenzy Settings', 'sequenzy' ),
			__( 'Sequenzy', 'sequenzy' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register option group and sanitization callback.
	 */
	public function register_settings() {
		register_setting(
			'sequenzy_settings_group',
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::get_defaults(),
			)
		);
	}

	/**
	 * Sanitize submitted settings before saving to WordPress options.
	 *
	 * @param mixed $input Raw submitted settings array.
	 * @return array Sanitized settings.
	 */
	public function sanitize_settings( $input ) {
		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$existing = self::get_options();
		$clean    = self::get_defaults();

		// Preserve stored API key when blank unless explicitly cleared; never copy wp-config constant into DB.
		if ( self::is_api_key_constant_defined() ) {
			$clean['api_key'] = $existing['api_key'];
		} elseif ( ! empty( $input['clear_api_key'] ) ) {
			$clean['api_key'] = '';
		} elseif ( isset( $input['api_key'] ) && '' !== trim( (string) $input['api_key'] ) ) {
			$clean['api_key'] = sanitize_text_field( (string) $input['api_key'] );
		} else {
			$clean['api_key'] = $existing['api_key'];
		}

		$raw_from_email = isset( $input['from_email'] ) ? trim( (string) $input['from_email'] ) : '';
		if ( '' !== $raw_from_email ) {
			$sanitized_email = sanitize_email( $raw_from_email );
			if ( is_email( $sanitized_email ) ) {
				$clean['from_email'] = $sanitized_email;
			} elseif ( function_exists( 'add_settings_error' ) ) {
				add_settings_error(
					self::OPTION_NAME,
					'sequenzy_invalid_from_email',
					__( 'Please enter a valid From Email address.', 'sequenzy' ),
					'error'
				);
				$clean['from_email'] = $existing['from_email'];
			}
		}

		$clean['from_name'] = isset( $input['from_name'] )
			? str_replace( array( "\r", "\n" ), '', sanitize_text_field( (string) $input['from_name'] ) )
			: '';

		$clean['force_from']         = ! empty( $input['force_from'] );
		$clean['enable_wp_mail']     = ! empty( $input['enable_wp_mail'] );
		$clean['enable_woocommerce'] = ! empty( $input['enable_woocommerce'] );
		$clean['enable_forms']       = ! empty( $input['enable_forms'] );

		$raw_tags                = isset( $input['default_tags'] ) ? sanitize_text_field( (string) $input['default_tags'] ) : '';
		$clean['default_tags']   = implode( ', ', self::parse_csv_list( $raw_tags ) );

		$raw_lists                 = isset( $input['default_list_ids'] ) ? sanitize_text_field( (string) $input['default_list_ids'] ) : '';
		$clean['default_list_ids'] = implode( ', ', self::parse_csv_list( $raw_lists ) );

		return $clean;
	}

	/**
	 * Send a test transactional email via Sequenzy.
	 *
	 * @param string $recipient_email Validated recipient email address.
	 * @return array|WP_Error API response array on success, WP_Error on failure.
	 */
	public function send_test_email( $recipient_email ) {
		$to = sanitize_email( (string) $recipient_email );
		if ( '' === $to || ! is_email( $to ) ) {
			return new WP_Error(
				'sequenzy_invalid_test_recipient',
				__( 'Please enter a valid recipient email address for the test email.', 'sequenzy' )
			);
		}

		$site_name = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'WordPress';
		$site_url  = function_exists( 'home_url' ) ? (string) home_url() : '';

		$payload = array(
			'to'      => $to,
			'subject' => sprintf(
				/* translators: %s: WordPress site name. */
				__( 'Sequenzy test email from %s', 'sequenzy' ),
				'' !== $site_name ? $site_name : 'WordPress'
			),
			'body'    => sprintf(
				'<p>%s</p><p>%s</p>',
				esc_html__( 'This is a test transactional email sent from your WordPress site via Sequenzy.', 'sequenzy' ),
				'' !== $site_url
					? sprintf(
						/* translators: %s: Site URL. */
						esc_html__( 'Site: %s', 'sequenzy' ),
						esc_html( $site_url )
					)
					: esc_html__( 'Your Sequenzy WordPress integration is working.', 'sequenzy' )
			),
		);

		$from = self::get_formatted_from();
		if ( '' !== $from ) {
			$payload['from'] = $from;
		}

		return $this->client->send_transactional( $payload );
	}

	/**
	 * Handle admin-post submission for "Send Test Email".
	 *
	 * Enforces `manage_options` capability and CSRF nonce verification.
	 *
	 * @return array|WP_Error|void Result when called in test context without redirect exit.
	 */
	public function handle_send_test_email() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to send test emails.', 'sequenzy' ),
				esc_html__( 'Forbidden', 'sequenzy' ),
				array( 'response' => 403 )
			);
			return;
		}

		check_admin_referer( self::TEST_EMAIL_NONCE_ACTION, self::TEST_EMAIL_NONCE_FIELD );

		$raw_to = isset( $_POST['sequenzy_test_email_to'] )
			? sanitize_email( wp_unslash( (string) $_POST['sequenzy_test_email_to'] ) )
			: '';

		$result = $this->send_test_email( $raw_to );

		if ( is_wp_error( $result ) ) {
			$notice = array(
				'type'    => 'error',
				'message' => sprintf(
					/* translators: %s: Error message returned when sending test email. */
					__( 'Test email failed: %s', 'sequenzy' ),
					$result->get_error_message()
				),
			);
		} else {
			$notice = array(
				'type'    => 'success',
				'message' => sprintf(
					/* translators: 1: Recipient email address, 2: Sequenzy emailSendId receipt. */
					__( 'Test email sent to %1$s (Receipt ID: %2$s).', 'sequenzy' ),
					$raw_to,
					$result['emailSendId']
				),
			);
		}

		set_transient( 'sequenzy_test_email_notice', $notice, 60 );

		$redirect_url = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		wp_safe_redirect( $redirect_url );

		if ( ! defined( 'SEQUENZY_RUNNING_TESTS' ) || ! SEQUENZY_RUNNING_TESTS ) {
			exit;
		}

		return $result;
	}

	/**
	 * Mask an API key so only its last 4 characters are shown in admin UI hints.
	 *
	 * @param string $api_key Stored API key.
	 * @return string
	 */
	public static function mask_api_key( $api_key ) {
		$trimmed = trim( (string) $api_key );
		if ( '' === $trimmed ) {
			return '';
		}
		if ( strlen( $trimmed ) <= 4 ) {
			return str_repeat( '*', strlen( $trimmed ) );
		}
		return '••••••••' . substr( $trimmed, -4 );
	}

	/**
	 * Render the Settings -> Sequenzy admin page.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$options           = self::get_options();
		$constant_defined  = self::is_api_key_constant_defined();
		$has_saved_db_key  = ! empty( $options['api_key'] );
		$test_email_notice = get_transient( 'sequenzy_test_email_notice' );
		if ( false !== $test_email_notice ) {
			delete_transient( 'sequenzy_test_email_notice' );
		}

		$default_test_recipient = '';
		if ( function_exists( 'wp_get_current_user' ) ) {
			$current_user = wp_get_current_user();
			if ( $current_user && ! empty( $current_user->user_email ) ) {
				$default_test_recipient = (string) $current_user->user_email;
			}
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Sequenzy Settings', 'sequenzy' ); ?></h1>

			<?php if ( is_array( $test_email_notice ) && ! empty( $test_email_notice['message'] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( 'success' === ( $test_email_notice['type'] ?? '' ) ? 'success' : 'error' ); ?> is-dismissible">
					<p><?php echo esc_html( (string) $test_email_notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'sequenzy_settings_group' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="sequenzy_api_key"><?php echo esc_html__( 'API Key', 'sequenzy' ); ?></label>
						</th>
						<td>
							<?php if ( $constant_defined ) : ?>
								<input
									type="text"
									id="sequenzy_api_key"
									class="regular-text"
									value="<?php echo esc_attr__( 'Defined via SEQUENZY_API_KEY in wp-config.php', 'sequenzy' ); ?>"
									disabled="disabled"
								/>
								<p class="description">
									<?php echo esc_html__( 'Your Sequenzy API key is securely configured via the SEQUENZY_API_KEY constant in wp-config.php.', 'sequenzy' ); ?>
								</p>
							<?php else : ?>
								<input
									type="password"
									id="sequenzy_api_key"
									name="<?php echo esc_attr( self::OPTION_NAME ); ?>[api_key]"
									class="regular-text"
									value=""
									autocomplete="new-password"
									placeholder="<?php echo esc_attr( $has_saved_db_key ? self::mask_api_key( $options['api_key'] ) : __( 'Enter your Sequenzy API key', 'sequenzy' ) ); ?>"
								/>
								<?php if ( $has_saved_db_key ) : ?>
									<p class="description">
										<?php echo esc_html__( 'An API key is currently saved. Leave blank to keep the existing key, or enter a new key to replace it.', 'sequenzy' ); ?>
									</p>
									<label>
										<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[clear_api_key]" value="1" />
										<?php echo esc_html__( 'Remove saved API key', 'sequenzy' ); ?>
									</label>
								<?php else : ?>
									<p class="description">
										<?php echo esc_html__( 'Paste your Sequenzy API key, or define SEQUENZY_API_KEY in wp-config.php.', 'sequenzy' ); ?>
									</p>
								<?php endif; ?>
							<?php endif; ?>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="sequenzy_from_email"><?php echo esc_html__( 'From Email', 'sequenzy' ); ?></label>
						</th>
						<td>
							<input
								type="email"
								id="sequenzy_from_email"
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[from_email]"
								class="regular-text"
								value="<?php echo esc_attr( (string) $options['from_email'] ); ?>"
								placeholder="noreply@yourdomain.com"
							/>
							<p class="description">
								<?php echo esc_html__( 'Use an email address on a verified Sequenzy sending domain.', 'sequenzy' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="sequenzy_from_name"><?php echo esc_html__( 'From Name', 'sequenzy' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								id="sequenzy_from_name"
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[from_name]"
								class="regular-text"
								value="<?php echo esc_attr( (string) $options['from_name'] ); ?>"
							/>
							<p class="description">
								<?php echo esc_html__( 'Optional sender display name used with From Email.', 'sequenzy' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php echo esc_html__( 'Force From Header', 'sequenzy' ); ?></th>
						<td>
							<label>
								<input
									type="checkbox"
									name="<?php echo esc_attr( self::OPTION_NAME ); ?>[force_from]"
									value="1"
									<?php checked( ! empty( $options['force_from'] ) ); ?>
								/>
								<?php echo esc_html__( 'Always override custom From headers set by other plugins with the From Email/Name above.', 'sequenzy' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php echo esc_html__( 'Features', 'sequenzy' ); ?></th>
						<td>
							<fieldset>
								<label>
									<input
										type="checkbox"
										name="<?php echo esc_attr( self::OPTION_NAME ); ?>[enable_wp_mail]"
										value="1"
										<?php checked( ! empty( $options['enable_wp_mail'] ) ); ?>
									/>
									<?php echo esc_html__( 'Route WordPress wp_mail() emails through Sequenzy Transactional API', 'sequenzy' ); ?>
								</label>
								<br />
								<label>
									<input
										type="checkbox"
										name="<?php echo esc_attr( self::OPTION_NAME ); ?>[enable_woocommerce]"
										value="1"
										<?php checked( ! empty( $options['enable_woocommerce'] ) ); ?>
									/>
									<?php echo esc_html__( 'Sync WooCommerce customers and order lifecycle events to Sequenzy', 'sequenzy' ); ?>
								</label>
								<br />
								<label>
									<input
										type="checkbox"
										name="<?php echo esc_attr( self::OPTION_NAME ); ?>[enable_forms]"
										value="1"
										<?php checked( ! empty( $options['enable_forms'] ) ); ?>
									/>
									<?php echo esc_html__( 'Capture leads from Contact Form 7, WPForms, and Elementor Pro Forms', 'sequenzy' ); ?>
								</label>
							</fieldset>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="sequenzy_default_tags"><?php echo esc_html__( 'Default Signup Tags', 'sequenzy' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								id="sequenzy_default_tags"
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[default_tags]"
								class="regular-text"
								value="<?php echo esc_attr( (string) $options['default_tags'] ); ?>"
								placeholder="wordpress, newsletter"
							/>
							<p class="description">
								<?php echo esc_html__( 'Comma-separated tags automatically applied to synced subscribers.', 'sequenzy' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="sequenzy_default_list_ids"><?php echo esc_html__( 'Default List IDs', 'sequenzy' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								id="sequenzy_default_list_ids"
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[default_list_ids]"
								class="regular-text"
								value="<?php echo esc_attr( (string) $options['default_list_ids'] ); ?>"
								placeholder="list_abc123, list_def456"
							/>
							<p class="description">
								<?php echo esc_html__( 'Comma-separated Sequenzy list IDs to add synced subscribers to.', 'sequenzy' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save Settings', 'sequenzy' ) ); ?>
			</form>

			<hr />

			<h2><?php echo esc_html__( 'Send Test Email', 'sequenzy' ); ?></h2>
			<p>
				<?php echo esc_html__( 'Verify your Sequenzy API key and verified sending domain by sending a test transactional email.', 'sequenzy' ); ?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="sequenzy_send_test_email" />
				<?php wp_nonce_field( self::TEST_EMAIL_NONCE_ACTION, self::TEST_EMAIL_NONCE_FIELD ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="sequenzy_test_email_to"><?php echo esc_html__( 'Recipient Email', 'sequenzy' ); ?></label>
						</th>
						<td>
							<input
								type="email"
								id="sequenzy_test_email_to"
								name="sequenzy_test_email_to"
								class="regular-text"
								value="<?php echo esc_attr( $default_test_recipient ); ?>"
								required="required"
							/>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Send Test Email', 'sequenzy' ), 'secondary', 'sequenzy_send_test_submit' ); ?>
			</form>

			<hr />

			<h2><?php echo esc_html__( 'Hosted Signup Form Shortcode', 'sequenzy' ); ?></h2>
			<p>
				<?php echo esc_html__( 'Embed any saved Sequenzy hosted signup form into a post, page, or widget using:', 'sequenzy' ); ?>
				<code>[sequenzy_form id="your_form_id"]</code>
			</p>
		</div>
		<?php
	}
}
