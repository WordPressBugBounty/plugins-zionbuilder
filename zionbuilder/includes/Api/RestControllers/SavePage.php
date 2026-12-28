<?php

namespace ZionBuilder\Api\RestControllers;

use ZionBuilder\Api\RestApiController;
use ZionBuilder\Plugin;
use ZionBuilder\CSSClasses;
use ZionBuilder\Variables;
use ZionBuilder\ElementTypeStyles;
use ZionBuilder\ThemeStyles;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class SavePage
 *
 * @package ZionBuilder\Api\RestControllers
 */
class SavePage extends RestApiController {

	/**
	 * Api endpoint namespace
	 *
	 * @var string
	 */
	protected $namespace = 'zionbuilder/v1';

	/**
	 * Api endpoint
	 *
	 * @var string
	 */
	protected $base = 'save-page';

	/**
	 * Register routes
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->base,
			[
				[
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => [ $this, 'save_item' ],
					'permission_callback' => [ $this, 'save_item_permissions_check' ],
				],
				'schema' => [ $this, 'get_public_item_schema' ],
			]
		);
	}

	/**
	 * Checks if a given request to save page
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request full details about the request
	 *
	 * @return \WP_Error|bool true if the request has read access for the item, WP_Error object otherwise
	 */
	public function save_item_permissions_check( $request ) {
		if ( ! $this->userCan( $request ) ) {
			return new \WP_Error( 'rest_forbidden', esc_html__( 'You do not have permissions to save this resource.', 'zionbuilder' ), [ 'status' => $this->authorization_status_code() ] );
		}

		return true;
	}

	/**
	 * This function will save the page builder pages
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return mixed|\WP_REST_Response
	 */
	public function save_item( $request ) {
		$params = $request->get_json_params();

		// update the page with the new changes
		$post_instance = Plugin::$instance->post_manager->get_post_instance( $params['page_id'] );

		if ( ! $post_instance ) {
			return;
		}

		// Set global post
		global $post;
		// phpcs:ignore
		$post = get_post( $params['page_id'], OBJECT );

		$was_published = $post && 'publish' === $post->post_status;

		$save_post_data = $post_instance->save( $params );

		// Refused changes (for example custom PHP) stop the whole save, so nothing else is written
		if ( is_wp_error( $save_post_data ) ) {
			return $save_post_data;
		}

		if ( ! $save_post_data ) {
			return new \WP_Error( 'save_error', esc_html__( 'You do not have permissions to save this page.', 'zionbuilder' ), [ 'status' => 403 ] );
		}

		// Save css classes
		$css_classes = $request->get_param( 'css_classes' );
		if ( null !== $css_classes ) {
			// Save the css classes
			CSSClasses::save_classes( $css_classes );
		}

		// Save variables (collections, folders and variables)
		$variables = $request->get_param( 'variables' );
		if ( is_array( $variables ) ) {
			Variables::save_data( $variables );
		}

		// Save global element type styles
		$element_type_styles_global = $request->get_param( 'element_type_styles_global' );
		if ( null !== $element_type_styles_global ) {
			ElementTypeStyles::save_global_styles( $element_type_styles_global );
		}

		// Save page element type styles
		$element_type_styles_page = $request->get_param( 'element_type_styles_page' );
		if ( null !== $element_type_styles_page ) {
			ElementTypeStyles::save_page_styles( $params['page_id'], $element_type_styles_page );
		}

		// Save Theme Styles (base HTML element styles)
		$theme_styles = $request->get_param( 'theme_styles' );
		if ( is_array( $theme_styles ) && ! ThemeStyles::save( $theme_styles ) ) {
			return new \WP_Error( 'theme_styles_save_failed', esc_html__( 'There was a problem saving the Theme Styles.', 'zionbuilder' ), [ 'status' => 500 ] );
		}

		do_action( 'zionbuilder/page/save', $params );

		$message = [ 'message' => esc_html__( 'Page successfully saved!', 'zionbuilder' ) ];

		// First publish: the editor says "published" and links to the page
		if ( ! $was_published && 'publish' === get_post_status( $params['page_id'] ) ) {
			$message['published'] = true;
			$message['permalink'] = get_permalink( $params['page_id'] );
		}

		return rest_ensure_response( $message );
	}
}
