<?php

namespace ZionBuilder\Api;

use ZionBuilder\Permissions;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class RestApiController
 *
 * @package ZionBuilder\Api
 */
class RestApiController extends \WP_REST_Controller {
	protected $namespace = '/zionbuilder/v1';
	protected $base      = '';

	public function get_controller_id() {
		return $this->namespace . '/' . $this->base;
	}

	/**
	 * Initialize the class' default functionality
	 */
	public function init() {
		$this->register_routes();
	}

	/**
	 * Register routes
	 */
	public function register_routes() {
	}

	// Sets up the proper HTTP status code for authorization.
	public function authorization_status_code() {
		$status = 401;

		if ( is_user_logged_in() ) {
			$status = 403;
		}

		return $status;
	}

	/**
	 * Check to see whether or not the current user has permissions to trigger the specified $action_name
	 *
	 * @return bool
	 */
	public function userCan( $request ) {
		return apply_filters( 'zionbuilder/rest/user_can', Permissions::user_allowed_edit(), $request );
	}

	/**
	 * Default permission check for REST routes: builder access is required.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return true|\WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		if ( ! $this->userCan( $request ) ) {
			return new \WP_Error( 'rest_forbidden', esc_html__( 'You do not have permissions to view this resource.', 'zionbuilder' ), [ 'status' => $this->authorization_status_code() ] );
		}

		return true;
	}
}
