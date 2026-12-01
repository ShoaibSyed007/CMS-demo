<?php
/**
 * Renders the [services_calculator] shortcode.
 *
 * @package Ropstam\ServicesCalculator
 */

namespace Ropstam\ServicesCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * Registers assets and renders the pricing calculator.
 *
 * Every price that reaches the browser is expressed in integer cents through a
 * `data-*` attribute, so the JavaScript never parses a formatted string and
 * never performs floating point arithmetic on money.
 *
 * @since 1.0.0
 */
class Shortcode {

	/**
	 * Shortcode tag.
	 *
	 * @var string
	 */
	const TAG = 'services_calculator';

	/**
	 * Stylesheet handle.
	 *
	 * @var string
	 */
	const STYLE_HANDLE = 'rspc-calculator';

	/**
	 * Script handle.
	 *
	 * @var string
	 */
	const SCRIPT_HANDLE = 'rspc-calculator';

	/**
	 * Number of services the calculator shows.
	 *
	 * @var int
	 */
	const SERVICE_COUNT = 3;

	/**
	 * Tracks whether assets have already been enqueued for this request.
	 *
	 * @var bool
	 */
	private $enqueued = false;

	/**
	 * Counts rendered instances so element IDs stay unique on one page.
	 *
	 * @var int
	 */
	private $instance = 0;

