<?php
/**
 * Behavioral unit tests for the Sequenzy WordPress plugin.
 *
 * Runs standalone under PHP 8.3 CLI with mocked WordPress core functions.
 *
 * @package Sequenzy
 */

declare(strict_types=1);

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'SEQUENZY_RUNNING_TESTS', true );

// ---------------------------------------------------------------------------
// Minimal WordPress test double / harness.
// ---------------------------------------------------------------------------

/**
 * Minimal WP_Error mock.
 */
class WP_Error {
	/** @var string */
	private $code;
	/** @var string */
	private $message;
	/** @var mixed */
	private $data;

	public function __construct( string $code = '', string $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code(): string {
		return $this->code;
	}

	public function get_error_message(): string {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}

	public function add_data( $data ): void {
		$this->data = $data;
	}
}

function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

/**
 * Global mock state store.
 */
class WP_Mock_State {
	/** @var array<string,mixed> */
	public static $options = array();
	/** @var array<string,mixed> */
	public static $transients = array();
	/** @var array<string,array> */
	public static $filters = array();
	/** @var array<string,array> */
	public static $actions = array();
	/** @var array<int,array{hook:string,args:array}> */
	public static $fired_actions = array();
	/** @var array<string,callable> */
	public static $shortcodes = array();
	/** @var array<int,array{handle:string,src:string,deps:array,ver:mixed,args:mixed}> */
	public static $enqueued_scripts = array();
	/** @var array<int,array{url:string,args:array}> */
	public static $http_requests = array();
	/** @var callable|null */
	public static $http_handler = null;
	/** @var bool */
	public static $can_manage_options = true;
	/** @var bool */
	public static $valid_nonce = true;
	/** @var array<int,array{action:string,field:string}> */
	public static $checked_nonces = array();
	/** @var array<int,array{message:string,title:string,args:array}> */
	public static $wp_die_calls = array();
	/** @var array<int,string> */
	public static $redirects = array();
	/** @var array<int,array{setting:string,code:string,message:string,type:string}> */
	public static $settings_errors = array();
	/** @var array<int,object> */
	public static $wc_orders = array();

	public static function reset(): void {
		self::$options            = array();
		self::$transients         = array();
		self::$fired_actions      = array();
		self::$enqueued_scripts   = array();
		self::$http_requests      = array();
		self::$http_handler       = null;
		self::$can_manage_options = true;
		self::$valid_nonce        = true;
		self::$checked_nonces     = array();
		self::$wp_die_calls       = array();
		self::$redirects          = array();
		self::$settings_errors    = array();
		self::$wc_orders          = array();
	}
}

function plugin_dir_path( string $file ): string {
	return rtrim( dirname( $file ), '/' ) . '/';
}

function plugin_basename( string $file ): string {
	return 'sequenzy/' . basename( $file );
}

function get_option( string $name, $default = false ) {
	return array_key_exists( $name, WP_Mock_State::$options ) ? WP_Mock_State::$options[ $name ] : $default;
}

function update_option( string $name, $value ): bool {
	WP_Mock_State::$options[ $name ] = $value;
	return true;
}

function delete_option( string $name ): bool {
	unset( WP_Mock_State::$options[ $name ] );
	return true;
}

function get_transient( string $name ) {
	return array_key_exists( $name, WP_Mock_State::$transients ) ? WP_Mock_State::$transients[ $name ] : false;
}

function set_transient( string $name, $value, int $expiration = 0 ): bool {
	WP_Mock_State::$transients[ $name ] = $value;
	return true;
}

function delete_transient( string $name ): bool {
	unset( WP_Mock_State::$transients[ $name ] );
	return true;
}

function is_multisite(): bool {
	return false;
}

function add_filter( string $tag, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	WP_Mock_State::$filters[ $tag ][] = array(
		'callback'      => $callback,
		'priority'      => $priority,
		'accepted_args' => $accepted_args,
	);
	return true;
}

function add_action( string $tag, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	WP_Mock_State::$actions[ $tag ][] = array(
		'callback'      => $callback,
		'priority'      => $priority,
		'accepted_args' => $accepted_args,
	);
	return true;
}

function apply_filters( string $tag, $value, ...$args ) {
	if ( empty( WP_Mock_State::$filters[ $tag ] ) ) {
		return $value;
	}
	foreach ( WP_Mock_State::$filters[ $tag ] as $entry ) {
		$call_args = array_merge( array( $value ), $args );
		$call_args = array_slice( $call_args, 0, $entry['accepted_args'] );
		$value     = call_user_func_array( $entry['callback'], $call_args );
	}
	return $value;
}

function do_action( string $tag, ...$args ): void {
	WP_Mock_State::$fired_actions[] = array(
		'hook' => $tag,
		'args' => $args,
	);
	if ( empty( WP_Mock_State::$actions[ $tag ] ) ) {
		return;
	}
	foreach ( WP_Mock_State::$actions[ $tag ] as $entry ) {
		$call_args = array_slice( $args, 0, $entry['accepted_args'] );
		call_user_func_array( $entry['callback'], $call_args );
	}
}

function add_shortcode( string $tag, callable $callback ): void {
	WP_Mock_State::$shortcodes[ $tag ] = $callback;
}

function shortcode_atts( array $pairs, array $atts, string $shortcode = '' ): array {
	$out = array();
	foreach ( $pairs as $name => $default ) {
		$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
	}
	return $out;
}

function wp_enqueue_script( string $handle, string $src = '', array $deps = array(), $ver = false, $args = false ): void {
	WP_Mock_State::$enqueued_scripts[] = array(
		'handle' => $handle,
		'src'    => $src,
		'deps'   => $deps,
		'ver'    => $ver,
		'args'   => $args,
	);
}

function wp_safe_remote_post( string $url, array $args = array() ) {
	WP_Mock_State::$http_requests[] = array(
		'url'  => $url,
		'args' => $args,
	);
	if ( is_callable( WP_Mock_State::$http_handler ) ) {
		return call_user_func( WP_Mock_State::$http_handler, $url, $args );
	}
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'success' => true, 'emailSendId' => 'send_default_001' ) ),
	);
}

