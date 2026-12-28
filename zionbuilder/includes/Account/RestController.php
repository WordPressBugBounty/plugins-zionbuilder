<?php

namespace ZionBuilder\Account;

use ZionBuilder\Api\RestApiController;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Account REST routes.
 */
class RestController extends RestApiController {
	protected $namespace = 'zionbuilder/v1';
	protected $base      = 'account';

	/**
	 * Account client.
	 *
	 * @var Account
	 */
	private $account = null;

	public function __construct( Account $account ) {
		$this->account = $account;
	}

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
					'callback'            => [ $this, 'get_status' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => [
						'refresh' => [
							'type'        => 'string',
							'enum'        => [ 'stale', 'now' ],
							'description' => 'Ask the server first: when the stored data is older than 10 minutes, or now. Without it, the stored data is returned.',
						],
					],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->base . '/connect-url',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'connect_url' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => [
						'return_to' => [
							'type' => 'string',
						],
						'popup'     => [
							'type'    => 'boolean',
							'default' => false,
						],
					],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->base . '/disconnect',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'disconnect' ],
					'permission_callback' => [ $this, 'permissions_check' ],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->base . '/license',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'activate_license' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => [
						'license_key' => [
							'type'     => 'string',
							'required' => true,
						],
					],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->base . '/beta',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'set_beta_updates' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => [
						'enabled' => [
							'type'     => 'boolean',
							'required' => true,
						],
					],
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
			return new \WP_Error( 'rest_forbidden', esc_html__( 'You do not have permissions to manage the account.', 'zionbuilder' ), [ 'status' => $this->authorization_status_code() ] );
		}

		return true;
	}

	/**
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_status( $request ) {
		$refresh = $request->get_param( 'refresh' );

		if ( 'now' === $refresh ) {
			$result = $this->account->heartbeat->refresh( 10 );

			if ( is_wp_error( $result ) ) {
				return new \WP_Error( 'refresh_failed', __( 'The Zion Builder server could not be reached. Please try again later.', 'zionbuilder' ), [ 'status' => 502 ] );
			}
		} elseif ( 'stale' === $refresh && ! $this->account->is_api_paused() ) {
			// The stored data is shown when this fails
			$this->account->heartbeat->refresh( 10 * MINUTE_IN_SECONDS );
		}

		return rest_ensure_response( $this->account->get_data() );
	}

	/**
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response
	 */
	public function connect_url( $request ) {
		$return_to = (string) $request->get_param( 'return_to' );
		$popup     = (bool) $request->get_param( 'popup' );

		return rest_ensure_response( [ 'url' => $this->account->connect->get_connect_url( $return_to, $popup ) ] );
	}

	/**
	 * @return \WP_REST_Response
	 */
	public function disconnect() {
		$this->account->disconnect();

		return rest_ensure_response( $this->account->get_data() );
	}
	/**
	 * Activates a license key entered by hand.
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function activate_license( $request ) {
		$result = License::activate_license( (string) $request->get_param( 'license_key' ) );

		if ( is_wp_error( $result ) ) {
			return new \WP_Error( 'license_not_activated', $result->get_error_message(), [ 'status' => 400 ] );
		}

		return rest_ensure_response( $this->account->get_data() );
	}

	/**
	 * Turns beta updates on or off for this site.
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function set_beta_updates( $request ) {
		$result = $this->account->set_beta_updates( (bool) $request->get_param( 'enabled' ) );

		if ( is_wp_error( $result ) ) {
			$needs_license = 'license_required' === $result->get_error_code();

			return new \WP_Error(
				$result->get_error_code(),
				$needs_license ? __( 'A valid Pro license is required to enable beta updates.', 'zionbuilder' ) : $result->get_error_message(),
				[ 'status' => $needs_license ? 403 : 400 ]
			);
		}

		return rest_ensure_response( $this->account->get_data() );
	}
}
