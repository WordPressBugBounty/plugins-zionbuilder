<?php

namespace ZionBuilder\Account;

use ZionBuilder\Plugin;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! defined( 'ZIONBUILDER_API_URL' ) ) {
	define( 'ZIONBUILDER_API_URL', 'https://api.zionbuilder.io' );
}

if ( ! defined( 'ZIONBUILDER_ACCOUNT_URL' ) ) {
	define( 'ZIONBUILDER_ACCOUNT_URL', 'https://my.zionbuilder.io' );
}

/**
 * Account client for my.zionbuilder.io: base URLs, stored site connection, HTTP requests and initial data.
 */
class Account {
	const OPTION              = 'zionbuilder_account';
	const OPTION_BETA_UPDATES = 'zionbuilder_beta_updates';
	const OPTION_API_PAUSE    = 'zionbuilder_api_pause';

	/**
	 * Seconds to wait before the next background request, by number of failures in a row.
	 */
	const PAUSES = [ 5 * MINUTE_IN_SECONDS, 30 * MINUTE_IN_SECONDS, 2 * HOUR_IN_SECONDS, 12 * HOUR_IN_SECONDS ];

	/**
	 * Connect flow helper.
	 *
	 * @var Connect
	 */
	public $connect = null;

	/**
	 * Routine server call and the data it stores.
	 *
	 * @var Heartbeat
	 */
	public $heartbeat = null;

	public function __construct() {
		$this->connect   = new Connect( $this );
		$this->heartbeat = new Heartbeat( $this );

		add_action( 'zionbuilder/rest_api/register_controllers', [ $this, 'register_rest_controller' ] );
		add_filter( 'zionbuilder/admin/initial_data', [ $this, 'add_admin_data' ] );
		add_filter( 'zionbuilder/editor/initial_data', [ $this, 'add_editor_data' ] );
	}

	/**
	 * @param \ZionBuilder\Api\RestApi $rest_manager
	 *
	 * @return void
	 */
	public function register_rest_controller( $rest_manager ) {
		$rest_manager->register_controller( new RestController( $this ) );
	}

	/**
	 * API base URL.
	 *
	 * @return string
	 */
	public function get_api_url() {
		return untrailingslashit( (string) apply_filters( 'zionbuilder/account/api_url', ZIONBUILDER_API_URL ) );
	}

	/**
	 * Dashboard base URL.
	 *
	 * @return string
	 */
	public function get_account_url() {
		return untrailingslashit( (string) apply_filters( 'zionbuilder/account/account_url', ZIONBUILDER_ACCOUNT_URL ) );
	}

	/**
	 * @return array
	 */
	private function get_connection() {
		$connection = get_option( self::OPTION, [] );

		return is_array( $connection ) ? $connection : [];
	}

	/**
	 * @return bool
	 */
	public function is_connected() {
		$connection = $this->get_connection();

		return ! empty( $connection['token'] );
	}

	/**
	 * Stored user details, or null when the site is not connected.
	 *
	 * @return array|null
	 */
	public function get_user() {
		if ( ! $this->is_connected() ) {
			return null;
		}

		$connection = $this->get_connection();

		return [
			'website_id'   => isset( $connection['website_id'] ) ? $connection['website_id'] : '',
			'email'        => isset( $connection['email'] ) ? $connection['email'] : '',
			'name'         => isset( $connection['name'] ) ? $connection['name'] : '',
			'connected_at' => isset( $connection['connected_at'] ) ? $connection['connected_at'] : null,
		];
	}

	/**
	 * @return string
	 */
	public function get_token() {
		$connection = $this->get_connection();

		return isset( $connection['token'] ) ? (string) $connection['token'] : '';
	}

	/**
	 * Stores a new site connection.
	 *
	 * @param string $token
	 * @param mixed  $website_id
	 * @param string $email
	 * @param string $name
	 *
	 * @return void
	 */
	public function set_connection( $token, $website_id, $email, $name ) {
		update_option(
			self::OPTION,
			[
				'token'        => sanitize_text_field( (string) $token ),
				'website_id'   => sanitize_text_field( (string) $website_id ),
				'email'        => sanitize_text_field( (string) $email ),
				'name'         => sanitize_text_field( (string) $name ),
				'connected_at' => time(),
			],
			false
		);
	}

	/**
	 * Plan of the connected site, as of the last heartbeat.
	 *
	 * @return array|null
	 */
	public function get_plan() {
		return $this->is_connected() ? $this->heartbeat->get_data()['plan'] : null;
	}

	/**
	 * Stored beta-updates flag (synced by the heartbeat).
	 *
	 * @return bool
	 */
	public function get_beta_updates() {
		return (bool) get_option( self::OPTION_BETA_UPDATES, false );
	}