function wp_remote_retrieve_response_code( $response ): int {
	return isset( $response['response']['code'] ) ? (int) $response['response']['code'] : 0;
}

function wp_remote_retrieve_body( $response ): string {
	return isset( $response['body'] ) ? (string) $response['body'] : '';
}

function wp_json_encode( $data ) {
	return json_encode( $data );
}

function sanitize_email( string $email ): string {
	$email = trim( $email );
	$email = preg_replace( '/[^a-zA-Z0-9!#$%&\'*+\/=?^_`{|}~.@+-]/', '', $email );
	return (string) $email;
}

function is_email( string $email ): bool {
	return false !== filter_var( $email, FILTER_VALIDATE_EMAIL );
}

function sanitize_text_field( string $str ): string {
	$str = strip_tags( $str );
	$str = preg_replace( '/[\r\n\t ]+/', ' ', $str );
	return trim( (string) $str );
}

function sanitize_html_class( string $class ): string {
	return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $class );
}

function absint( $maybeint ): int {
	return abs( (int) $maybeint );
}

function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

function esc_attr( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

function esc_url( string $url ): string {
	return htmlspecialchars( trim( $url ), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

function esc_url_raw( string $url ): string {
	return trim( $url );
}

function __( string $text, string $domain = 'default' ): string {
	return $text;
}

function esc_html__( string $text, string $domain = 'default' ): string {
	return esc_html( $text );
}

function esc_attr__( string $text, string $domain = 'default' ): string {
	return esc_attr( $text );
}

function current_user_can( string $capability ): bool {
	return 'manage_options' === $capability ? WP_Mock_State::$can_manage_options : false;
}

function check_admin_referer( string $action, string $query_arg = '_wpnonce' ): bool {
	WP_Mock_State::$checked_nonces[] = array(
		'action' => $action,
		'field'  => $query_arg,
	);
	if ( ! WP_Mock_State::$valid_nonce ) {
		throw new RuntimeException( 'Invalid CSRF nonce' );
	}
	return true;
}

function wp_nonce_field( string $action, string $name = '_wpnonce' ): void {
	echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="mock_nonce_' . esc_attr( $action ) . '" />';
}

function settings_fields( string $option_group ): void {
	echo '<input type="hidden" name="option_page" value="' . esc_attr( $option_group ) . '" />';
}

function checked( bool $checked, bool $current = true, bool $display = true ): string {
	$res = ( $checked === $current ) ? ' checked="checked"' : '';
	if ( $display ) {
		echo $res;
	}
	return $res;
}

function submit_button( string $text = 'Save Changes', string $type = 'primary', string $name = 'submit' ): void {
	echo '<button type="submit" name="' . esc_attr( $name ) . '">' . esc_html( $text ) . '</button>';
}

function wp_die( string $message = '', string $title = '', array $args = array() ): void {
	WP_Mock_State::$wp_die_calls[] = array(
		'message' => $message,
		'title'   => $title,
		'args'    => $args,
	);
}

function wp_safe_redirect( string $location ): bool {
	WP_Mock_State::$redirects[] = $location;
	return true;
}

function admin_url( string $path = '' ): string {
	return 'https://example.test/wp-admin/' . ltrim( $path, '/' );
}

function home_url( string $path = '' ): string {
	return 'https://example.test/' . ltrim( $path, '/' );
}

function get_bloginfo( string $show = '' ): string {
	return 'name' === $show ? 'Acme WordPress' : '';
}

function add_options_page( string $page_title, string $menu_title, string $capability, string $menu_slug, callable $callback ): void {}
function register_setting( string $option_group, string $option_name, array $args = array() ): void {}

function add_settings_error( string $setting, string $code, string $message, string $type = 'error' ): void {
	WP_Mock_State::$settings_errors[] = compact( 'setting', 'code', 'message', 'type' );
}

function wp_check_filetype( string $filename ): array {
	$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
	$map = array(
		'pdf' => 'application/pdf',
		'txt' => 'text/plain',
		'csv' => 'text/csv',
		'png' => 'image/png',
	);
	return array(
		'ext'  => $ext,
		'type' => isset( $map[ $ext ] ) ? $map[ $ext ] : false,
	);
}

function wp_get_current_user(): object {
	return (object) array( 'user_email' => 'admin@example.test' );
}

function wc_get_order( int $order_id ) {
	return isset( WP_Mock_State::$wc_orders[ $order_id ] ) ? WP_Mock_State::$wc_orders[ $order_id ] : false;
}

// Mock third-party plugin classes for tests.

class WPCF7_Submission {
	/** @var self|null */
	public static $instance = null;
	/** @var array */
	private $data;

	public function __construct( array $data ) {
		$this->data = $data;
	}

	public static function get_instance(): ?self {
		return self::$instance;
	}

	public function get_posted_data(): array {
		return $this->data;
	}
}

class Mock_CF7_Form {
	public function id(): int {
		return 42;
	}
	public function title(): string {
		return 'Newsletter Signup';
	}
}

class Mock_WC_Product {
	private $sku;
	public function __construct( string $sku ) {
		$this->sku = $sku;
	}
	public function get_sku(): string {
		return $this->sku;
	}
}

class Mock_WC_Order_Item {
	private $name;
	private $qty;
	private $total;
	private $sku;

	public function __construct( string $name, int $qty, float $total, string $sku ) {
		$this->name  = $name;
		$this->qty   = $qty;
		$this->total = $total;
		$this->sku   = $sku;
	}

	public function get_name(): string { return $this->name; }
	public function get_quantity(): int { return $this->qty; }
	public function get_total(): float { return $this->total; }
	public function get_product(): Mock_WC_Product { return new Mock_WC_Product( $this->sku ); }
}

class Mock_WC_Order {
	private $id;
	private $email;
	private $first_name;
	private $last_name;
	private $total;
	private $currency;
	private $status;
	private $meta = array();

	public function __construct( int $id, string $email, string $first_name, string $last_name, float $total, string $currency = 'USD', string $status = 'processing' ) {
		$this->id         = $id;
		$this->email      = $email;
		$this->first_name = $first_name;
		$this->last_name  = $last_name;
		$this->total      = $total;
		$this->currency   = $currency;
		$this->status     = $status;
	}

	public function get_id(): int { return $this->id; }
	public function get_order_number(): string { return 'WC-' . $this->id; }
	public function get_billing_email(): string { return $this->email; }
	public function get_billing_first_name(): string { return $this->first_name; }
	public function get_billing_last_name(): string { return $this->last_name; }
	public function get_billing_country(): string { return 'US'; }
	public function get_customer_id(): int { return 7; }
	public function get_total(): float { return $this->total; }
	public function get_currency(): string { return $this->currency; }
	public function get_status(): string { return $this->status; }
	public function get_payment_method(): string { return 'stripe'; }
	public function get_item_count(): int { return 2; }
	public function get_items(): array {
		return array(
			new Mock_WC_Order_Item( 'Pro Plan', 2, $this->total, 'PRO-01' ),
		);
	}
	public function get_meta( string $key, bool $single = true ) {
		return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
	}
	public function update_meta_data( string $key, $value ): void {
		$this->meta[ $key ] = $value;
	}
	public function save_meta_data(): void {}
}

class Mock_Elementor_Record {
	private $fields;
	private $settings;

	public function __construct( array $fields, array $settings ) {
		$this->fields   = $fields;
		$this->settings = $settings;
	}

	public function get( string $property ) {
		return 'fields' === $property ? $this->fields : null;
	}

	public function get_form_settings( string $key ) {
		return isset( $this->settings[ $key ] ) ? $this->settings[ $key ] : '';
	}
}

// ---------------------------------------------------------------------------
// Assertion runner.
// ---------------------------------------------------------------------------

$passed = 0;
$failed = 0;

function assert_true( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new AssertionError( $message );
	}
}

function assert_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		throw new AssertionError(
			$message . "\n  Expected: " . var_export( $expected, true ) . "\n  Actual:   " . var_export( $actual, true )
		);
	}
}