	/**
	 * Hooks the component into WordPress.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 20 );
		add_shortcode( self::TAG, array( $this, 'render' ) );
	}

	/**
	 * Registers (but does not enqueue) the front-end assets.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_assets() {
		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			wp_register_style(
				self::STYLE_HANDLE,
				PLUGIN_URL . 'assets/css/calculator.css',
				array(),
				VERSION
			);
		}

		if ( ! wp_script_is( self::SCRIPT_HANDLE, 'registered' ) ) {
			wp_register_script(
				self::SCRIPT_HANDLE,
				PLUGIN_URL . 'assets/js/calculator.js',
				array(),
				VERSION,
				true
			);
		}
	}

	/**
	 * Enqueues assets in the document head when the shortcode is in the content.
	 *
	 * Rendering a shortcode happens too late for `wp_head`, so the common case
	 * is handled here and {@see Shortcode::enqueue_assets()} covers shortcodes
	 * that arrive from widgets, blocks or template calls.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function maybe_enqueue_assets() {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_post();

		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		if ( ! has_shortcode( $post->post_content, self::TAG ) ) {
			return;
		}

		$this->enqueue_assets();
	}

	/**
	 * Enqueues the front-end assets exactly once per request.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function enqueue_assets() {
		if ( $this->enqueued ) {
			return;
		}

		$this->register_assets();

		wp_enqueue_style( self::STYLE_HANDLE );
		wp_enqueue_script( self::SCRIPT_HANDLE );

		wp_localize_script(
			self::SCRIPT_HANDLE,
			'rspcSettings',
			array(
				'currency' => self::currency_settings(),
				'i18n'     => array(
					/* translators: %s: number of days. */
					'daysPlural'   => __( '%s days', 'services-calculator' ),
					'daySingular'  => __( '1 day', 'services-calculator' ),
					'noSelection'  => __( 'No service selected yet.', 'services-calculator' ),
					/* translators: 1: service name, 2: formatted total, 3: delivery estimate. */
					'announcement' => __( '%1$s selected. Total %2$s. Estimated delivery %3$s.', 'services-calculator' ),
					'buying'       => __( 'Adding to your cart…', 'services-calculator' ),
					'redirecting'  => __( 'Taking you to checkout…', 'services-calculator' ),
					'errorSelect'  => __( 'Choose a service before continuing to checkout.', 'services-calculator' ),
					'errorGeneric' => __( 'We could not start your checkout. Please try again.', 'services-calculator' ),
				),
			)
		);

		$this->enqueued = true;
	}

	/**
	 * Returns the currency formatting rules shared by PHP and JavaScript.
	 *
	 * @since 1.0.0
	 *
	 * @return array{symbol:string,position:string,decimals:int,decimal_sep:string,thousand_sep:string}
	 */
	public static function currency_settings() {
		/**
		 * Filters the currency formatting used by the calculator.
		 *
		 * @since 1.0.0
		 *
		 * @param array $settings Currency settings.
		 */
		$settings = apply_filters(
			'rspc_currency_settings',
			array(
				'symbol'       => '$',
				'position'     => 'left',
				'decimals'     => 2,
				'decimal_sep'  => '.',
				'thousand_sep' => ',',
			)
		);

		return array(
			'symbol'       => (string) ( $settings['symbol'] ?? '$' ),
			'position'     => 'right' === ( $settings['position'] ?? 'left' ) ? 'right' : 'left',
			'decimals'     => max( 0, (int) ( $settings['decimals'] ?? 2 ) ),
			'decimal_sep'  => (string) ( $settings['decimal_sep'] ?? '.' ),
			'thousand_sep' => (string) ( $settings['thousand_sep'] ?? ',' ),
		);
	}

	/**
	 * Formats an integer cent amount for display.
	 *
	 * @since 1.0.0
	 *
	 * @param int $cents Amount in cents.
	 * @return string
	 */
	public static function format_price( $cents ) {
		$settings = self::currency_settings();

		$amount = number_format(
			( (int) $cents ) / 100,
			$settings['decimals'],
			$settings['decimal_sep'],
			$settings['thousand_sep']
		);

		return 'right' === $settings['position']
			? $amount . $settings['symbol']
			: $settings['symbol'] . $amount;
	}

	/**
	 * Maps the `align` attribute to a block alignment class.
	 *
	 * Block themes constrain `.entry-content` children to the content width,
	 * which is commonly 650px — too narrow for two columns. Opting into the
	 * theme's own wide width keeps the layout readable without the plugin
	 * hard-coding a width or breaking out of the content area. The class is
	 * inert in themes that do not style it, so nothing breaks either way.
	 *
	 * @since 1.3.0
	 *
	 * @param string $align One of wide, full or content.
	 * @return string Class to append, including a leading space, or ''.
	 */
	public static function align_class( $align ) {
		switch ( strtolower( trim( (string) $align ) ) ) {
			case 'full':
				return ' alignfull';
			case 'content':
			case 'none':
			case '':
				return '';
			default:
				return ' alignwide';
		}
	}

	/**
	 * Returns the configurable add-ons.
	 *
	 * Add-on pricing is kept entirely separate from a service's base price:
	 * each entry carries its own cent amount and its own delivery adjustment.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int,array{id:string,label:string,description:string,price_cents:int,delivery_days:int}>
	 */
	public static function get_addons() {
		$addons = array(
			array(
				'id'            => 'rush',
				'label'         => __( 'Rush delivery', 'services-calculator' ),
				'description'   => __( 'Move to the front of the queue and save three days.', 'services-calculator' ),
				'price_cents'   => 25000,
				'delivery_days' => -3,
			),
			array(
				'id'            => 'extra_revisions',
				'label'         => __( 'Two extra revision rounds', 'services-calculator' ),
				'description'   => __( 'Two additional rounds of changes after handover.', 'services-calculator' ),
				'price_cents'   => 12000,
				'delivery_days' => 1,
			),
			array(
				'id'            => 'content_writing',
				'label'         => __( 'Professional copywriting', 'services-calculator' ),
				'description'   => __( 'Original copy written for every page we deliver.', 'services-calculator' ),
				'price_cents'   => 18000,
				'delivery_days' => 2,
			),
			array(
				'id'            => 'priority_support',
				'label'         => __( 'Priority support, 30 days', 'services-calculator' ),
				'description'   => __( 'Same-day responses for a month after launch.', 'services-calculator' ),
				'price_cents'   => 9000,
				'delivery_days' => 0,
			),
		);

		/**
		 * Filters the add-ons offered by the calculator.
		 *
		 * @since 1.0.0
		 *
		 * @param array $addons Add-on definitions.
		 */
		$addons = apply_filters( 'rspc_addons', $addons );

		$clean = array();

		foreach ( (array) $addons as $addon ) {
			if ( empty( $addon['id'] ) || empty( $addon['label'] ) ) {
				continue;
			}

			$clean[] = array(
				'id'            => sanitize_key( $addon['id'] ),
				'label'         => (string) $addon['label'],
				'description'   => isset( $addon['description'] ) ? (string) $addon['description'] : '',
				'price_cents'   => max( 0, (int) ( $addon['price_cents'] ?? 0 ) ),
				'delivery_days' => (int) ( $addon['delivery_days'] ?? 0 ),
			);
		}

		return $clean;
	}

	/**
	 * Queries the three most recently modified published services.
	 *
	 * Runs as a secondary query and never touches the main query. Pagination
	 * counts and term caches are skipped because neither is used by the markup.
	 *
	 * @since 1.0.0
	 *
	 * @return \WP_Query
	 */
	public static function query_services() {
		$args = array(
			'post_type'              => Post_Type::POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => self::SERVICE_COUNT,
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => true,
		);

		/**
		 * Filters the query arguments used to fetch services.
		 *
		 * @since 1.0.0
		 *
		 * @param array $args WP_Query arguments.
		 */
		$args = apply_filters( 'rspc_query_args', $args );

		return new \WP_Query( $args );
	}

	/**
	 * Renders the shortcode.
	 *
	 * @since 1.0.0
	 *
	 * @param array|string $atts    Shortcode attributes.
	 * @param string|null  $content Enclosed content. Unused.
	 * @param string       $tag     Shortcode tag. Unused.
	 * @return string Escaped markup.
	 */
	public function render( $atts = array(), $content = null, $tag = '' ) {
		unset( $content, $tag );

		$atts = shortcode_atts(
			array(
				'heading'    => __( 'Build your package', 'services-calculator' ),
				'subheading' => __( 'Choose the service that fits, add any extras you need, and see your total update as you go.', 'services-calculator' ),
				'eyebrow'    => __( 'Pricing calculator', 'services-calculator' ),
				'align'      => 'wide',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		$this->enqueue_assets();
		++$this->instance;

		$align_class = self::align_class( $atts['align'] );

		$query = self::query_services();

		ob_start();

		if ( ! $query->have_posts() ) {
			$this->render_empty_state( $atts['heading'], self::align_class( $atts['align'] ) );

			return (string) ob_get_clean();
		}

		$uid        = 'rspc-' . absint( $this->instance );
		$addons     = self::get_addons();
		$currency   = self::currency_settings();
		$woo_active = WooCommerce::is_active();
		$endpoint   = $woo_active ? WooCommerce::endpoint_url() : '';
		$cart_nonce = $woo_active ? wp_create_nonce( WooCommerce::NONCE_ACTION ) : '';
		?>
		<div
			class="rspc-calculator<?php echo esc_attr( $align_class ); ?>"
			data-rspc-calculator
			data-currency-symbol="<?php echo esc_attr( $currency['symbol'] ); ?>"
			data-currency-position="<?php echo esc_attr( $currency['position'] ); ?>"
			<?php if ( $woo_active && '' !== $endpoint ) : ?>
				data-cart-endpoint="<?php echo esc_url( $endpoint ); ?>"
				data-cart-nonce="<?php echo esc_attr( $cart_nonce ); ?>"
			<?php endif; ?>
		>
			<div class="rspc-calculator__header">
				<?php if ( '' !== trim( (string) $atts['eyebrow'] ) ) : ?>
					<p class="rspc-calculator__eyebrow"><?php echo esc_html( $atts['eyebrow'] ); ?></p>
				<?php endif; ?>

				<h2 class="rspc-calculator__heading" id="<?php echo esc_attr( $uid . '-heading' ); ?>">
					<?php echo esc_html( $atts['heading'] ); ?>
				</h2>

				<?php if ( '' !== trim( (string) $atts['subheading'] ) ) : ?>
					<p class="rspc-calculator__subheading"><?php echo esc_html( $atts['subheading'] ); ?></p>
				<?php endif; ?>
			</div>

			<form class="rspc-calculator__form" aria-labelledby="<?php echo esc_attr( $uid . '-heading' ); ?>">
				<div class="rspc-calculator__columns">
				<div class="rspc-calculator__main">
				<fieldset class="rspc-group">
					<legend class="rspc-group__legend">
						<span class="rspc-group__step" aria-hidden="true">1</span>
						<span class="rspc-group__heading">
							<span class="rspc-group__title"><?php esc_html_e( 'Choose a service', 'services-calculator' ); ?></span>
							<span class="rspc-group__hint"><?php esc_html_e( 'Pick one. Selecting a different service replaces your current choice.', 'services-calculator' ); ?></span>
						</span>
					</legend>

					<ul class="rspc-services" role="list">
						<?php
						while ( $query->have_posts() ) :
							$query->the_post();
							$this->render_service_card( $uid );
						endwhile;
						wp_reset_postdata();
						?>
					</ul>
				</fieldset>
				</div><!-- .rspc-calculator__main -->

				<aside class="rspc-calculator__aside">
				<div class="rspc-panel">

				<?php if ( ! empty( $addons ) ) : ?>
					<fieldset class="rspc-group rspc-group--panel">
						<legend class="rspc-group__legend">
							<span class="rspc-group__step" aria-hidden="true">2</span>
							<span class="rspc-group__heading">
								<span class="rspc-group__title"><?php esc_html_e( 'Add optional extras', 'services-calculator' ); ?></span>
								<span class="rspc-group__hint"><?php esc_html_e( 'Choose as many as you like. Each is priced on top of the service.', 'services-calculator' ); ?></span>
							</span>
						</legend>

						<ul class="rspc-addons" role="list">
							<?php foreach ( $addons as $addon ) : ?>
								<?php
								$addon_id    = $uid . '-addon-' . sanitize_html_class( $addon['id'] );
								$describedby = $addon_id . '-desc';
								?>
								<li class="rspc-addon">
									<input
										class="rspc-addon__input"
										type="checkbox"
										id="<?php echo esc_attr( $addon_id ); ?>"
										name="rspc-addons[]"
										value="<?php echo esc_attr( $addon['id'] ); ?>"
										data-rspc-addon
										data-price-cents="<?php echo esc_attr( (string) $addon['price_cents'] ); ?>"
										data-delivery-days="<?php echo esc_attr( (string) $addon['delivery_days'] ); ?>"
										<?php if ( '' !== $addon['description'] ) : ?>
											aria-describedby="<?php echo esc_attr( $describedby ); ?>"
										<?php endif; ?>
									>
									<label class="rspc-addon__label" for="<?php echo esc_attr( $addon_id ); ?>">
										<span class="rspc-addon__name"><?php echo esc_html( $addon['label'] ); ?></span>
										<span class="rspc-addon__price">
											<?php
											printf(
												/* translators: %s: formatted price. */
												esc_html__( '+%s', 'services-calculator' ),
												esc_html( self::format_price( $addon['price_cents'] ) )
											);
											?>
										</span>
									</label>
									<?php if ( $addon['description'] ) : ?>
										<p class="rspc-addon__description" id="<?php echo esc_attr( $describedby ); ?>">
											<?php echo esc_html( $addon['description'] ); ?>
											<?php if ( 0 !== $addon['delivery_days'] ) : ?>
												<span class="rspc-addon__delivery">
													<?php
													echo esc_html(
														$addon['delivery_days'] > 0
															/* translators: %d: number of days. */
															? sprintf( _n( 'Adds %d day', 'Adds %d days', $addon['delivery_days'], 'services-calculator' ), $addon['delivery_days'] )
															/* translators: %d: number of days. */
															: sprintf( _n( 'Saves %d day', 'Saves %d days', absint( $addon['delivery_days'] ), 'services-calculator' ), absint( $addon['delivery_days'] ) )
													);
													?>
												</span>
											<?php endif; ?>
										</p>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					</fieldset>
				<?php endif; ?>

				<div class="rspc-quantity">
					<label class="rspc-quantity__label" for="<?php echo esc_attr( $uid . '-qty' ); ?>">
						<?php esc_html_e( 'Quantity', 'services-calculator' ); ?>
					</label>

					<div class="rspc-quantity__control">
						<button
							class="rspc-quantity__button"
							type="button"
							data-rspc-qty-step="-1"
							aria-label="<?php esc_attr_e( 'Decrease quantity', 'services-calculator' ); ?>"
						>&minus;</button>

						<input
							class="rspc-quantity__input"
							type="number"
							id="<?php echo esc_attr( $uid . '-qty' ); ?>"
							data-rspc-qty
							value="1"
							min="1"
							max="<?php echo esc_attr( (string) WooCommerce::MAX_QUANTITY ); ?>"
							step="1"
							inputmode="numeric"
						>

						<button
							class="rspc-quantity__button"
							type="button"
							data-rspc-qty-step="1"
							aria-label="<?php esc_attr_e( 'Increase quantity', 'services-calculator' ); ?>"
						>+</button>
					</div>
				</div>

				<div class="rspc-summary">
					<p class="rspc-summary__title"><?php esc_html_e( 'Your package', 'services-calculator' ); ?></p>

					<dl class="rspc-summary__lines">
						<div class="rspc-summary__row">
							<dt><?php esc_html_e( 'Service', 'services-calculator' ); ?></dt>
							<dd data-rspc-service-name><?php esc_html_e( 'None selected', 'services-calculator' ); ?></dd>
						</div>
						<div class="rspc-summary__row">
							<dt><?php esc_html_e( 'Add-ons', 'services-calculator' ); ?></dt>
							<dd data-rspc-addons-total><?php echo esc_html( self::format_price( 0 ) ); ?></dd>
						</div>
						<div class="rspc-summary__row">
							<dt><?php esc_html_e( 'Estimated delivery', 'services-calculator' ); ?></dt>
							<dd data-rspc-delivery><?php echo esc_html( '—' ); ?></dd>
						</div>
					</dl>

					<p class="rspc-summary__total">
						<span class="rspc-summary__total-label"><?php esc_html_e( 'Total', 'services-calculator' ); ?></span>
						<span class="rspc-summary__total-value" data-rspc-total><?php echo esc_html( self::format_price( 0 ) ); ?></span>
					</p>

					<p class="rspc-summary__status" role="status" aria-live="polite" data-rspc-status></p>

					<?php if ( $woo_active && '' !== $endpoint ) : ?>
						<button
							class="rspc-buy"
							type="button"
							data-rspc-buy
							disabled
						>
							<span data-rspc-buy-text><?php esc_html_e( 'Buy now', 'services-calculator' ); ?></span>
						</button>

						<p class="rspc-buy__note"><?php esc_html_e( 'You will be taken to secure checkout.', 'services-calculator' ); ?></p>
					<?php elseif ( current_user_can( 'manage_options' ) ) : ?>
						<p class="rspc-buy__note rspc-buy__note--admin">
							<?php esc_html_e( 'Activate WooCommerce to let customers check out from this calculator. Only administrators see this notice.', 'services-calculator' ); ?>
						</p>
					<?php endif; ?>

					<p class="rspc-error" role="alert" data-rspc-error hidden></p>
				</div>

				</div><!-- .rspc-panel -->
				</aside>
				</div><!-- .rspc-calculator__columns -->
			</form>
		</div>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Renders a single service card inside the loop.
	 *
	 * @since 1.0.0
	 *
	 * @param string $uid Instance prefix for element IDs.
	 * @return void
	 */
	private function render_service_card( $uid ) {
		$post_id  = get_the_ID();
		$cents    = Meta_Fields::get_price_cents( $post_id );
		$days     = Meta_Fields::get_delivery_days( $post_id );
		$input_id = $uid . '-service-' . absint( $post_id );
		$desc_id  = $input_id . '-desc';
		$excerpt  = has_excerpt( $post_id )
			? get_the_excerpt( $post_id )
			: wp_trim_words( wp_strip_all_tags( get_the_content( null, false, $post_id ) ), 24 );
		$excerpt  = trim( (string) $excerpt );
		?>
		<li class="rspc-service">
			<input
				class="rspc-service__input"
				type="radio"
				id="<?php echo esc_attr( $input_id ); ?>"
				name="<?php echo esc_attr( $uid . '-service' ); ?>"
				value="<?php echo esc_attr( (string) $post_id ); ?>"
				data-rspc-service
				data-price-cents="<?php echo esc_attr( (string) $cents ); ?>"
				data-delivery-days="<?php echo esc_attr( (string) $days ); ?>"
				data-service-name="<?php echo esc_attr( get_the_title( $post_id ) ); ?>"
				<?php if ( '' !== $excerpt ) : ?>
					aria-describedby="<?php echo esc_attr( $desc_id ); ?>"
				<?php endif; ?>
			>

			<label class="rspc-service__label" for="<?php echo esc_attr( $input_id ); ?>">
				<?php if ( has_post_thumbnail( $post_id ) ) : ?>
					<span class="rspc-service__media">
						<?php
						echo get_the_post_thumbnail(
							$post_id,
							'medium',
							array(
								'class'   => 'rspc-service__image',
								'loading' => 'lazy',
								'alt'     => '',
							)
						);
						?>
					</span>
				<?php endif; ?>

				<span class="rspc-service__body">
					<span class="rspc-service__title"><?php echo esc_html( get_the_title( $post_id ) ); ?></span>

					<span class="rspc-service__meta">
						<span class="rspc-service__price"><?php echo esc_html( self::format_price( $cents ) ); ?></span>
						<span class="rspc-service__delivery">
							<?php
							echo esc_html(
								$days > 0
									/* translators: %d: number of days. */
									? sprintf( _n( '%d day delivery', '%d days delivery', $days, 'services-calculator' ), $days )
									: __( 'Delivery time on request', 'services-calculator' )
							);
							?>
						</span>
					</span>
				</span>
			</label>

			<?php if ( $excerpt ) : ?>
				<p class="rspc-service__description" id="<?php echo esc_attr( $desc_id ); ?>">
					<?php echo esc_html( $excerpt ); ?>
				</p>
			<?php endif; ?>
		</li>
		<?php
	}

	/**
	 * Renders the empty state shown when no services are published.
	 *
	 * @since 1.0.0
	 *
	 * @param string $heading Section heading.
	 * @return void
	 */
	private function render_empty_state( $heading, $align_class = '' ) {
		?>
		<div class="rspc-calculator rspc-calculator--empty<?php echo esc_attr( $align_class ); ?>">
			<h2 class="rspc-calculator__heading"><?php echo esc_html( $heading ); ?></h2>
			<p class="rspc-empty">
				<?php esc_html_e( 'No services are available just yet. Please check back soon.', 'services-calculator' ); ?>
			</p>
		</div>
		<?php
	}
}