	/**
	 * Stores the beta-updates flag without autoloading it. Clears the cached
	 * update check and notifies listeners when the value changes.
	 *
	 * @param bool $enabled
	 *
	 * @return void
	 */
	public function store_beta_updates( $enabled ) {
		$enabled  = (bool) $enabled;
		$previous = $this->get_beta_updates();

		update_option( self::OPTION_BETA_UPDATES, $enabled ? 1 : 0, false );

		if ( $previous !== $enabled ) {
			delete_site_transient( 'update_plugins' );
			do_action( 'zionbuilder/account/beta_updates_changed', $enabled );
		}
	}

	/**
	 * Saves the beta-updates setting on the server for this connected site.
	 *
	 * @param bool $enabled
	 *
	 * @return bool|\WP_Error New state, or error from the server.
	 */
	public function set_beta_updates( $enabled ) {
		$enabled = (bool) $enabled;

		if ( ! $this->is_connected() ) {
			return new \WP_Error(
				'account_not_connected',
				__( 'This site is not connected to a Zion Builder account.', 'zionbuilder' ),
				[ 'status' => 401 ]
			);
		}

		$response = $this->request(
			'POST',
			$this->product_path( '/site/beta' ),
			[ 'enabled' => $enabled ],
			true
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$new_state = array_key_exists( 'beta_updates', $response ) ? (bool) $response['beta_updates'] : $enabled;
		$this->store_beta_updates( $new_state );

		// The release this site is offered depends on the setting. The setting is saved even if this call fails.
		$this->heartbeat->run();

		return $new_state;
	}

	/**
	 * Normalizes the plan payload returned by the server.
	 *
	 * @param mixed $plan
	 *
	 * @return array|null
	 */
	public function sanitize_plan( $plan ) {
		if ( ! is_array( $plan ) ) {
			return null;
		}

		$code = isset( $plan['code'] ) ? sanitize_text_field( (string) $plan['code'] ) : '';
		$name = isset( $plan['name'] ) ? sanitize_text_field( (string) $plan['name'] ) : '';

		if ( '' === $code || '' === $name ) {
			return null;
		}

		return [
			'code'    => $code,
			'name'    => $name,
			'status'  => isset( $plan['status'] ) ? sanitize_key( (string) $plan['status'] ) : '',
			'expires' => isset( $plan['expires'] ) ? sanitize_text_field( (string) $plan['expires'] ) : '',
			'source'  => isset( $plan['source'] ) ? sanitize_key( (string) $plan['source'] ) : '',
		];
	}

	/**
	 * Removes the local connection without calling the server.
	 *
	 * @return void
	 */
	public function disconnect_locally() {
		delete_option( self::OPTION );
		$this->heartbeat->store_plan( null );
	}

	/**
	 * Logs the site out and releases its license, in one request. The site is logged out even when the server can't be
	 * reached, so it never keeps a license it was logged out of.
	 *
	 * @return void
	 */
	public function disconnect() {
		$license_key = (string) License::get_license_key();

		if ( $this->is_connected() ) {
			$this->request( 'POST', '/v1/site/disconnect', (object) ( '' !== $license_key ? [ 'license' => $license_key ] : [] ), true );
		} elseif ( '' !== $license_key ) {
			// A key entered by hand, without an account
			License::release();
		}

		License::clear_stored_license();
		$this->disconnect_locally();
	}

	/**
	 * Builds a product-scoped API path (e.g. /license/activate → /v1/products/zionbuilder/license/activate).
	 *
	 * @param string $path    Path relative to the product root, with a leading slash.
	 * @param string $product Product slug.
	 *
	 * @return string
	 */
	public function product_path( $path, $product = 'zionbuilder' ) {
		return '/v1/products/' . rawurlencode( (string) $product ) . '/' . ltrim( (string) $path, '/' );
	}

	/**
	 * Account data sent to the admin page, wizard and editor. Reads stored data only.
	 *
	 * @return array
	 */
	public function get_data() {
		$user = $this->get_user();

		return [
			'connected'    => $this->is_connected(),
			'email'        => $user ? $user['email'] : '',
			'name'         => $user ? $user['name'] : '',
			'account_url'  => $this->get_account_url(),
			'plan'         => $this->get_plan(),
			'beta_updates' => $this->get_beta_updates(),
			'license'      => License::get_data(),
		];
	}

	/**
	 * Sends a JSON request to the account API.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   API path (e.g. /v1/site/me).
	 * @param mixed|null $body   Request body, JSON encoded when not null.
	 * @param bool       $auth   Whether to send the site token.
	 * @param array      $args   Request arguments to change (timeout, headers).
	 *
	 * @return array|\WP_Error A 304 response returns [ 'not_modified' => true ].
	 */
	public function request( $method, $path, $body = null, $auth = true, $args = [] ) {
		$method = strtoupper( (string) $method );
		$path   = '/' . ltrim( (string) $path, '/' );

		$args            = array_merge( [ 'timeout' => 15 ], $args );
		$args['method']  = $method;
		$args['headers'] = array_merge( [ 'Accept' => 'application/json' ], isset( $args['headers'] ) ? $args['headers'] : [] );

		if ( $auth ) {
			$token = $this->get_token();

			if ( '' === $token ) {
				return new \WP_Error(
					'account_not_connected',
					__( 'This site is not connected to a Zion Builder account.', 'zionbuilder' ),
					[ 'status' => 401 ]
				);
			}

			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}

		if ( null !== $body ) {
			$args['body']                    = wp_json_encode( $body );
			$args['headers']['Content-Type'] = 'application/json';
		}

		$response = wp_remote_request( $this->get_api_url() . $path, $args );

		$this->track_api_health( $response );

		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'http_request_failed',
				$response->get_error_message(),
				[ 'status' => 0 ]
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$raw    = wp_remote_retrieve_body( $response );
		$data   = json_decode( $raw, true );

		if ( 304 === $status ) {
			return [ 'not_modified' => true ];
		}

		if ( $status < 200 || $status >= 300 ) {
			$error_code = '';

			if ( is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) ) {
				$error_code = $data['error'];
			}

			if ( 401 === $status && 'invalid_token' === $error_code ) {
				$this->disconnect_locally();
			}

			$message = '';

			if ( is_array( $data ) && isset( $data['message'] ) && is_string( $data['message'] ) && '' !== $data['message'] ) {
				$message = $data['message'];
			} elseif ( 'invalid_token' === $error_code ) {
				$message = __( 'Your site connection has expired. Please sign in again.', 'zionbuilder' );
			} elseif ( 'invalid_grant' === $error_code ) {
				$message = __( 'The authorization code is invalid or has expired.', 'zionbuilder' );
			} elseif ( '' !== $error_code ) {
				$message = $error_code;
			} else {
				$message = wp_remote_retrieve_response_message( $response );
				if ( '' === $message ) {
					$message = __( 'Invalid response from server.', 'zionbuilder' );
				}
			}

			return new \WP_Error(
				'' !== $error_code ? $error_code : 'api_error',
				$message,
				[
					'status' => $status,
					'error'  => $error_code,
					'body'   => is_array( $data ) ? $data : [],
				]
			);
		}

		if ( '' === trim( $raw ) ) {
			return [];
		}

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return new \WP_Error(
				'invalid_response',
				__( 'Invalid response from server.', 'zionbuilder' ),
				[ 'status' => $status ]
			);
		}