function run_test( string $name, callable $fn ): void {
	global $passed, $failed;
	WP_Mock_State::reset();
	sequenzy_plugin()->woocommerce->reset_runtime_cache();
	Sequenzy_Forms::reset_embed_counter();
	try {
		$fn();
		++$passed;
		echo "[PASS] {$name}\n";
	} catch ( Throwable $e ) {
		++$failed;
		echo "[FAIL] {$name}: {$e->getMessage()}\n";
	}
}

// Load the plugin!
require_once dirname( __DIR__ ) . '/sequenzy.php';

// ---------------------------------------------------------------------------
// Sub-test mode: wp-config.php SEQUENZY_API_KEY constant override test.
// ---------------------------------------------------------------------------
if ( in_array( '--constant-override', $argv ?? array(), true ) ) {
	define( 'SEQUENZY_API_KEY', 'sq_live_from_wp_config_9999' );

	run_test(
		'wp-config.php SEQUENZY_API_KEY constant overrides database option and masks UI',
		function (): void {
			update_option(
				Sequenzy_Settings::OPTION_NAME,
				array(
					'api_key'        => 'sq_db_old_key_1111',
					'from_email'     => 'hello@example.test',
					'enable_wp_mail' => true,
				)
			);

			assert_true( Sequenzy_Settings::is_api_key_constant_defined(), 'Constant should be detected' );
			assert_same( 'sq_live_from_wp_config_9999', Sequenzy_Settings::get_api_key(), 'Constant must override DB option' );

			$sent = apply_filters(
				'pre_wp_mail',
				null,
				array(
					'to'      => 'user@example.test',
					'subject' => 'Constant test',
					'message' => 'Hello',
				)
			);
			assert_same( true, $sent, 'pre_wp_mail should succeed using constant key' );
			assert_same(
				'Bearer sq_live_from_wp_config_9999',
				WP_Mock_State::$http_requests[0]['args']['headers']['Authorization'],
				'Authorization header must use SEQUENZY_API_KEY constant'
			);

			// Verify rendered settings page disables key input and never exposes the secret.
			ob_start();
			sequenzy_plugin()->settings->render_settings_page();
			$html = (string) ob_get_clean();
			assert_true( false === strpos( $html, 'sq_live_from_wp_config_9999' ), 'Rendered HTML must never expose SEQUENZY_API_KEY value' );
			assert_true( false !== strpos( $html, 'disabled="disabled"' ), 'API key input should be disabled when constant is set' );

			// Verify sanitize_settings does not copy constant into DB.
			$sanitized = sequenzy_plugin()->settings->sanitize_settings(
				array(
					'api_key'        => 'sq_attempted_overwrite',
					'enable_wp_mail' => '1',
				)
			);
			assert_same( 'sq_db_old_key_1111', $sanitized['api_key'], 'Sanitizer must keep existing DB option untouched while constant is active' );
		}
	);

	echo "\nConstant override suite: {$passed} passed, {$failed} failed.\n";
	exit( $failed > 0 ? 1 : 0 );
}

