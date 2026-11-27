<?php
/**
 * Registers and persists the Services pricing metadata.
 *
 * @package Ropstam\ServicesCalculator
 */

namespace Ropstam\ServicesCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the `base_price` and `delivery_time_days` post meta.
 *
 * Values are stored exactly as the editor types them (a decimal price and a
 * whole number of days). Conversion to integer cents happens at render time in
 * {@see Meta_Fields::get_price_cents()} so that no rounding error can be baked
 * into stored data.
 *
 * @since 1.0.0
 */
class Meta_Fields {

	/**
	 * Meta key holding the service base price.
	 *
	 * @var string
	 */
	const META_PRICE = 'base_price';

	/**
	 * Meta key holding the delivery time in days.
	 *
	 * @var string
	 */
	const META_DELIVERY = 'delivery_time_days';

	/**
	 * Nonce action used by the meta box.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'rspc_save_service_meta';

	/**
	 * Nonce request key used by the meta box.
	 *
	 * @var string
	 */
	const NONCE_NAME = 'rspc_service_meta_nonce';

	/**
	 * Hooks the component into WordPress.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'init', array( $this, 'register_meta' ) );
		add_action( 'add_meta_boxes_' . Post_Type::POST_TYPE, array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . Post_Type::POST_TYPE, array( $this, 'save_meta' ), 10, 2 );
	}

	/**
	 * Registers both meta fields with the REST API.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_meta() {
		register_post_meta(
			Post_Type::POST_TYPE,
			self::META_PRICE,
			array(
				'type'              => 'number',
				'description'       => __( 'Base price of the service.', 'services-calculator' ),
				'single'            => true,
				'default'           => 0,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_price' ),
				'auth_callback'     => array( __CLASS__, 'can_edit_meta' ),
			)
		);

		register_post_meta(
			Post_Type::POST_TYPE,
			self::META_DELIVERY,
			array(
				'type'              => 'integer',
				'description'       => __( 'Delivery time for the service, in days.', 'services-calculator' ),
				'single'            => true,
				'default'           => 0,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_delivery_days' ),
				'auth_callback'     => array( __CLASS__, 'can_edit_meta' ),
			)
		);
	}

	/**
	 * Authorisation callback for both meta fields.
	 *
	 * @since 1.0.0
	 *
	 * @param bool   $allowed   Whether the user can add the meta. Unused.
	 * @param string $meta_key  Meta key. Unused.
	 * @param int    $object_id Post ID.
	 * @return bool
	 */
	public static function can_edit_meta( $allowed, $meta_key, $object_id ) {
		unset( $allowed, $meta_key );

		return current_user_can( 'edit_post', (int) $object_id );
	}

	/**
	 * Sanitises a price into a non-negative decimal.
	 *
	 * Rejects non-numeric input, negatives and non-finite floats, all of which
	 * collapse to 0 rather than corrupting the stored value.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Raw value.
	 * @return float
	 */
	public static function sanitize_price( $value ) {
		if ( is_array( $value ) || ! is_numeric( $value ) ) {
			return 0.0;
		}

		$price = (float) $value;

		if ( ! is_finite( $price ) || $price < 0 ) {
			return 0.0;
		}

		return round( $price, 2 );
	}

	/**
	 * Sanitises a delivery time into a non-negative integer.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	public static function sanitize_delivery_days( $value ) {
		if ( is_array( $value ) || ! is_numeric( $value ) ) {
			return 0;
		}

		return absint( $value );
	}

	/**
	 * Returns a service's base price in integer cents.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id Post ID.
	 * @return int Non-negative amount in cents.
	 */
	public static function get_price_cents( $post_id ) {
		$raw = get_post_meta( (int) $post_id, self::META_PRICE, true );

		if ( '' === $raw || null === $raw || ! is_numeric( $raw ) ) {
			return 0;
		}

		$price = (float) $raw;

		if ( ! is_finite( $price ) || $price < 0 ) {
			return 0;
		}

		return (int) round( $price * 100 );
	}

