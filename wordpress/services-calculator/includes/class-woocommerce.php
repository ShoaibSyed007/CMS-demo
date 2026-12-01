<?php
/**
 * WooCommerce bridge for the services calculator.
 *
 * @package Ropstam\ServicesCalculator
 */

namespace Ropstam\ServicesCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a calculator configuration into a WooCommerce cart item.
 *
 * A single hidden virtual product acts as the carrier. Its price is replaced
 * per cart item with a figure this class recalculates on the server from the
 * service meta and the add-on definitions, so a tampered request cannot set
 * its own price. Nothing the browser sends is trusted beyond the identifiers.
 *
 * @since 1.2.0
 */
class WooCommerce {

	/**
	 * Option holding the carrier product ID.
	 *
	 * @var string
	 */
	const PRODUCT_OPTION = 'rspc_booking_product_id';

	/**
	 * Cart item data key holding the configuration.
	 *
	 * @var string
	 */
	const CART_KEY = 'rspc_booking';

	/**
	 * Nonce action for the add-to-cart request.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'rspc_add_to_cart';

	/**
	 * Largest quantity a single request may add.
	 *
	 * @var int
	 */
	const MAX_QUANTITY = 20;

	/**
	 * Hooks the component into WordPress.
	 *
	 * @since 1.2.0
	 *
	 * @return void
	 */
	public function register_hooks() {
		if ( ! self::is_active() ) {
			return;
		}

		add_action( 'wc_ajax_' . self::NONCE_ACTION, array( $this, 'handle_add_to_cart' ) );
		add_action( 'wc_ajax_nopriv_' . self::NONCE_ACTION, array( $this, 'handle_add_to_cart' ) );

		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_prices' ), 20 );
		add_filter( 'woocommerce_cart_item_name', array( $this, 'cart_item_name' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'cart_item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'order_line_item' ), 10, 4 );
	}

	/**
	 * Whether WooCommerce is available.
	 *
	 * @since 1.2.0
	 *
	 * @return bool
	 */
	public static function is_active() {
		return class_exists( 'WooCommerce' ) && function_exists( 'WC' );
	}

	/**
	 * Returns the endpoint the browser posts a configuration to.
	 *
	 * @since 1.2.0
	 *
	 * @return string Empty string when WooCommerce is not available.
	 */
	public static function endpoint_url() {
		if ( ! self::is_active() || ! class_exists( '\WC_AJAX' ) ) {
			return '';
		}

		// The WooCommerce AJAX endpoint guarantees the cart is loaded.
		return \WC_AJAX::get_endpoint( self::NONCE_ACTION );
	}

	/**
	 * Returns the carrier product ID, creating the product when necessary.
	 *
	 * @since 1.2.0
	 *
	 * @return int Product ID, or 0 when one could not be provided.
	 */
	public static function get_product_id() {
		$product_id = (int) get_option( self::PRODUCT_OPTION, 0 );

		if ( $product_id > 0 ) {
			$product = wc_get_product( $product_id );

			if ( $product && 'trash' !== $product->get_status() ) {
				return $product_id;
			}
		}

		return self::create_product();
	}

	/**
	 * Creates the hidden virtual product used to carry bookings.
	 *
	 * @since 1.2.0
	 *
	 * @return int Product ID, or 0 on failure.
	 */
	public static function create_product() {
		if ( ! self::is_active() || ! class_exists( '\WC_Product_Simple' ) ) {
			return 0;
		}

		$product = new \WC_Product_Simple();
		$product->set_name( __( 'Service booking', 'services-calculator' ) );
		$product->set_status( 'publish' );
		$product->set_catalog_visibility( 'hidden' );
		$product->set_virtual( true );
		$product->set_sold_individually( false );
		$product->set_regular_price( '0' );
		$product->set_price( '0' );
		$product->set_description(
			__( 'Carrier product for calculator bookings. Its price is set per order from the chosen service and add-ons.', 'services-calculator' )
		);

		$product_id = $product->save();

		if ( ! $product_id ) {
			return 0;
		}

		update_option( self::PRODUCT_OPTION, (int) $product_id, false );

		return (int) $product_id;
	}

	/**
	 * Validates a posted configuration and recalculates its price.
	 *
	 * @since 1.2.0
	 *
	 * @param int      $service_id Posted service ID.
	 * @param string[] $addon_ids  Posted add-on identifiers.
	 * @param int      $quantity   Posted quantity.
	 * @return array|\WP_Error Normalised configuration, or an error.
	 */
	public static function build_configuration( $service_id, $addon_ids, $quantity ) {
		$service_id = absint( $service_id );
		$service    = $service_id ? get_post( $service_id ) : null;

		if ( ! $service instanceof \WP_Post
			|| Post_Type::POST_TYPE !== $service->post_type
			|| 'publish' !== $service->post_status
		) {
			return new \WP_Error(
				'rspc_invalid_service',
				__( 'That service is no longer available. Please choose another.', 'services-calculator' )
			);
		}

		$quantity = max( 1, min( self::MAX_QUANTITY, absint( $quantity ) ) );

		// Only identifiers survive from the request; prices come from the server.
		$catalogue = array();

		foreach ( Shortcode::get_addons() as $addon ) {
			$catalogue[ $addon['id'] ] = $addon;
		}

		$chosen       = array();
		$addon_cents  = 0;
		$addon_days   = 0;
		$addon_labels = array();

		foreach ( (array) $addon_ids as $raw_id ) {
			$id = sanitize_key( $raw_id );

			if ( ! isset( $catalogue[ $id ] ) || isset( $chosen[ $id ] ) ) {
				continue;
			}

			$chosen[ $id ]  = true;
			$addon          = $catalogue[ $id ];
			$addon_cents   += (int) $addon['price_cents'];
			$addon_days    += (int) $addon['delivery_days'];
			$addon_labels[] = $addon['label'];
		}

		$service_cents = Meta_Fields::get_price_cents( $service_id );
		$service_days  = Meta_Fields::get_delivery_days( $service_id );

		$unit_cents = $service_cents + $addon_cents;

		if ( $unit_cents < 0 ) {
			$unit_cents = 0;
		}

		$delivery_days = $service_days > 0 ? max( 1, $service_days + $addon_days ) : 0;

		return array(
			'service_id'    => $service_id,
			'service_name'  => get_the_title( $service_id ),
			'addon_ids'     => array_keys( $chosen ),
			'addon_labels'  => $addon_labels,
			'unit_cents'    => $unit_cents,
			'delivery_days' => $delivery_days,
			'quantity'      => $quantity,
		);
	}

	/**
	 * Handles the add-to-cart request and returns the checkout URL.
	 *
	 * @since 1.2.0
	 *
	 * @return void Always ends in a JSON response.
	 */
	public function handle_add_to_cart() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Your session expired. Please reload the page and try again.', 'services-calculator' ) ),
				403
			);
		}