// ---------------------------------------------------------------------------
// Main test suite.
// ---------------------------------------------------------------------------

run_test(
	'Plugin registers all expected WordPress hooks and shortcode',
	function (): void {
		assert_true( ! empty( WP_Mock_State::$filters['pre_wp_mail'] ), 'pre_wp_mail filter registered' );
		assert_true( ! empty( WP_Mock_State::$actions['admin_menu'] ), 'admin_menu action registered' );
		assert_true( ! empty( WP_Mock_State::$actions['admin_init'] ), 'admin_init action registered' );
		assert_true( ! empty( WP_Mock_State::$actions['admin_post_sequenzy_send_test_email'] ), 'admin_post test email action registered' );
		assert_true( ! empty( WP_Mock_State::$actions['woocommerce_new_order'] ), 'woocommerce_new_order registered' );
		assert_true( ! empty( WP_Mock_State::$actions['woocommerce_thankyou'] ), 'woocommerce_thankyou registered' );
		assert_true( ! empty( WP_Mock_State::$actions['woocommerce_order_status_completed'] ), 'woocommerce_order_status_completed registered' );
		assert_true( ! empty( WP_Mock_State::$actions['wpcf7_mail_sent'] ), 'wpcf7_mail_sent registered' );
		assert_true( ! empty( WP_Mock_State::$actions['wpforms_process_complete'] ), 'wpforms_process_complete registered' );
		assert_true( ! empty( WP_Mock_State::$actions['elementor_pro/forms/new_record'] ), 'elementor_pro/forms/new_record registered' );
		assert_true( isset( WP_Mock_State::$shortcodes['sequenzy_form'] ), 'sequenzy_form shortcode registered' );
	}
);

run_test(
	'pre_wp_mail passes through (returns null) when disabled or API key missing',
	function (): void {
		// No API key configured.
		$res1 = apply_filters( 'pre_wp_mail', null, array( 'to' => 'a@example.test', 'subject' => 'Hi', 'message' => 'Body' ) );
		assert_same( null, $res1, 'Must pass through when API key is missing' );
		assert_same( 0, count( WP_Mock_State::$http_requests ), 'No HTTP calls when API key missing' );

		// API key set, but enable_wp_mail disabled.
		update_option(
			Sequenzy_Settings::OPTION_NAME,
			array(
				'api_key'        => 'sq_test_key',
				'enable_wp_mail' => false,
			)
		);
		$res2 = apply_filters( 'pre_wp_mail', null, array( 'to' => 'a@example.test', 'subject' => 'Hi', 'message' => 'Body' ) );
		assert_same( null, $res2, 'Must pass through when enable_wp_mail is disabled' );
		assert_same( 0, count( WP_Mock_State::$http_requests ), 'No HTTP calls when enable_wp_mail disabled' );
	}
);

run_test(
	'pre_wp_mail sends HTML email with array/quoted recipients, headers, and redirection => 0',
	function (): void {
		update_option(
			Sequenzy_Settings::OPTION_NAME,
			array(
				'api_key'        => 'sq_test_1234',
				'from_email'     => 'noreply@example.test',
				'from_name'      => 'Acme Store',
				'enable_wp_mail' => true,
			)
		);

		WP_Mock_State::$http_handler = function () {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => json_encode(
					array(
						'success'     => true,
						'emailSendId' => 'send_html_001',
						'emailType'   => 'transactional',
					)
				),
			);
		};

		$result = apply_filters(
			'pre_wp_mail',
			null,
			array(
				'to'      => array( '"Doe, Jane" <jane@example.test>', 'bob@example.test, jane@example.test' ),
				'subject' => 'Order Receipt',
				'message' => '<h1>Thanks for ordering!</h1>',
				'headers' => array(
					'Content-Type: text/html; charset=UTF-8',
					'Reply-To: Support Team <support@example.test>',
					'Cc: "Manager, One" <cc1@example.test>, cc2@example.test',
					'Bcc: audit@example.test',
				),
			)
		);

		assert_same( true, $result, 'pre_wp_mail should return true on valid receipt' );
		assert_same( 1, count( WP_Mock_State::$http_requests ), 'Exactly one HTTP request sent' );

		$req     = WP_Mock_State::$http_requests[0];
		$payload = json_decode( $req['args']['body'], true );

		assert_same( 'https://api.sequenzy.com/api/v1/transactional/send', $req['url'], 'Exact endpoint URL' );
		assert_same( 0, $req['args']['redirection'], 'redirection must strictly be 0' );
		assert_same( 'Bearer sq_test_1234', $req['args']['headers']['Authorization'], 'Bearer token header' );
		assert_same( array( 'jane@example.test', 'bob@example.test' ), $payload['to'], 'Deduplicated bare emails in to' );
		assert_same( 'Acme Store <noreply@example.test>', $payload['from'], 'Fallback From from settings' );
		assert_same( 'Support Team <support@example.test>', $payload['replyTo'], 'Reply-To parsed' );
		assert_same( array( 'cc1@example.test', 'cc2@example.test' ), $payload['cc'], 'Cc bare emails parsed' );
		assert_same( 'audit@example.test', $payload['bcc'], 'Single Bcc bare email parsed' );
		assert_same( 'Order Receipt', $payload['subject'], 'Subject matches' );
		assert_same( '<h1>Thanks for ordering!</h1>', $payload['body'], 'HTML body passed directly' );

		$succeeded_hooks = array_filter( WP_Mock_State::$fired_actions, fn( $a ) => 'wp_mail_succeeded' === $a['hook'] );
		assert_same( 1, count( $succeeded_hooks ), 'wp_mail_succeeded fired once' );
	}
);

