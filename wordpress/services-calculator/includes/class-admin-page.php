<?php
/**
 * Renders the "How It Works" admin page.
 *
 * @package Ropstam\ServicesCalculator
 */

namespace Ropstam\ServicesCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a reference page under the Services menu.
 *
 * The page is read-only documentation, but the status panel, the add-on table
 * and the preview list are generated from live data, so they stay correct when
 * a site filters the add-ons or the query.
 *
 * @since 1.1.0
 */
class Admin_Page {

	/**
	 * Menu slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'rspc-how-it-works';

	/**
	 * Capability required to view the page.
	 *
	 * @var string
	 */
	const CAPABILITY = 'edit_posts';

	/**
	 * Stylesheet handle.
	 *
	 * @var string
	 */
	const STYLE_HANDLE = 'rspc-admin';

	/**
	 * Hook suffix returned by add_submenu_page().
	 *
	 * @var string|false
	 */
	private $hook_suffix = false;

	/**
	 * Hooks the component into WordPress.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Registers the submenu page under Services.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function add_page() {
		$this->hook_suffix = add_submenu_page(
			'edit.php?post_type=' . Post_Type::POST_TYPE,
			__( 'Services Calculator — How It Works', 'services-calculator' ),
			__( 'How It Works', 'services-calculator' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Loads the stylesheet on this page only.
	 *
	 * @since 1.1.0
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( ! $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			wp_register_style(
				self::STYLE_HANDLE,
				PLUGIN_URL . 'assets/css/admin.css',
				array(),
				VERSION
			);
		}

		wp_enqueue_style( self::STYLE_HANDLE );
	}

	/**
	 * Returns the number of published services.
	 *
	 * @since 1.1.0
	 *
	 * @return int
	 */
	private function published_count() {
		$counts = wp_count_posts( Post_Type::POST_TYPE );

		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}

