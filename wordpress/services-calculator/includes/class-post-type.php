<?php
/**
 * Registers the Services custom post type.
 *
 * @package Ropstam\ServicesCalculator
 */

namespace Ropstam\ServicesCalculator;

defined( 'ABSPATH' ) || exit;

/**
 * Handles registration of the `services` post type.
 *
 * @since 1.0.0
 */
class Post_Type {

	/**
	 * Post type key.
	 *
	 * @var string
	 */
	const POST_TYPE = 'services';

	/**
	 * Hooks the component into WordPress.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'init', array( $this, 'register_post_type' ) );
	}

	/**
	 * Registers the Services post type.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_post_type() {
		$labels = array(
			'name'                  => _x( 'Services', 'Post type general name', 'services-calculator' ),
			'singular_name'         => _x( 'Service', 'Post type singular name', 'services-calculator' ),
			'menu_name'             => _x( 'Services', 'Admin Menu text', 'services-calculator' ),
			'name_admin_bar'        => _x( 'Service', 'Add New on Toolbar', 'services-calculator' ),
			'add_new'               => __( 'Add New', 'services-calculator' ),
			'add_new_item'          => __( 'Add New Service', 'services-calculator' ),
			'new_item'              => __( 'New Service', 'services-calculator' ),
			'edit_item'             => __( 'Edit Service', 'services-calculator' ),
			'view_item'             => __( 'View Service', 'services-calculator' ),
			'view_items'            => __( 'View Services', 'services-calculator' ),
			'all_items'             => __( 'All Services', 'services-calculator' ),
			'search_items'          => __( 'Search Services', 'services-calculator' ),
			'not_found'             => __( 'No services found.', 'services-calculator' ),
			'not_found_in_trash'    => __( 'No services found in Trash.', 'services-calculator' ),
			'featured_image'        => __( 'Service image', 'services-calculator' ),
			'set_featured_image'    => __( 'Set service image', 'services-calculator' ),
			'remove_featured_image' => __( 'Remove service image', 'services-calculator' ),
			'use_featured_image'    => __( 'Use as service image', 'services-calculator' ),
			'archives'              => __( 'Service archives', 'services-calculator' ),
			'item_published'        => __( 'Service published.', 'services-calculator' ),
			'item_updated'          => __( 'Service updated.', 'services-calculator' ),
		);

		$args = array(
			'labels'             => $labels,
			'description'        => __( 'Services offered, with pricing and delivery metadata.', 'services-calculator' ),
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'show_in_nav_menus'  => true,
			'show_in_admin_bar'  => true,
			'show_in_rest'       => true,
			'rest_base'          => self::POST_TYPE,
			'menu_position'      => 20,
			'menu_icon'          => 'dashicons-portfolio',
			'capability_type'    => 'post',
			'map_meta_cap'       => true,
			'hierarchical'       => false,
			'supports'           => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
			'has_archive'        => true,
			'rewrite'            => array(
				'slug'       => self::POST_TYPE,
				'with_front' => false,
				'feeds'      => true,
				'pages'      => true,
			),
			'query_var'          => true,
			'can_export'         => true,
			'delete_with_user'   => false,
		);

		/**
		 * Filters the arguments used to register the Services post type.
		 *
		 * @since 1.0.0
		 *
		 * @param array $args Post type arguments.
		 */
		$args = apply_filters( 'rspc_post_type_args', $args );

		register_post_type( self::POST_TYPE, $args );
	}
}