		if ( ! self::is_active() || ! WC()->cart ) {
			wp_send_json_error(
				array( 'message' => __( 'The store is unavailable right now. Please try again shortly.', 'services-calculator' ) ),
				503
			);
		}

		$service_id = isset( $_POST['service_id'] ) ? absint( wp_unslash( $_POST['service_id'] ) ) : 0;
		$quantity   = isset( $_POST['quantity'] ) ? absint( wp_unslash( $_POST['quantity'] ) ) : 1;

		$addon_ids = array();

		if ( isset( $_POST['addons'] ) && is_array( $_POST['addons'] ) ) {
			$addon_ids = array_map( 'sanitize_key', wp_unslash( $_POST['addons'] ) );
		}

		$config = self::build_configuration( $service_id, $addon_ids, $quantity );

		if ( is_wp_error( $config ) ) {
			wp_send_json_error( array( 'message' => $config->get_error_message() ), 400 );
		}

		$product_id = self::get_product_id();

		if ( ! $product_id ) {
			wp_send_json_error(
				array( 'message' => __( 'The booking product is missing. Please contact us so we can fix it.', 'services-calculator' ) ),
				500
			);
		}

		$added = WC()->cart->add_to_cart(
			$product_id,
			$config['quantity'],
			0,
			array(),
			array( self::CART_KEY => $config )
		);

