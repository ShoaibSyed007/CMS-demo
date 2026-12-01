<?php
/**
 * Plugin Name:       Services Pricing Calculator
 * Description:       Registers a Services post type with pricing metadata and renders an interactive, accessible pricing calculator through the [services_calculator] shortcode.
 * Version:           1.3.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Syed Shoaib Akhtar
 * Copyright:         Copyright (c) 2026 Syed Shoaib Akhtar. All rights reserved.
 * License:           Proprietary - All Rights Reserved
 * License URI:       https://github.com/ShoaibSyed007/CMS-demo/blob/main/LICENSE
 * Text Domain:       services-calculator
 * Domain Path:       /languages
 *
 * @package Ropstam\ServicesCalculator
 */

namespace Ropstam\ServicesCalculator;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.3.1';

define( __NAMESPACE__ . '\PLUGIN_FILE', __FILE__ );
define( __NAMESPACE__ . '\PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( __NAMESPACE__ . '\PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once PLUGIN_PATH . 'includes/class-post-type.php';
require_once PLUGIN_PATH . 'includes/class-meta-fields.php';
require_once PLUGIN_PATH . 'includes/class-shortcode.php';
require_once PLUGIN_PATH . 'includes/class-admin-page.php';
require_once PLUGIN_PATH . 'includes/class-woocommerce.php';

/**
 * Wires the plugin's components to WordPress.
 *
 * Kept deliberately small: each component registers its own hooks so that the
 * bootstrap has no knowledge of their internals.
 *
 * @since 1.0.0
 */
final class Plugin {

	/**
	 * Single plugin instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Post type component.
	 *
	 * @var Post_Type
	 */
	private $post_type;

	/**
	 * Meta fields component.
	 *
	 * @var Meta_Fields
	 */
	private $meta_fields;

	/**
	 * Shortcode component.
	 *
	 * @var Shortcode
	 */
	private $shortcode;

	/**
	 * Admin reference page component.
	 *
	 * @var Admin_Page
	 */
	private $admin_page;

	/**
	 * WooCommerce bridge.
	 *
	 * @var WooCommerce
	 */
	private $woocommerce;

	/**
	 * Returns the shared plugin instance.
	 *
	 * @since 1.0.0
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Builds the components.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		$this->post_type   = new Post_Type();
		$this->meta_fields = new Meta_Fields();
		$this->shortcode   = new Shortcode();
		$this->admin_page  = new Admin_Page();
		$this->woocommerce = new WooCommerce();
	}

	/**
	 * Registers every hook the plugin needs.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function boot() {
		$this->post_type->register_hooks();
		$this->meta_fields->register_hooks();
		$this->shortcode->register_hooks();

		/*
		 * WooCommerce must be deferred. Plugins load in alphabetical order, so
		 * services-calculator runs before woocommerce and class_exists() is
		 * still false here. Binding at this point silently skipped every
		 * WooCommerce hook while the front end, which renders much later, saw
		 * WooCommerce as available and offered a checkout button that posted
		 * to a dead endpoint.
		 */
		add_action( 'plugins_loaded', array( $this->woocommerce, 'register_hooks' ) );

		if ( is_admin() ) {
			$this->admin_page->register_hooks();
		}
	}

	/**
	 * Runs on activation.
	 *
	 * The post type must exist before rewrite rules are flushed, otherwise the
	 * `services` permalinks 404 until the next time permalinks are saved.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function activate() {
		( new Post_Type() )->register_post_type();
		( new Meta_Fields() )->register_meta();

		// Provision the carrier product when a store is already present.
		if ( WooCommerce::is_active() ) {
			WooCommerce::get_product_id();
		}

		flush_rewrite_rules();
	}

	/**
	 * Runs on deactivation.
	 *
	 * Post meta and posts are intentionally left untouched so that deactivating
	 * the plugin never destroys merchant data.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}
}

register_activation_hook( __FILE__, array( __NAMESPACE__ . '\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( __NAMESPACE__ . '\Plugin', 'deactivate' ) );

Plugin::instance()->boot();