run_test(
	'pre_wp_mail escapes plain-text messages safely inside <pre> fallback',
	function (): void {
		update_option(
			Sequenzy_Settings::OPTION_NAME,
			array(
				'api_key'        => 'sq_test_plain',
				'from_email'     => 'noreply@example.test',
				'enable_wp_mail' => true,
			)
		);

		$raw_text = "Hello <script>alert(\"xss\")</script> & 'friends'\nLine 2";
		$result   = apply_filters(
			'pre_wp_mail',
			null,
			array(
				'to'      => 'reader@example.test',
				'subject' => 'Plain Text Notice',
				'message' => $raw_text,
				'headers' => "From: Custom Sender <custom@example.test>\r\nContent-Type: text/plain; charset=UTF-8",
			)
		);

		assert_same( true, $result, 'Plain-text mail should succeed' );
		$payload = json_decode( WP_Mock_State::$http_requests[0]['args']['body'], true );

		assert_same( 'Custom Sender <custom@example.test>', $payload['from'], 'Explicit From header respected when force_from is false' );
		assert_true( 0 === strpos( $payload['body'], '<pre ' ), 'Plain text wrapped in <pre>' );
		assert_true( false === strpos( $payload['body'], '<script>' ), 'Raw <script> tag must be escaped' );
		assert_true( false !== strpos( $payload['body'], '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt; &amp; &#039;friends&#039;' ), 'Special HTML characters strictly escaped' );
	}
);

run_test(
	'pre_wp_mail encodes attachments as Base64 with filename and contentType, and fails on unreadable file',
	function (): void {
		update_option(
			Sequenzy_Settings::OPTION_NAME,
			array(
				'api_key'        => 'sq_test_attach',
				'enable_wp_mail' => true,
			)
		);

		$tmp_file = tempnam( sys_get_temp_dir(), 'sq_att_' ) . '.pdf';
		file_put_contents( $tmp_file, '%PDF-1.4 fake invoice bytes' );

		try {
			$result = apply_filters(
				'pre_wp_mail',
				null,
				array(
					'to'          => 'buyer@example.test',
					'subject'     => 'Your Invoice',
					'message'     => 'Attached.',
					'attachments' => array( 'invoice-2026.pdf' => $tmp_file ),
				)
			);

			assert_same( true, $result, 'Mail with valid attachment succeeds' );
			$payload = json_decode( WP_Mock_State::$http_requests[0]['args']['body'], true );
			assert_same( 1, count( $payload['attachments'] ), 'One attachment included' );
			assert_same( 'invoice-2026.pdf', $payload['attachments'][0]['filename'], 'Custom associative filename preserved' );
			assert_same( base64_encode( '%PDF-1.4 fake invoice bytes' ), $payload['attachments'][0]['content'], 'Base64 attachment content matches' );
			assert_same( 'application/pdf', $payload['attachments'][0]['contentType'], 'PDF contentType inferred' );

			// Missing attachment must fail and fire wp_mail_failed without making an API call.
			WP_Mock_State::$http_requests = array();
			WP_Mock_State::$fired_actions = array();
			$missing_res                  = apply_filters(
				'pre_wp_mail',
				null,
				array(
					'to'          => 'buyer@example.test',
					'subject'     => 'Missing Attachment',
					'message'     => 'Should fail.',
					'attachments' => array( '/nonexistent/path/invoice.pdf' ),
				)
			);
			assert_same( false, $missing_res, 'Unreadable attachment must fail wp_mail' );
			assert_same( 0, count( WP_Mock_State::$http_requests ), 'No API call sent when attachment is unreadable' );
			$failed_hooks = array_values( array_filter( WP_Mock_State::$fired_actions, fn( $a ) => 'wp_mail_failed' === $a['hook'] ) );
			assert_same( 1, count( $failed_hooks ), 'wp_mail_failed fired on missing attachment' );
			assert_same( 'sequenzy_unreadable_attachment', $failed_hooks[0]['args'][0]->get_error_code(), 'Specific attachment error code' );
		} finally {
			@unlink( $tmp_file );
		}
	}
);

run_test(
	'pre_wp_mail rejects HTTP 200 responses missing emailSendId or with success !== true',
	function (): void {
		update_option(
			Sequenzy_Settings::OPTION_NAME,
			array(
				'api_key'        => 'sq_test_receipt',
				'enable_wp_mail' => true,
			)
		);

		// Case 1: success=true but missing emailSendId.
		WP_Mock_State::$http_handler = fn() => array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( array( 'success' => true ) ),
		);
		$res1 = apply_filters( 'pre_wp_mail', null, array( 'to' => 'a@example.test', 'subject' => 'Test', 'message' => 'Body' ) );
		assert_same( false, $res1, 'Missing emailSendId must return false' );
		$failed1 = array_values( array_filter( WP_Mock_State::$fired_actions, fn( $a ) => 'wp_mail_failed' === $a['hook'] ) );
		assert_same( 'sequenzy_invalid_receipt', $failed1[0]['args'][0]->get_error_code(), 'Error code must be sequenzy_invalid_receipt' );

		// Case 2: HTTP 200 with success=false.
		WP_Mock_State::$fired_actions = array();
		WP_Mock_State::$http_handler  = fn() => array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( array( 'success' => false, 'error' => 'Rejected' ) ),
		);
		$res2 = apply_filters( 'pre_wp_mail', null, array( 'to' => 'a@example.test', 'subject' => 'Test', 'message' => 'Body' ) );
		assert_same( false, $res2, 'success=false must return false' );

		// Case 3: HTTP 403 error.
		WP_Mock_State::$fired_actions = array();
		WP_Mock_State::$http_handler  = fn() => array(
			'response' => array( 'code' => 403 ),
			'body'     => json_encode( array( 'success' => false, 'error' => 'Invalid API key' ) ),
		);
		$res3 = apply_filters( 'pre_wp_mail', null, array( 'to' => 'a@example.test', 'subject' => 'Test', 'message' => 'Body' ) );
		assert_same( false, $res3, 'HTTP 403 must return false' );
		$failed3 = array_values( array_filter( WP_Mock_State::$fired_actions, fn( $a ) => 'wp_mail_failed' === $a['hook'] ) );
		assert_same( 'Invalid API key', $failed3[0]['args'][0]->get_error_message(), 'API error message surfaced in wp_mail_failed' );
	}
);

