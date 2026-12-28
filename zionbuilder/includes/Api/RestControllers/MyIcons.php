<?php

namespace ZionBuilder\Api\RestControllers;

use ZionBuilder\Api\RestApiController;
use ZionBuilder\Plugin;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class MyIcons
 *
 * Handles the SVG icons users add to the "My icons" pack from the editor
 *
 * @package ZionBuilder\Api\RestControllers
 */
class MyIcons extends RestApiController {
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
	protected $base = 'my-icons';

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
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'create_item' ],
					'permission_callback' => [ $this, 'manage_icons_permissions_check' ],
				],
				[
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => [ $this, 'delete_item' ],
					'permission_callback' => [ $this, 'manage_icons_permissions_check' ],
				],
				'schema' => [ $this, 'get_public_item_schema' ],
			]
		);
	}

	/**
	 * Same capability as the builder's file uploads
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_Error|bool
	 */
	public function manage_icons_permissions_check( $request ) {
		if ( ! current_user_can( 'publish_posts' ) ) {
			return new \WP_Error( 'rest_forbidden', esc_html__( 'You do not have permissions to edit this resource.', 'zionbuilder' ), [ 'status' => $this->authorization_status_code() ] );
		}

		return true;
	}

	/**
	 * Saves an SVG to the "My icons" pack
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return mixed|\WP_Error|\WP_REST_Response
	 */
	public function create_item( $request ) {
		$icons = Plugin::instance()->icons;
		$icon  = $icons->add_my_icon( (string) $request->get_param( 'name' ), $request->get_param( 'svg' ) );

		if ( is_wp_error( $icon ) ) {
			$icon->add_data( [ 'status' => 400 ] );
			return $icon;
		}

		return rest_ensure_response(
			[
				'icon' => $icon,
				'pack' => $icons->get_my_icons_pack(),
			]
		);
	}

	/**
	 * Removes an icon from the "My icons" pack
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return mixed|\WP_Error|\WP_REST_Response
	 */
	public function delete_item( $request ) {
		$icons = Plugin::instance()->icons;

		if ( ! $icons->delete_my_icon( (string) $request->get_param( 'id' ) ) ) {
			return new \WP_Error( 'missing_icon', __( 'Could not find the icon to delete.', 'zionbuilder' ), [ 'status' => 404 ] );
		}

		return rest_ensure_response( [ 'pack' => $icons->get_my_icons_pack() ] );
	}
}
