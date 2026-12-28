<?php

namespace ZionBuilder\SiteSetup;

use ZionBuilder\Api\RestApiController;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Saves the getting started wizard steps
 */
class RestController extends RestApiController {
	protected $namespace = 'zionbuilder/v1';
	protected $base      = 'site-setup';

	/**
	 * Register routes
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->base,
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_item' ],
					'permission_callback' => [ $this, 'permissions_check' ],
				],
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'update_item' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => [
						'site_title'    => [
							'type' => 'string',
						],
						'logo_id'       => [
							'type' => 'integer',
						],
						'favicon_id'    => [
							'type' => 'integer',
						],
						'primary_color' => [
							'type' => 'string',
						],
						'site_mode'     => [
							'type' => 'string',
							'enum' => SiteMode::get_modes(),
						],
						'completed'     => [
							'type' => 'boolean',
						],
					],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->base . '/start-building',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'start_building' ],
					'permission_callback' => [ $this, 'permissions_check' ],
				],
			]
		);
	}

	/**
	 * @param \WP_REST_Request $request
	 *
	 * @return true|\WP_Error
	 */
	public function permissions_check( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- REST callback signature
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'rest_forbidden', esc_html__( 'You do not have permissions to change the site setup.', 'zionbuilder' ), [ 'status' => $this->authorization_status_code() ] );
		}

		return true;
	}

	/**
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response
	 */
	public function get_item( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- REST callback signature
		return rest_ensure_response( SiteSetup::get_state() );
	}

	/**
	 * Creates a new page with the builder enabled and returns its editor URL.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function start_building() {
		return rest_ensure_response( SiteSetup::create_start_page() );
	}

	/**
	 * Saves only the fields that were sent
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( $request ) {
		if ( $request->has_param( 'site_title' ) ) {
			$saved = SiteSetup::save_site_title( (string) $request->get_param( 'site_title' ) );

			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}

		if ( $request->has_param( 'logo_id' ) ) {
			$saved = SiteSetup::save_logo( $request->get_param( 'logo_id' ) );

			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}

		if ( $request->has_param( 'favicon_id' ) ) {
			$saved = SiteSetup::save_favicon( $request->get_param( 'favicon_id' ) );

			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}

		if ( $request->has_param( 'primary_color' ) && '' !== $request->get_param( 'primary_color' ) ) {
			$saved = SiteColors::set_primary_color( (string) $request->get_param( 'primary_color' ) );

			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}

		if ( $request->has_param( 'site_mode' ) ) {
			if ( ! current_user_can( 'switch_themes' ) ) {
				return new \WP_Error( 'rest_forbidden', esc_html__( 'You do not have permissions to change the site theme.', 'zionbuilder' ), [ 'status' => $this->authorization_status_code() ] );
			}

			$saved = SiteMode::set_mode( (string) $request->get_param( 'site_mode' ) );

			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}

		if ( $request->has_param( 'completed' ) ) {
			SiteSetup::set_completed( (bool) $request->get_param( 'completed' ) );
		}

		return rest_ensure_response( SiteSetup::get_state() );
	}
}