		return is_array( $data ) ? $data : [];
	}

	/**
	 * Remembers failures of the API (unreachable, overloaded or rate limited), so background requests stop for a
	 * while instead of every site retrying against a server that is already in trouble.
	 *
	 * @param array|\WP_Error $response
	 *
	 * @return void
	 */
	private function track_api_health( $response ) {
		$status    = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$is_failed = 0 === $status || 429 === $status || $status >= 500;
		$pause     = get_option( self::OPTION_API_PAUSE, false );

		if ( ! $is_failed ) {
			if ( false !== $pause ) {
				delete_option( self::OPTION_API_PAUSE );
			}

			return;
		}

		$failures    = is_array( $pause ) && isset( $pause['failures'] ) ? (int) $pause['failures'] + 1 : 1;
		$delay       = self::PAUSES[ min( $failures, count( self::PAUSES ) ) - 1 ];
		$retry_after = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_header( $response, 'retry-after' );

		update_option(
			self::OPTION_API_PAUSE,
			[
				'failures' => $failures,
				'until'    => time() + max( $delay, min( $retry_after, DAY_IN_SECONDS ) ),
			],
			false
		);
	}

	/**
	 * Seconds left until background requests may call the API again.
	 *
	 * @return int
	 */
	public function get_api_pause() {
		$pause = get_option( self::OPTION_API_PAUSE, false );

		return is_array( $pause ) && isset( $pause['until'] ) ? max( 0, (int) $pause['until'] - time() ) : 0;
	}

	/**
	 * Whether background requests should wait. Requests the user asked for are always made.
	 *
	 * @return bool
	 */
	public function is_api_paused() {
		return $this->get_api_pause() > 0;
	}

	/**
	 * @param array $data
	 *
	 * @return array
	 */
	public function add_admin_data( $data ) {
		$data['account'] = $this->get_data();

		return $data;
	}

	/**
	 * @param array $data
	 *
	 * @return array
	 */
	public function add_editor_data( $data ) {
		$data['account'] = $this->get_data();

		return $data;
	}
}
