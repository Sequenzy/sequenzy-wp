<?php
/**
 * WooCommerce customer and order lifecycle sync for Sequenzy.
 *
 * Gracefully active when WooCommerce is installed. Always fail-open so
 * checkout and order status transitions are never blocked.
 *
 * @package Sequenzy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Syncs WooCommerce customers and order events to Sequenzy.
 */
class Sequenzy_WooCommerce {

	/**
	 * Order meta key marking `woocommerce.order_created` as synced.
	 *
	 * @var string
	 */
	const META_ORDER_CREATED_SYNCED = '_sequenzy_synced_order_created';

	/**
	 * Order meta key marking `woocommerce.order_completed` as synced.
	 *
	 * @var string
	 */
	const META_ORDER_COMPLETED_SYNCED = '_sequenzy_synced_order_completed';

	/**
	 * Sequenzy API client.
	 *
	 * @var Sequenzy_Client
	 */
	private $client;

	/**
	 * In-request deduplication set of synced event IDs.
	 *
	 * @var array<string,bool>
	 */
	private $synced_events = array();

	/**
	 * Constructor.
	 *
	 * @param Sequenzy_Client $client Sequenzy API client.
	 */
	public function __construct( Sequenzy_Client $client ) {
		$this->client = $client;
	}

	/**
	 * Register WooCommerce lifecycle hooks.
	 *
	 * Hooks are registered safely and become no-ops when WooCommerce is inactive.
	 */
	public function init() {
		add_action( 'woocommerce_new_order', array( $this, 'handle_order_created' ), 10, 2 );
		add_action( 'woocommerce_thankyou', array( $this, 'handle_thankyou' ), 10, 1 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'handle_order_completed' ), 10, 2 );
	}

	/**
	 * Reset in-request deduplication cache (useful in tests).
	 */
	public function reset_runtime_cache() {
		$this->synced_events = array();
	}

	/**
	 * Handle `woocommerce_new_order`.
	 *
	 * @param int         $order_id WooCommerce order ID.
	 * @param object|null $order    Optional WC_Order instance.
	 * @return bool True if synced, false if skipped or failed (fail-open).
	 */
	public function handle_order_created( $order_id, $order = null ) {
		return $this->sync_order_event( $order_id, $order, 'woocommerce.order_created', 'wc-order-created-', self::META_ORDER_CREATED_SYNCED );
	}

	/**
	 * Handle `woocommerce_thankyou`.
	 *
	 * Uses the same deterministic eventId as `woocommerce_new_order` so
	 * Sequenzy deduplicates if both hooks fire for the same order.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @return bool True if synced, false if skipped or failed (fail-open).
	 */
	public function handle_thankyou( $order_id ) {
		return $this->sync_order_event( $order_id, null, 'woocommerce.order_created', 'wc-order-created-', self::META_ORDER_CREATED_SYNCED );
	}

	/**
	 * Handle `woocommerce_order_status_completed`.
	 *
	 * @param int         $order_id WooCommerce order ID.
	 * @param object|null $order    Optional WC_Order instance.
	 * @return bool True if synced, false if skipped or failed (fail-open).
	 */
	public function handle_order_completed( $order_id, $order = null ) {
		return $this->sync_order_event( $order_id, $order, 'woocommerce.order_completed', 'wc-order-completed-', self::META_ORDER_COMPLETED_SYNCED );
	}

	/**
	 * Upsert customer and trigger an idempotent WooCommerce order event.
	 *
	 * Strictly fail-open: catches any Throwable so WooCommerce checkout is never interrupted.
	 *
	 * @param int         $order_id       WooCommerce order ID.
	 * @param object|null $order          Optional WC_Order instance.
	 * @param string      $event_name     Sequenzy event name.
	 * @param string      $event_id_prefix Deterministic eventId prefix.
	 * @param string      $meta_key       Order meta key for dedup tracking.
	 * @return bool
	 */
	private function sync_order_event( $order_id, $order, $event_name, $event_id_prefix, $meta_key ) {
		try {
			if ( ! Sequenzy_Settings::is_enabled( 'enable_woocommerce' ) ) {
				return false;
			}

			if ( ! $this->client->has_api_key() ) {
				return false;
			}

			$order_id = absint( $order_id );
			if ( $order_id <= 0 ) {
				return false;
			}

			$resolved_order = $this->resolve_order( $order_id, $order );
			if ( ! $resolved_order ) {
				return false;
			}

			$event_id = $event_id_prefix . $order_id;
			if ( ! empty( $this->synced_events[ $event_id ] ) ) {
				return false;
			}

			if ( $this->has_synced_meta( $resolved_order, $meta_key ) ) {
				$this->synced_events[ $event_id ] = true;
				return false;
			}

			$email = $this->call_order_method( $resolved_order, 'get_billing_email', '' );
			$email = sanitize_email( (string) $email );
			if ( '' === $email || ! is_email( $email ) ) {
				return false;
			}

			$subscriber_payload = $this->build_subscriber_payload( $resolved_order, $email );
			if ( function_exists( 'apply_filters' ) ) {
				$subscriber_payload = (array) apply_filters( 'sequenzy_woocommerce_subscriber_payload', $subscriber_payload, $resolved_order );
			}

			$sub_result = $this->client->upsert_subscriber( $subscriber_payload );
			if ( is_wp_error( $sub_result ) ) {
				$this->log_error( 'WooCommerce subscriber upsert failed', $sub_result, $order_id );
			}

			$event_payload = array(
				'event'      => $event_name,
				'email'      => $email,
				'eventId'    => $event_id,
				'properties' => $this->build_order_properties( $resolved_order ),
			);

			if ( function_exists( 'apply_filters' ) ) {
				$event_payload = (array) apply_filters( 'sequenzy_woocommerce_event_payload', $event_payload, $resolved_order, $event_name );
			}

			$event_result = $this->client->trigger_event( $event_payload );
			if ( is_wp_error( $event_result ) ) {
				$this->log_error( 'WooCommerce event trigger failed', $event_result, $order_id );
				return false;
			}

			$this->synced_events[ $event_id ] = true;
			$this->mark_synced_meta( $resolved_order, $meta_key );

			return true;
		} catch ( Throwable $e ) {
			$this->log_error( 'WooCommerce sync exception: ' . $e->getMessage(), null, $order_id );
			return false;
		}
	}

	/**
	 * Resolve a WC_Order object from arguments or `wc_get_order()`.
	 *
	 * @param int         $order_id Order ID.
	 * @param object|null $order    Optional order object.
	 * @return object|null
	 */
	private function resolve_order( $order_id, $order ) {
		if ( is_object( $order ) && method_exists( $order, 'get_billing_email' ) ) {
			return $order;
		}

		if ( function_exists( 'wc_get_order' ) ) {
			$loaded = wc_get_order( $order_id );
			if ( is_object( $loaded ) ) {
				return $loaded;
			}
		}

		return null;
	}

	/**
	 * Build the Sequenzy `/api/v1/subscribers` payload from a WooCommerce order.
	 *
	 * @param object $order WC_Order instance.
	 * @param string $email Validated billing email.
	 * @return array
	 */
	private function build_subscriber_payload( $order, $email ) {
		$first_name = sanitize_text_field( (string) $this->call_order_method( $order, 'get_billing_first_name', '' ) );
		$last_name  = sanitize_text_field( (string) $this->call_order_method( $order, 'get_billing_last_name', '' ) );
		$tags       = array_values( array_unique( array_merge( Sequenzy_Settings::get_default_tags(), array( 'woocommerce-customer' ) ) ) );
		$lists      = Sequenzy_Settings::get_default_list_ids();

		$custom_attributes = array(
			'source'           => 'woocommerce',
			'last_order_id'    => (string) $this->call_order_method( $order, 'get_id', '' ),
			'last_order_total' => (float) $this->call_order_method( $order, 'get_total', 0 ),
			'currency'         => (string) $this->call_order_method( $order, 'get_currency', '' ),
		);

		$customer_id = (int) $this->call_order_method( $order, 'get_customer_id', 0 );
		if ( $customer_id > 0 ) {
			$custom_attributes['wc_customer_id'] = $customer_id;
		}

		$country = (string) $this->call_order_method( $order, 'get_billing_country', '' );
		if ( '' !== $country ) {
			$custom_attributes['billing_country'] = $country;
		}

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

		return $payload;
	}

	/**
	 * Build order event properties for `/api/v1/subscribers/events`.
	 *
	 * @param object $order WC_Order instance.
	 * @return array
	 */
	private function build_order_properties( $order ) {
		$items     = array();
		$raw_items = $this->call_order_method( $order, 'get_items', array() );

		if ( is_array( $raw_items ) ) {
			foreach ( $raw_items as $item ) {
				if ( ! is_object( $item ) ) {
					continue;
				}
				$product   = method_exists( $item, 'get_product' ) ? $item->get_product() : null;
				$sku       = is_object( $product ) && method_exists( $product, 'get_sku' ) ? (string) $product->get_sku() : '';
				$item_data = array(
					'name'     => method_exists( $item, 'get_name' ) ? (string) $item->get_name() : '',
					'quantity' => method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 1,
					'total'    => method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0,
				);
				if ( '' !== $sku ) {
					$item_data['sku'] = $sku;
				}
				$items[] = $item_data;
			}
		}

		return array(
			'orderId'       => (string) $this->call_order_method( $order, 'get_id', '' ),
			'orderNumber'   => (string) $this->call_order_method( $order, 'get_order_number', $this->call_order_method( $order, 'get_id', '' ) ),
			'status'        => (string) $this->call_order_method( $order, 'get_status', '' ),
			'total'         => (float) $this->call_order_method( $order, 'get_total', 0 ),
			'currency'      => (string) $this->call_order_method( $order, 'get_currency', '' ),
			'itemCount'     => (int) $this->call_order_method( $order, 'get_item_count', count( $items ) ),
			'paymentMethod' => (string) $this->call_order_method( $order, 'get_payment_method', '' ),
			'items'         => $items,
		);
	}

	/**
	 * Safely invoke a method on an order object with a default fallback.
	 *
	 * @param object $order   Order object.
	 * @param string $method  Method name.
	 * @param mixed  $default Default return value.
	 * @return mixed
	 */
	private function call_order_method( $order, $method, $default ) {
		if ( is_object( $order ) && method_exists( $order, $method ) ) {
			return $order->{$method}();
		}
		return $default;
	}

	/**
	 * Check whether the order meta already records this event as synced.
	 *
	 * @param object $order    WC_Order instance.
	 * @param string $meta_key Meta key.
	 * @return bool
	 */
	private function has_synced_meta( $order, $meta_key ) {
		if ( method_exists( $order, 'get_meta' ) ) {
			return '1' === (string) $order->get_meta( $meta_key, true );
		}
		return false;
	}

	/**
	 * Persist order meta flag so duplicate hooks across requests are skipped.
	 *
	 * @param object $order    WC_Order instance.
	 * @param string $meta_key Meta key.
	 */
	private function mark_synced_meta( $order, $meta_key ) {
		if ( method_exists( $order, 'update_meta_data' ) ) {
			$order->update_meta_data( $meta_key, '1' );
			if ( method_exists( $order, 'save_meta_data' ) ) {
				$order->save_meta_data();
			} elseif ( method_exists( $order, 'save' ) ) {
				$order->save();
			}
		}
	}

	/**
	 * Record non-blocking sync failures for observability without interrupting checkout.
	 *
	 * @param string        $message  Context message.
	 * @param WP_Error|null $error    Optional WP_Error instance.
	 * @param int           $order_id Order ID.
	 */
	private function log_error( $message, $error, $order_id ) {
		if ( function_exists( 'do_action' ) ) {
			do_action( 'sequenzy_woocommerce_sync_error', $message, $error, $order_id );
		}
	}
}