	/**
	 * Renders the page.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function render() {
		// add_submenu_page() already gates the menu; re-check for direct hits.
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'services-calculator' ) );
		}

		$published = $this->published_count();
		$new_url   = admin_url( 'post-new.php?post_type=' . Post_Type::POST_TYPE );
		?>
		<div class="wrap rspc-admin">
			<h1><?php esc_html_e( 'Services Calculator — How It Works', 'services-calculator' ); ?></h1>

			<p class="rspc-admin__lede">
				<?php
				esc_html_e(
					'This plugin turns your Services into an interactive pricing calculator. Customers pick one service and any optional add-ons, and the total updates as they choose.',
					'services-calculator'
				);
				?>
			</p>

			<?php $this->render_status( $published, $new_url ); ?>
			<?php $this->render_quick_start( $new_url ); ?>
			<?php $this->render_shortcode_reference(); ?>
			<?php $this->render_fields_reference(); ?>
			<?php $this->render_calculator_explainer(); ?>
			<?php $this->render_addons_table(); ?>
			<?php $this->render_preview_list( $published ); ?>
			<?php $this->render_developer_reference(); ?>
			<?php $this->render_troubleshooting(); ?>
		</div>
		<?php
	}

	/**
	 * Renders the live status panel.
	 *
	 * @since 1.1.0
	 *
	 * @param int    $published Number of published services.
	 * @param string $new_url   URL of the "add service" screen.
	 * @return void
	 */
	private function render_status( $published, $new_url ) {
		$is_ready = $published > 0;
		$state    = $is_ready ? 'ok' : 'warn';
		?>
		<div class="rspc-status rspc-status--<?php echo esc_attr( $state ); ?>">
			<p class="rspc-status__headline">
				<?php
				if ( $is_ready ) {
					printf(
						/* translators: %s: number of published services. */
						esc_html( _n( '%s published service', '%s published services', $published, 'services-calculator' ) ),
						esc_html( number_format_i18n( $published ) )
					);
				} else {
					esc_html_e( 'No published services yet', 'services-calculator' );
				}
				?>
			</p>

			<p class="rspc-status__detail">
				<?php if ( ! $is_ready ) : ?>
					<?php esc_html_e( 'The calculator shows a friendly empty state until at least one service is published.', 'services-calculator' ); ?>
					<a href="<?php echo esc_url( $new_url ); ?>"><?php esc_html_e( 'Add your first service', 'services-calculator' ); ?></a>
				<?php elseif ( $published < Shortcode::SERVICE_COUNT ) : ?>
					<?php
					printf(
						/* translators: %d: number of services the calculator displays. */
						esc_html__( 'The calculator always shows the %d most recently modified services. Publish more to fill every slot.', 'services-calculator' ),
						(int) Shortcode::SERVICE_COUNT
					);
					?>
				<?php else : ?>
					<?php
					printf(
						/* translators: %d: number of services the calculator displays. */
						esc_html__( 'The calculator displays the %d most recently modified of these.', 'services-calculator' ),
						(int) Shortcode::SERVICE_COUNT
					);
					?>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Renders the quick start steps.
	 *
	 * @since 1.1.0
	 *
	 * @param string $new_url URL of the "add service" screen.
	 * @return void
	 */
	private function render_quick_start( $new_url ) {
		?>
		<div class="rspc-card">
			<h2><?php esc_html_e( 'Quick start', 'services-calculator' ); ?></h2>

			<ol class="rspc-steps">
				<li>
					<strong><?php esc_html_e( 'Create your services.', 'services-calculator' ); ?></strong>
					<?php esc_html_e( 'Give each one a title, a short excerpt and a featured image.', 'services-calculator' ); ?>
					<a href="<?php echo esc_url( $new_url ); ?>"><?php esc_html_e( 'Add New Service', 'services-calculator' ); ?></a>
				</li>
				<li>
					<strong><?php esc_html_e( 'Set the pricing.', 'services-calculator' ); ?></strong>
					<?php esc_html_e( 'In the Service Pricing box on the right, enter a base price and a delivery time in days.', 'services-calculator' ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'Place the shortcode.', 'services-calculator' ); ?></strong>
					<?php esc_html_e( 'Add it to any page, post or block where the calculator should appear.', 'services-calculator' ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'Publish and check.', 'services-calculator' ); ?></strong>
					<?php esc_html_e( 'Pick a service on the front end and confirm the total reacts to your selections.', 'services-calculator' ); ?>
				</li>
			</ol>
		</div>
		<?php
	}

	/**
	 * Renders the shortcode reference.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	private function render_shortcode_reference() {
		?>
		<div class="rspc-card">
			<h2><?php esc_html_e( 'The shortcode', 'services-calculator' ); ?></h2>

			<p><?php esc_html_e( 'Paste this wherever the calculator should render. In the block editor, use a Shortcode block.', 'services-calculator' ); ?></p>

			<p>
				<input
					type="text"
					class="rspc-copyfield large-text code"
					value="[<?php echo esc_attr( Shortcode::TAG ); ?>]"
					readonly
					aria-label="<?php esc_attr_e( 'Shortcode', 'services-calculator' ); ?>"
				>
			</p>

			<h3><?php esc_html_e( 'Attributes', 'services-calculator' ); ?></h3>

			<table class="widefat striped rspc-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Attribute', 'services-calculator' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Default', 'services-calculator' ); ?></th>
						<th scope="col"><?php esc_html_e( 'What it does', 'services-calculator' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td><code>heading</code></td>
						<td><code><?php esc_html_e( 'Build your package', 'services-calculator' ); ?></code></td>
						<td><?php esc_html_e( 'The heading shown above the calculator.', 'services-calculator' ); ?></td>
					</tr>
					<tr>
						<td><code>subheading</code></td>
						<td><em><?php esc_html_e( 'a short explainer', 'services-calculator' ); ?></em></td>
						<td><?php esc_html_e( 'The line under the heading. Pass an empty value to hide it.', 'services-calculator' ); ?></td>
					</tr>
					<tr>
						<td><code>eyebrow</code></td>
						<td><code><?php esc_html_e( 'Pricing calculator', 'services-calculator' ); ?></code></td>
						<td><?php esc_html_e( 'The small label above the heading. Pass an empty value to hide it.', 'services-calculator' ); ?></td>
					</tr>
					<tr>
						<td><code>align</code></td>
						<td><code>wide</code></td>
						<td>
							<?php esc_html_e( 'How much width the calculator takes. "wide" uses your theme\'s wide width, which the two column layout needs; "full" spans the window; "content" keeps it inside the normal text column.', 'services-calculator' ); ?>
						</td>
					</tr>
				</tbody>
			</table>

			<p class="rspc-muted">
				<?php esc_html_e( 'Example:', 'services-calculator' ); ?>
				<code>[<?php echo esc_html( Shortcode::TAG ); ?> heading="<?php esc_html_e( 'Choose your package', 'services-calculator' ); ?>"]</code>
			</p>
		</div>
		<?php
	}

	/**
	 * Renders the service field reference.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	private function render_fields_reference() {
		?>
		<div class="rspc-card">
			<h2><?php esc_html_e( 'Service fields', 'services-calculator' ); ?></h2>

			<table class="widefat striped rspc-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Field', 'services-calculator' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Accepts', 'services-calculator' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Notes', 'services-calculator' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td><?php esc_html_e( 'Title', 'services-calculator' ); ?></td>
						<td><?php esc_html_e( 'Text', 'services-calculator' ); ?></td>
						<td><?php esc_html_e( 'Shown as the name of the option.', 'services-calculator' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Excerpt', 'services-calculator' ); ?></td>
						<td><?php esc_html_e( 'Short text', 'services-calculator' ); ?></td>
						<td><?php esc_html_e( 'Used as the description. Falls back to the first 24 words of the content.', 'services-calculator' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Featured image', 'services-calculator' ); ?></td>
						<td><?php esc_html_e( 'Image', 'services-calculator' ); ?></td>
						<td><?php esc_html_e( 'Optional. The card simply omits the image when none is set.', 'services-calculator' ); ?></td>
					</tr>
					<tr>
						<td><code>base_price</code></td>
						<td><?php esc_html_e( 'Number, 0 or more', 'services-calculator' ); ?></td>
						<td><?php esc_html_e( 'Digits only, up to two decimals. Negative or invalid values are stored as 0; clearing the field unsets it.', 'services-calculator' ); ?></td>
					</tr>
					<tr>
						<td><code>delivery_time_days</code></td>
						<td><?php esc_html_e( 'Whole number, 0 or more', 'services-calculator' ); ?></td>
						<td><?php esc_html_e( 'Leave at 0 to show "Delivery time on request" instead of a day count.', 'services-calculator' ); ?></td>
					</tr>
				</tbody>
			</table>

			<p class="rspc-muted">
				<?php esc_html_e( 'Both pricing fields are available over the REST API, so headless front ends and imports can read and write them.', 'services-calculator' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Explains the selection and pricing rules.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	private function render_calculator_explainer() {
		?>
		<div class="rspc-card">
			<h2><?php esc_html_e( 'How the calculator behaves', 'services-calculator' ); ?></h2>

			<ul class="rspc-list">
				<li>
					<strong><?php esc_html_e( 'One service at a time.', 'services-calculator' ); ?></strong>
					<?php esc_html_e( 'Services are radio buttons, so choosing a different one replaces the current choice rather than adding to it.', 'services-calculator' ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'Any number of add-ons.', 'services-calculator' ); ?></strong>
					<?php esc_html_e( 'Add-ons are checkboxes and are priced on top of the service base price, never folded into it.', 'services-calculator' ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'Delivery adjusts.', 'services-calculator' ); ?></strong>
					<?php esc_html_e( 'Each add-on can lengthen or shorten the estimate. The result never drops below one day.', 'services-calculator' ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'Exact money.', 'services-calculator' ); ?></strong>
					<?php esc_html_e( 'Totals are calculated in whole cents and only converted for display, so rounding errors cannot creep in.', 'services-calculator' ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'Accessible by default.', 'services-calculator' ); ?></strong>
					<?php esc_html_e( 'Every control is labelled, the groups are keyboard navigable, and the total is announced to screen readers as it changes.', 'services-calculator' ); ?>
				</li>
			</ul>
		</div>
		<?php
	}

	/**
	 * Lists the add-ons that are currently configured.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	private function render_addons_table() {
		$addons = Shortcode::get_addons();
		?>
		<div class="rspc-card">
			<h2><?php esc_html_e( 'Add-ons currently offered', 'services-calculator' ); ?></h2>

			<?php if ( empty( $addons ) ) : ?>
				<p><?php esc_html_e( 'No add-ons are configured, so the calculator shows services only.', 'services-calculator' ); ?></p>
			<?php else : ?>
				<table class="widefat striped rspc-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Add-on', 'services-calculator' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Price', 'services-calculator' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Delivery effect', 'services-calculator' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $addons as $addon ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( $addon['label'] ); ?></strong>
									<?php if ( '' !== $addon['description'] ) : ?>
										<br><span class="rspc-muted"><?php echo esc_html( $addon['description'] ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( Shortcode::format_price( $addon['price_cents'] ) ); ?></td>
								<td>
									<?php
									$days = (int) $addon['delivery_days'];

									if ( 0 === $days ) {
										esc_html_e( 'No change', 'services-calculator' );
									} elseif ( $days > 0 ) {
										printf(
											/* translators: %d: number of days. */
											esc_html( _n( 'Adds %d day', 'Adds %d days', $days, 'services-calculator' ) ),
											(int) $days
										);
									} else {
										printf(
											/* translators: %d: number of days. */
											esc_html( _n( 'Saves %d day', 'Saves %d days', absint( $days ), 'services-calculator' ) ),
											absint( $days )
										);
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<p class="rspc-muted">
					<?php esc_html_e( 'Add-ons are defined in code and can be changed with the rspc_addons filter shown below.', 'services-calculator' ); ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Shows which services would currently appear, in order.
	 *
	 * @since 1.1.0
	 *
	 * @param int $published Number of published services.
	 * @return void
	 */
	private function render_preview_list( $published ) {
		if ( $published < 1 ) {
			return;
		}

		$query = Shortcode::query_services();

		if ( ! $query->have_posts() ) {
			wp_reset_postdata();

			return;
		}
		?>
		<div class="rspc-card">
			<h2><?php esc_html_e( 'Showing right now', 'services-calculator' ); ?></h2>

			<p><?php esc_html_e( 'These are the services the shortcode would render, in order. Updating any service moves it to the front.', 'services-calculator' ); ?></p>

			<table class="widefat striped rspc-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Service', 'services-calculator' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Base price', 'services-calculator' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Delivery', 'services-calculator' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Last modified', 'services-calculator' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					while ( $query->have_posts() ) :
						$query->the_post();

						$post_id = get_the_ID();
						$cents   = Meta_Fields::get_price_cents( $post_id );
						$days    = Meta_Fields::get_delivery_days( $post_id );
						?>
						<tr>
							<td>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $post_id ) ); ?>">
									<?php echo esc_html( get_the_title( $post_id ) ); ?>
								</a>
							</td>
							<td>
								<?php if ( $cents > 0 ) : ?>
									<?php echo esc_html( Shortcode::format_price( $cents ) ); ?>
								<?php else : ?>
									<span class="rspc-flag"><?php esc_html_e( 'Not set', 'services-calculator' ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $days > 0 ) : ?>
									<?php
									printf(
										/* translators: %d: number of days. */
										esc_html( _n( '%d day', '%d days', $days, 'services-calculator' ) ),
										(int) $days
									);
									?>
								<?php else : ?>
									<span class="rspc-flag"><?php esc_html_e( 'On request', 'services-calculator' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( get_the_modified_date( '', $post_id ) ); ?></td>
						</tr>
						<?php
					endwhile;
					wp_reset_postdata();
					?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Lists the filters the plugin exposes.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	private function render_developer_reference() {
		?>
		<div class="rspc-card">
			<h2><?php esc_html_e( 'For developers', 'services-calculator' ); ?></h2>

			<table class="widefat striped rspc-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Filter', 'services-calculator' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Changes', 'services-calculator' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td><code>rspc_addons</code></td>
						<td><?php esc_html_e( 'The add-on list: label, description, price in cents, delivery day adjustment.', 'services-calculator' ); ?></td>
					</tr>
					<tr>
						<td><code>rspc_currency_settings</code></td>
						<td><?php esc_html_e( 'Currency symbol, symbol position, decimal places and separators.', 'services-calculator' ); ?></td>
					</tr>
					<tr>
						<td><code>rspc_query_args</code></td>
						<td><?php esc_html_e( 'The query used to pick which services appear.', 'services-calculator' ); ?></td>
					</tr>
					<tr>
						<td><code>rspc_post_type_args</code></td>
						<td><?php esc_html_e( 'How the Services post type is registered.', 'services-calculator' ); ?></td>
					</tr>
				</tbody>
			</table>

			<p><?php esc_html_e( 'Prices in the add-on filter are whole cents, so 25000 means 250.00.', 'services-calculator' ); ?></p>

			<pre class="rspc-code"><code><?php
			echo esc_html(
				"add_filter( 'rspc_addons', function ( \$addons ) {\n" .
				"    \$addons[] = array(\n" .
				"        'id'            => 'hosting',\n" .
				"        'label'         => 'Managed hosting, 12 months',\n" .
				"        'description'   => 'Backups, updates and uptime monitoring.',\n" .
				"        'price_cents'   => 36000,\n" .
				"        'delivery_days' => 0,\n" .
				"    );\n\n" .
				"    return \$addons;\n" .
				"} );"
			);
			?></code></pre>
		</div>
		<?php
	}

	/**
	 * Renders the troubleshooting notes.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	private function render_troubleshooting() {
		?>
		<div class="rspc-card">
			<h2><?php esc_html_e( 'Troubleshooting', 'services-calculator' ); ?></h2>

			<dl class="rspc-faq">
				<dt><?php esc_html_e( 'The shortcode prints as plain text.', 'services-calculator' ); ?></dt>
				<dd><?php esc_html_e( 'It is inside a code or preformatted block. Use a Shortcode block, or plain paragraph text.', 'services-calculator' ); ?></dd>

				<dt><?php esc_html_e( 'The calculator looks unstyled.', 'services-calculator' ); ?></dt>
				<dd><?php esc_html_e( 'Styles load only on pages that contain the shortcode. If you render it from a template or a widget, make sure the shortcode is executed rather than printed.', 'services-calculator' ); ?></dd>

				<dt><?php esc_html_e( 'A service is missing from the list.', 'services-calculator' ); ?></dt>
				<dd>
					<?php
					printf(
						/* translators: %d: number of services the calculator displays. */
						esc_html__( 'Only the %d most recently modified published services appear. Drafts and pending services are never shown.', 'services-calculator' ),
						(int) Shortcode::SERVICE_COUNT
					);
					?>
				</dd>

				<dt><?php esc_html_e( 'A price shows as zero.', 'services-calculator' ); ?></dt>
				<dd><?php esc_html_e( 'The base price is empty or was rejected as invalid. Open the service and re-enter it using digits only.', 'services-calculator' ); ?></dd>

				<dt><?php esc_html_e( 'The total does not change.', 'services-calculator' ); ?></dt>
				<dd><?php esc_html_e( 'Another plugin or theme script is likely failing earlier on the page. Check the browser console for errors.', 'services-calculator' ); ?></dd>
			</dl>
		</div>
		<?php
	}
}
