<?php
/**
 * Main Sequenzy plugin bootstrap and component container.
 *
 * @package Sequenzy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates initialization of all Sequenzy WordPress components.
 */
class Sequenzy_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Sequenzy_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Whether hooks have been registered.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * Sequenzy REST API client.
	 *
	 * @var Sequenzy_Client
	 */
	public $client;

	/**
	 * Admin settings component.
	 *
	 * @var Sequenzy_Settings
	 */
	public $settings;

	/**
	 * Transactional `pre_wp_mail` mailer component.
	 *
	 * @var Sequenzy_Mailer
	 */
	public $mailer;

	/**
	 * WooCommerce lifecycle sync component.
	 *
	 * @var Sequenzy_WooCommerce
	 */
	public $woocommerce;

	/**
	 * Form capture and shortcode component.
	 *
	 * @var Sequenzy_Forms
	 */
	public $forms;

	/**
	 * Return singleton instance.
	 *
	 * @return Sequenzy_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->client      = new Sequenzy_Client();
		$this->settings    = new Sequenzy_Settings( $this->client );
		$this->mailer      = new Sequenzy_Mailer( $this->client );
		$this->woocommerce = new Sequenzy_WooCommerce( $this->client );
		$this->forms       = new Sequenzy_Forms( $this->client );
	}

	/**
	 * Initialize all plugin components once.
	 */
	public function init() {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		$this->settings->init();
		$this->mailer->init();
		$this->woocommerce->init();
		$this->forms->init();
	}
}