run_test(
	'Settings Send Test Email enforces manage_options capability and CSRF nonce',
	function (): void {
		update_option(
			Sequenzy_Settings::OPTION_NAME,
			array(
				'api_key'    => 'sq_test_admin',
				'from_email' => 'hello@example.test',
				'from_name'  => 'Acme',
			)
		);

		// 1. Unauthorized user blocked via wp_die(403).
		WP_Mock_State::$can_manage_options = false;
		$_POST                             = array( 'sequenzy_test_email_to' => 'admin@example.test' );
		sequenzy_plugin()->settings->handle_send_test_email();
		assert_same( 1, count( WP_Mock_State::$wp_die_calls ), 'Unauthorized user must hit wp_die' );
		assert_same( 403, WP_Mock_State::$wp_die_calls[0]['args']['response'], 'HTTP 403 response for unauthorized user' );
		assert_same( 0, count( WP_Mock_State::$http_requests ), 'No email sent when unauthorized' );

		// 2. Invalid CSRF nonce rejected.
		WP_Mock_State::$can_manage_options = true;
		WP_Mock_State::$valid_nonce        = false;
		$nonce_threw                       = false;
		try {
			sequenzy_plugin()->settings->handle_send_test_email();
		} catch ( RuntimeException $e ) {
			$nonce_threw = true;
		}
		assert_true( $nonce_threw, 'Invalid CSRF nonce must be rejected' );
		assert_same( 0, count( WP_Mock_State::$http_requests ), 'No email sent when nonce fails' );

		// 3. Valid admin + valid nonce sends test email and records receipt notice.
		WP_Mock_State::$valid_nonce  = true;
		WP_Mock_State::$http_handler = fn() => array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( array( 'success' => true, 'emailSendId' => 'send_test_777' ) ),
		);
		$result = sequenzy_plugin()->settings->handle_send_test_email();
		assert_true( is_array( $result ) && 'send_test_777' === $result['emailSendId'], 'Test email returns receipt' );
		assert_same( Sequenzy_Settings::TEST_EMAIL_NONCE_ACTION, WP_Mock_State::$checked_nonces[1]['action'], 'Nonce action verified' );
		$notice = get_transient( 'sequenzy_test_email_notice' );
		assert_same( 'success', $notice['type'], 'Success notice stored' );
		assert_true( false !== strpos( $notice['message'], 'send_test_777' ), 'Notice includes emailSendId receipt' );
		assert_same( 'https://example.test/wp-admin/options-general.php?page=sequenzy', WP_Mock_State::$redirects[0], 'Redirects back to Settings -> Sequenzy' );
	}
);

run_test(
	'WooCommerce lifecycle sync upserts customer, triggers idempotent events, deduplicates thankyou, and fails open',
	function (): void {
		update_option(
			Sequenzy_Settings::OPTION_NAME,
			array(
				'api_key'            => 'sq_wc_key',
				'enable_woocommerce' => true,
				'default_tags'       => 'store, vip',
				'default_list_ids'   => 'list_wc_1',
			)
		);

		WP_Mock_State::$http_handler = fn() => array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( array( 'success' => true ) ),
		);

		$order                          = new Mock_WC_Order( 101, 'shopper@example.test', 'Ada', 'Lovelace', 149.99, 'USD', 'processing' );
		WP_Mock_State::$wc_orders[101] = $order;

		// 1. woocommerce_new_order triggers subscriber upsert + woocommerce.order_created.
		do_action( 'woocommerce_new_order', 101, $order );
		assert_same( 2, count( WP_Mock_State::$http_requests ), 'Subscriber upsert + order_created event sent' );

		$sub_req   = WP_Mock_State::$http_requests[0];
		$event_req = WP_Mock_State::$http_requests[1];
		assert_same( 'https://api.sequenzy.com/api/v1/subscribers', $sub_req['url'], 'Subscriber endpoint called' );
		assert_same( 0, $sub_req['args']['redirection'], 'redirection => 0 on subscriber call' );
		$sub_body = json_decode( $sub_req['args']['body'], true );
		assert_same( 'shopper@example.test', $sub_body['email'], 'Billing email mapped' );
		assert_same( 'Ada', $sub_body['firstName'], 'First name mapped' );
		assert_same( 'Lovelace', $sub_body['lastName'], 'Last name mapped' );
		assert_same( array( 'store', 'vip', 'woocommerce-customer' ), $sub_body['tags'], 'Default + woocommerce-customer tags merged' );
		assert_same( array( 'list_wc_1' ), $sub_body['lists'], 'Default list IDs included' );
		assert_same( 'merge', $sub_body['duplicateStrategy'], 'Merge duplicateStrategy set' );

		assert_same( 'https://api.sequenzy.com/api/v1/subscribers/events', $event_req['url'], 'Events endpoint called' );
		$event_body = json_decode( $event_req['args']['body'], true );
		assert_same( 'woocommerce.order_created', $event_body['event'], 'order_created event name' );
		assert_same( 'wc-order-created-101', $event_body['eventId'], 'Deterministic idempotent eventId' );
		assert_same( 149.99, $event_body['properties']['total'], 'Order total included' );
		assert_same( 'PRO-01', $event_body['properties']['items'][0]['sku'], 'Line item SKU included' );

		// 2. woocommerce_thankyou for same order must not fire duplicate HTTP requests.
		do_action( 'woocommerce_thankyou', 101 );
		assert_same( 2, count( WP_Mock_State::$http_requests ), 'woocommerce_thankyou deduplicated cleanly' );

		// 3. woocommerce_order_status_completed triggers woocommerce.order_completed.
		do_action( 'woocommerce_order_status_completed', 101, $order );
		assert_same( 4, count( WP_Mock_State::$http_requests ), 'order_completed synced' );
		$completed_body = json_decode( WP_Mock_State::$http_requests[3]['args']['body'], true );
		assert_same( 'woocommerce.order_completed', $completed_body['event'], 'order_completed event name' );
		assert_same( 'wc-order-completed-101', $completed_body['eventId'], 'Deterministic completed eventId' );

		// 4. Fail-open when HTTP client throws an exception.
		$order2                          = new Mock_WC_Order( 202, 'failopen@example.test', 'Grace', 'Hopper', 49.00 );
		WP_Mock_State::$wc_orders[202]   = $order2;
		WP_Mock_State::$http_handler     = function () {
			throw new RuntimeException( 'Simulated timeout explosion' );
		};
		$caught_exception = false;
		try {
			do_action( 'woocommerce_new_order', 202, $order2 );
		} catch ( Throwable $e ) {
			$caught_exception = true;
		}
		assert_same( false, $caught_exception, 'WooCommerce sync must fail open and never throw' );
		$sync_errors = array_filter( WP_Mock_State::$fired_actions, fn( $a ) => 'sequenzy_woocommerce_sync_error' === $a['hook'] );
		assert_true( count( $sync_errors ) >= 1, 'Sync error action fired for observability' );
	}
);