		if ( ! $added ) {
			wp_send_json_error(
				array( 'message' => __( 'We could not add that to your cart. Please try again.', 'services-calculator' ) ),
				500
			);
		}

		wp_send_json_success(
			array(
				'redirect' => wc_get_checkout_url(),
				'total'    => $config['unit_cents'] * $config['quantity'],
			)
		);
	}

	/**
	 * Applies the recalculated price to each booking line in the cart.
	 *
	 * @since 1.2.0
	 *
	 * @param \WC_Cart $cart Cart being totalled.
	 * @return void
	 */
	public function apply_prices( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		if ( ! $cart instanceof \WC_Cart ) {
			return;
		}

		foreach ( $cart->get_cart() as $item ) {
			if ( empty( $item[ self::CART_KEY ]['unit_cents'] ) || empty( $item['data'] ) ) {
				continue;
			}

			$cents = (int) $item[ self::CART_KEY ]['unit_cents'];

			// Cents are the stored unit of truth; this is the only conversion.
			$item['data']->set_price( $cents / 100 );
		}
	}

	/**
	 * Shows the chosen service as the cart line name.
	 *
	 * @since 1.2.0
	 *
	 * @param string $name Existing name markup.
	 * @param array  $item Cart item.
	 * @return string
	 */
	public function cart_item_name( $name, $item ) {
		if ( empty( $item[ self::CART_KEY ]['service_name'] ) ) {
			return $name;
		}

		return esc_html( $item[ self::CART_KEY ]['service_name'] );
	}

	/**
	 * Adds the configuration to the cart and checkout line details.
	 *
	 * @since 1.2.0
	 *
	 * @param array $data Existing item data.
	 * @param array $item Cart item.
	 * @return array
	 */
	public function cart_item_data( $data, $item ) {
		if ( empty( $item[ self::CART_KEY ] ) ) {
			return $data;
		}

		$config = $item[ self::CART_KEY ];

		if ( ! empty( $config['addon_labels'] ) ) {
			$data[] = array(
				'key'     => __( 'Add-ons', 'services-calculator' ),
				'value'   => implode( ', ', array_map( 'sanitize_text_field', $config['addon_labels'] ) ),
				'display' => '',
			);
		}

		if ( ! empty( $config['delivery_days'] ) ) {
			$days = (int) $config['delivery_days'];

			$data[] = array(
				'key'     => __( 'Estimated delivery', 'services-calculator' ),
				/* translators: %d: number of days. */
				'value'   => sprintf( _n( '%d day', '%d days', $days, 'services-calculator' ), $days ),
				'display' => '',
			);
		}

		return $data;
	}

	/**
	 * Persists the configuration onto the order line item.
	 *
	 * @since 1.2.0
	 *
	 * @param \WC_Order_Item_Product $line      Order line item.
	 * @param string                 $cart_key  Cart item key. Unused.
	 * @param array                  $item      Cart item.
	 * @param \WC_Order              $order     Order. Unused.
	 * @return void
	 */
	public function order_line_item( $line, $cart_key, $item, $order ) {
		unset( $cart_key, $order );

		if ( empty( $item[ self::CART_KEY ] ) ) {
			return;
		}

		$config = $item[ self::CART_KEY ];

		$line->add_meta_data( __( 'Service', 'services-calculator' ), $config['service_name'], true );

		if ( ! empty( $config['addon_labels'] ) ) {
			$line->add_meta_data(
				__( 'Add-ons', 'services-calculator' ),
				implode( ', ', $config['addon_labels'] ),
				true
			);
		}

		if ( ! empty( $config['delivery_days'] ) ) {
			$days = (int) $config['delivery_days'];

			$line->add_meta_data(
				__( 'Estimated delivery', 'services-calculator' ),
				/* translators: %d: number of days. */
				sprintf( _n( '%d day', '%d days', $days, 'services-calculator' ), $days ),
				true
			);
		}

		// Hidden keys keep the raw values available to integrations.
		$line->add_meta_data( '_rspc_service_id', (int) $config['service_id'], true );
		$line->add_meta_data( '_rspc_unit_cents', (int) $config['unit_cents'], true );
	}
}