	/**
	 * Returns a service's delivery time in whole days.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id Post ID.
	 * @return int Non-negative number of days.
	 */
	public static function get_delivery_days( $post_id ) {
		$raw = get_post_meta( (int) $post_id, self::META_DELIVERY, true );

		if ( '' === $raw || null === $raw || ! is_numeric( $raw ) ) {
			return 0;
		}

		return absint( $raw );
	}

	/**
	 * Registers the pricing meta box.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function add_meta_box() {
		add_meta_box(
			'rspc-service-pricing',
			__( 'Service Pricing', 'services-calculator' ),
			array( $this, 'render_meta_box' ),
			Post_Type::POST_TYPE,
			'side',
			'high'
		);
	}

	/**
	 * Renders the pricing meta box.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post Post being edited.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		$price    = get_post_meta( $post->ID, self::META_PRICE, true );
		$delivery = get_post_meta( $post->ID, self::META_DELIVERY, true );

		// An unset value shows as an empty field rather than a misleading zero.
		$price    = is_numeric( $price ) ? (string) round( (float) $price, 2 ) : '';
		$delivery = is_numeric( $delivery ) ? (string) absint( $delivery ) : '';
		?>
		<p>
			<label class="rspc-field-label" for="rspc-base-price">
				<strong><?php esc_html_e( 'Base price', 'services-calculator' ); ?></strong>
			</label>
			<input
				type="number"
				class="widefat"
				id="rspc-base-price"
				name="<?php echo esc_attr( self::META_PRICE ); ?>"
				value="<?php echo esc_attr( $price ); ?>"
				min="0"
				step="0.01"
				inputmode="decimal"
				placeholder="0.00"
			>
			<span class="description">
				<?php esc_html_e( 'Price before any add-ons. Use digits only, for example 1499.00', 'services-calculator' ); ?>
			</span>
		</p>

		<p>
			<label class="rspc-field-label" for="rspc-delivery-time">
				<strong><?php esc_html_e( 'Delivery time (days)', 'services-calculator' ); ?></strong>
			</label>
			<input
				type="number"
				class="widefat"
				id="rspc-delivery-time"
				name="<?php echo esc_attr( self::META_DELIVERY ); ?>"
				value="<?php echo esc_attr( $delivery ); ?>"
				min="0"
				step="1"
				inputmode="numeric"
				placeholder="0"
			>
			<span class="description">
				<?php esc_html_e( 'Whole days until delivery. Add-ons may adjust this on the calculator.', 'services-calculator' ); ?>
			</span>
		</p>
		<?php
	}

	/**
	 * Validates and stores the submitted meta values.
	 *
	 * @since 1.0.0
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function save_meta( $post_id, $post ) {
		// Only act on our own form submission.
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) );

		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! isset( $post->post_type ) || Post_Type::POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$this->save_field( $post_id, self::META_PRICE, array( __CLASS__, 'sanitize_price' ) );
		$this->save_field( $post_id, self::META_DELIVERY, array( __CLASS__, 'sanitize_delivery_days' ) );
	}

	/**
	 * Saves a single meta field, deleting it when the editor clears the input.
	 *
	 * Deleting rather than storing an empty string keeps `get_post_meta()`
	 * falling back to the registered default.
	 *
	 * @since 1.0.0
	 *
	 * @param int      $post_id  Post ID.
	 * @param string   $meta_key Meta key.
	 * @param callable $sanitize Sanitisation callback.
	 * @return void
	 */
	private function save_field( $post_id, $meta_key, $sanitize ) {
		// Nonce verified in save_meta() before this method is reached.
		if ( ! isset( $_POST[ $meta_key ] ) ) {
			return;
		}

		$raw = wp_unslash( $_POST[ $meta_key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised immediately below.

		if ( is_array( $raw ) ) {
			return;
		}

		$raw = trim( (string) $raw );

		if ( '' === $raw ) {
			delete_post_meta( $post_id, $meta_key );

			return;
		}

		update_post_meta( $post_id, $meta_key, call_user_func( $sanitize, $raw ) );
	}
}