run_test(
	'Form capture hooks sync leads for CF7, WPForms, and Elementor Pro',
	function (): void {
		update_option(
			Sequenzy_Settings::OPTION_NAME,
			array(
				'api_key'          => 'sq_forms_key',
				'enable_forms'     => true,
				'default_tags'     => 'lead',
				'default_list_ids' => 'list_main',
			)
		);
		WP_Mock_State::$http_handler = fn() => array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( array( 'success' => true ) ),
		);

		// 1. Contact Form 7.
		WPCF7_Submission::$instance = new WPCF7_Submission(
			array(
				'your-name'  => 'Alan Turing',
				'your-email' => 'alan@example.test',
			)
		);
		do_action( 'wpcf7_mail_sent', new Mock_CF7_Form() );

		// 2. WPForms.
		do_action(
			'wpforms_process_complete',
			array(
				1 => array( 'type' => 'name', 'first' => 'Margaret', 'last' => 'Hamilton', 'value' => 'Margaret Hamilton' ),
				2 => array( 'type' => 'email', 'value' => 'margaret@example.test' ),
			),
			array(),
			array( 'id' => 9, 'settings' => array( 'form_title' => 'Contact Us' ) ),
			55
		);

		// 3. Elementor Pro Forms.
		$record = new Mock_Elementor_Record(
			array(
				'email'      => array( 'type' => 'email', 'value' => 'linus@example.test' ),
				'first_name' => array( 'type' => 'text', 'value' => 'Linus' ),
				'last_name'  => array( 'type' => 'text', 'value' => 'Torvalds' ),
			),
			array( 'form_name' => 'Hero Signup', 'id' => 'el_form_1' )
		);
		do_action( 'elementor_pro/forms/new_record', $record, null );

		assert_same( 3, count( WP_Mock_State::$http_requests ), 'Three subscriber upserts sent across CF7, WPForms, Elementor' );

		$cf7_body = json_decode( WP_Mock_State::$http_requests[0]['args']['body'], true );
		assert_same( 'alan@example.test', $cf7_body['email'], 'CF7 email' );
		assert_same( 'Alan', $cf7_body['firstName'], 'CF7 firstName split' );
		assert_same( 'Turing', $cf7_body['lastName'], 'CF7 lastName split' );
		assert_same( array( 'lead', 'cf7' ), $cf7_body['tags'], 'CF7 tags' );
		assert_same( array( 'list_main' ), $cf7_body['lists'], 'CF7 lists' );
		assert_same( 'contact-form-7', $cf7_body['customAttributes']['source'], 'CF7 source attribute' );

		$wpf_body = json_decode( WP_Mock_State::$http_requests[1]['args']['body'], true );
		assert_same( 'margaret@example.test', $wpf_body['email'], 'WPForms email' );
		assert_same( 'Margaret', $wpf_body['firstName'], 'WPForms firstName' );
		assert_same( 'Hamilton', $wpf_body['lastName'], 'WPForms lastName' );
		assert_same( array( 'lead', 'wpforms' ), $wpf_body['tags'], 'WPForms tags' );
		assert_same( 'wpforms', $wpf_body['customAttributes']['source'], 'WPForms source attribute' );

		$el_body = json_decode( WP_Mock_State::$http_requests[2]['args']['body'], true );
		assert_same( 'linus@example.test', $el_body['email'], 'Elementor email' );
		assert_same( 'Linus', $el_body['firstName'], 'Elementor firstName' );
		assert_same( 'Torvalds', $el_body['lastName'], 'Elementor lastName' );
		assert_same( array( 'lead', 'elementor-forms' ), $el_body['tags'], 'Elementor tags' );
		assert_same( 'elementor-pro', $el_body['customAttributes']['source'], 'Elementor source attribute' );
	}
);

run_test(
	'Shortcode [sequenzy_form] escapes output, enqueues hosted embed script, and blocks XSS/traversal IDs',
	function (): void {
		$cb = WP_Mock_State::$shortcodes['sequenzy_form'];

		// Valid shortcode with extra classes (including malicious quotes in class attr).
		$html = $cb(
			array(
				'id'    => 'form_abc123',
				'class' => 'hero-form "><script>alert(1)</script>',
			)
		);

		assert_same(
			'<div class="sequenzy-form-container hero-form scriptalert1script" data-sequenzy-form="form_abc123"></div>',
			$html,
			'Shortcode HTML strictly escaped and sanitized'
		);
		assert_same( 1, count( WP_Mock_State::$enqueued_scripts ), 'Embed script enqueued via wp_enqueue_script' );
		assert_same(
			'https://api.sequenzy.com/api/v1/forms/form_abc123/embed.js',
			WP_Mock_State::$enqueued_scripts[0]['src'],
			'Official Sequenzy hosted form embed URL'
		);
		assert_same( 'async', WP_Mock_State::$enqueued_scripts[0]['args']['strategy'], 'Script loaded async' );

		// Reject malicious or malformed form IDs.
		WP_Mock_State::$enqueued_scripts = array();
		assert_same( '', $cb( array( 'id' => '" onclick="alert(1)' ) ), 'XSS form ID rejected' );
		assert_same( '', $cb( array( 'id' => '../admin' ) ), 'Path traversal form ID rejected' );
		assert_same( '', $cb( array( 'id' => '' ) ), 'Empty form ID rejected' );
		assert_same( 0, count( WP_Mock_State::$enqueued_scripts ), 'No scripts enqueued for invalid form IDs' );
	}
);

run_test(
	'Settings sanitization preserves/clears API key, strips CRLF, validates email, and masks DB key in HTML',
	function (): void {
		update_option(
			Sequenzy_Settings::OPTION_NAME,
			array(
				'api_key'    => 'sq_live_secret_5678',
				'from_email' => 'valid@example.test',
			)
		);

		// Blank api_key preserves existing key; CRLF stripped from from_name; CSV normalized.
		$sanitized = sequenzy_plugin()->settings->sanitize_settings(
			array(
				'api_key'          => '',
				'from_email'       => 'not-an-email',
				'from_name'        => "Acme\r\nBcc: evil@example.test",
				'force_from'       => '1',
				'enable_wp_mail'   => '1',
				'default_tags'     => ' wp, newsletter , wp ',
				'default_list_ids' => ' list_1 , list_2, list_1 ',
			)
		);

		assert_same( 'sq_live_secret_5678', $sanitized['api_key'], 'Blank submission keeps existing saved API key' );
		assert_same( 'valid@example.test', $sanitized['from_email'], 'Invalid From Email keeps previous valid email' );
		assert_same( 'Acme Bcc: evil@example.test', $sanitized['from_name'], 'CR/LF stripped from from_name' );
		assert_same( true, $sanitized['force_from'], 'force_from enabled' );
		assert_same( 'wp, newsletter', $sanitized['default_tags'], 'Tags trimmed and deduplicated' );
		assert_same( 'list_1, list_2', $sanitized['default_list_ids'], 'List IDs trimmed and deduplicated' );
		assert_same( 1, count( WP_Mock_State::$settings_errors ), 'Settings error recorded for invalid email' );

		// Rendered settings page must never leak raw DB API key, only masked last 4 chars.
		ob_start();
		sequenzy_plugin()->settings->render_settings_page();
		$html = (string) ob_get_clean();
		assert_true( false === strpos( $html, 'sq_live_secret_5678' ), 'Raw DB API key never exposed in HTML' );
		assert_true( false !== strpos( $html, '••••••••5678' ), 'Masked hint shows last 4 chars' );

		// Force From overrides explicit From header in wp_mail().
		update_option( Sequenzy_Settings::OPTION_NAME, $sanitized );
		$sent = apply_filters(
			'pre_wp_mail',
			null,
			array(
				'to'      => 'user@example.test',
				'subject' => 'Force From Test',
				'message' => 'Body',
				'headers' => array( 'From: Other Plugin <other@example.test>' ),
			)
		);
		assert_same( true, $sent, 'Mail with force_from succeeds' );
		$payload = json_decode( WP_Mock_State::$http_requests[0]['args']['body'], true );
		assert_same( 'Acme Bcc: evil@example.test <valid@example.test>', $payload['from'], 'force_from overrides header From' );

		// Explicit clear_api_key clears stored DB key.
		$cleared = sequenzy_plugin()->settings->sanitize_settings( array( 'clear_api_key' => '1' ) );
		assert_same( '', $cleared['api_key'], 'clear_api_key removes stored key' );
	}
);

run_test(
	'uninstall.php cleans up plugin options and transients cleanly',
	function (): void {
		update_option( Sequenzy_Settings::OPTION_NAME, array( 'api_key' => 'sq_secret' ) );
		set_transient( 'sequenzy_test_email_notice', array( 'type' => 'success', 'message' => 'ok' ), 60 );

		define( 'WP_UNINSTALL_PLUGIN', true );
		require dirname( __DIR__ ) . '/uninstall.php';

		assert_same( false, get_option( Sequenzy_Settings::OPTION_NAME, false ), 'sequenzy_settings option deleted' );
		assert_same( false, get_transient( 'sequenzy_test_email_notice' ), 'Transient deleted' );
	}
);

echo "\nMain test suite: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
