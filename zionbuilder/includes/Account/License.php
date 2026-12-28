<?php

namespace ZionBuilder\Account;

use WP_Error;
use ZionBuilder\Plugin;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * The Zion Builder Pro license of this site: stored key, status and details, and the requests that change them.
 *
 * It lives in Free so connecting an account also stores the license when Pro isn't installed yet. Pro only asks
 * has_license() (Pro features are on) and has_valid_license() (updates, beta versions and Pro library items).
 */
class License {
	const EDD_ITEM_ID                 = '93';
	const API_KEY_OPTION_FIELD        = 'zionbuilder_license_key';
	const API_DETAILS_OPTION_FIELD    = 'zionbuilder_license_details';
	const API_KEY_OPTION_STATUS_FIELD = 'zionbuilder_license_status';

	/**
	 * Plan code of the license every account gets. It doesn't turn on Pro.
	 */
	const FREE_PLAN = 'free';

	/**
	 * Sends a license request, without the site token.
	 *
	 * @param string     $method
	 * @param string     $path
	 * @param mixed|null $body
	 *
	 * @return array|WP_Error
	 */
	public static function request( $method, $path, $body = null ) {
		$account = Plugin::instance()->account;

		if ( ! $account ) {
			return new WP_Error( 'account_unavailable', __( 'The account client is not available.', 'zionbuilder' ) );
		}

		return $account->request( $method, $account->product_path( $path ), $body, false );
	}

	/**
	 * Whether Pro features are on: a key of a paid plan is stored, and its last status is valid or expired.
	 *
	 * @return bool
	 */
	public static function has_license() {
		if ( ! self::get_license_key() || self::is_free_plan( self::get_license_details() ) ) {
			return false;
		}

		return in_array( self::get_license_status(), [ 'valid', 'expired' ], true );
	}

	/**
	 * Updates, beta versions and Pro library items need a license that has not expired.
	 *
	 * @return bool
	 */
	public static function has_valid_license() {
		$license_details = self::get_license_details();
		$license_key     = self::get_license_key();
		$license_status  = self::get_license_status();

		if ( ! $license_key || $license_status !== 'valid' || self::is_free_plan( $license_details ) ) {
			return false;
		}

		if ( ! isset( $license_details->expires ) ) {
			return false;
		}

		$expire_date  = strtotime( $license_details->expires );
		$current_date = time();

		return $expire_date > $current_date || $license_details->expires === 'lifetime';
	}

	/**
	 * @param array|object|false $details License details, in the activate response shape (price_id is the plan code).
	 *
	 * @return bool
	 */
	private static function is_free_plan( $details ) {
		$details = (array) $details;

		return isset( $details['price_id'] ) && self::FREE_PLAN === $details['price_id'];
	}

	/**
	 * License state for the admin screens, or null when no license is stored. The full key stays on the server.
	 *
	 * @return array|null
	 */
	public static function get_data() {
		$key = (string) self::get_license_key();

		if ( '' === $key ) {
			return null;
		}

		$details = (array) self::get_license_details();

		return [
			'key_ending' => strlen( $key ) > 4 ? substr( $key, -4 ) : '',
			'status'     => (string) self::get_license_status(),
			'expires'    => isset( $details['expires'] ) ? (string) $details['expires'] : '',
			'is_active'  => self::has_license(),
			'is_valid'   => self::has_valid_license(),
		];
	}

	/**
	 * Maps a failed license API response to the user-facing message.
	 *
	 * @param array|object $license_data
	 *
	 * @return string
	 */
	public static function get_error_message( $license_data ) {
		$data    = is_object( $license_data ) ? (array) $license_data : (array) $license_data;
		$error   = isset( $data['error'] ) ? $data['error'] : '';
		$expires = isset( $data['expires'] ) ? $data['expires'] : '';

		switch ( $error ) {
			case 'expired':
				return sprintf(
					// translators: %s is the date when license has expired
					__( 'Your license key expired on %s.', 'zionbuilder' ),
					date_i18n( get_option( 'date_format' ), strtotime( $expires ) )
				);

			case 'disabled':
			case 'revoked':
				return __( 'Your license key has been disabled.', 'zionbuilder' );

			case 'missing':
				return __( 'Invalid license.', 'zionbuilder' );

			case 'missing_url':
				return __( 'The site URL is missing.', 'zionbuilder' );

			case 'invalid_product':
				return __( 'This license key is not valid for this product.', 'zionbuilder' );

			case 'invalid':
			case 'site_inactive':
				return __( 'Your license is not active for this URL.', 'zionbuilder' );

			case 'item_name_mismatch':
				// translators: %s is the plugin name
				return sprintf( __( 'This appears to be an invalid license key for %s.', 'zionbuilder' ), 'Zion Builder Pro' );

			case 'no_activations_left':
				return __( 'Your license key has reached its activation limit.', 'zionbuilder' );

			default:
				return __( 'An error occurred, please try again.', 'zionbuilder' );
		}
	}

	/**
	 * Saves a successful license activation (same options as the manual activation).
	 *
	 * @param string       $license
	 * @param array|object $license_data
	 *
	 * @return object|false
	 */
	public static function store_license_data( $license, $license_data ) {
		$data         = is_object( $license_data ) ? (array) $license_data : (array) $license_data;
		$license_name = isset( $data['license'] ) ? $data['license'] : 'invalid';

		if ( self::is_free_plan( $data ) ) {
			return false;
		}

		update_option( self::API_KEY_OPTION_STATUS_FIELD, $license_name );

		if ( ! in_array( $license_name, [ 'valid', 'expired' ], true ) ) {
			return false;
		}

		$details = json_decode( wp_json_encode( $data ) );

		update_option( self::API_KEY_OPTION_FIELD, sanitize_text_field( $license ) );
		update_option( self::API_DETAILS_OPTION_FIELD, $details );

		return $details;
	}

	/**
	 * Activates a license key entered by hand.
	 *
	 * @param string $license
	 *
	 * @return object|WP_Error License details.
	 */
	public static function activate_license( $license ) {
		$license = sanitize_text_field( $license );

		if ( ! $license ) {
			return new WP_Error( 'invalid_response', __( 'Invalid license.', 'zionbuilder' ) );
		}

		$response = self::request(
			'POST',
			'/license/activate',
			[
				'license' => $license,
				'url'     => home_url(),
				'item_id' => self::EDD_ITEM_ID,
			]
		);

		if ( is_wp_error( $response ) ) {
			$data    = $response->get_error_data();
			$body    = is_array( $data ) && isset( $data['body'] ) && is_array( $data['body'] ) ? $data['body'] : [];
			$message = isset( $body['error'] ) ? self::get_error_message( $body ) : $response->get_error_message();

			return new WP_Error( 'invalid_response', $message );
		}

		if ( ! is_array( $response ) || ! isset( $response['license'] ) ) {
			return new WP_Error( 'invalid_response', __( 'Invalid response from server.', 'zionbuilder' ) );
		}

		if ( isset( $response['success'] ) && false === $response['success'] ) {
			return new WP_Error( 'invalid_response', self::get_error_message( $response ) );
		}

		$details = self::store_license_data( $license, $response );

		return $details ? $details : new WP_Error( 'invalid_response', self::get_error_message( [ 'error' => 'invalid_product' ] ) );
	}

	public static function get_license_details() {
		return get_option( self::API_DETAILS_OPTION_FIELD );
	}

	public static function get_license_key() {
		return get_option( self::API_KEY_OPTION_FIELD );
	}

	public static function get_license_status() {
		return get_option( self::API_KEY_OPTION_STATUS_FIELD );
	}

	/**
	 * Removes the license from this site without calling the server.
	 *
	 * @return void
	 */
	public static function clear_stored_license() {
		delete_option( self::API_KEY_OPTION_STATUS_FIELD );
		delete_option( self::API_KEY_OPTION_FIELD );
		delete_option( self::API_DETAILS_OPTION_FIELD );
	}

	/**
	 * Releases the license on the server, so another site can use it. The stored copy is not changed.
	 *
	 * @return void
	 */
	public static function release() {
		self::request(
			'POST',
			'/license/deactivate',
			[
				'license' => (string) self::get_license_key(),
				'url'     => home_url(),
				'item_id' => self::EDD_ITEM_ID,
			]
		);
	}

	/**
	 * Updates the stored license from the daily server call. The call never gets here when it fails, so a license
	 * stays as it is while the server can't be reached. Only an explicit expired/disabled/invalid answer clears it.
	 *
	 * @param array $response
	 *
	 * @return void
	 */
	public static function update_from_heartbeat( $response ) {
		if ( ! self::get_license_key() || empty( $response['license'] ) || ! is_array( $response['license'] ) ) {
			return;
		}

		$payload        = $response['license'];
		$existing       = self::get_license_details();
		$existing_array = is_object( $existing ) ? (array) $existing : ( is_array( $existing ) ? $existing : [] );

		// Left over from an earlier expired or disabled answer
		unset( $existing_array['error'] );

		$explicit_status = self::get_explicit_status( $payload );

		if ( '' !== $explicit_status ) {
			update_option( self::API_KEY_OPTION_STATUS_FIELD, $explicit_status );

			$updated = array_merge(
				$existing_array,
				array_intersect_key( $payload, array_flip( [ 'expires', 'license', 'status', 'error' ] ) )
			);
			update_option( self::API_DETAILS_OPTION_FIELD, json_decode( wp_json_encode( $updated ) ) );

			return;
		}

		if ( isset( $payload['success'] ) && false === $payload['success'] ) {
			return;
		}

		$merged = array_merge( $existing_array, $payload );
		update_option( self::API_DETAILS_OPTION_FIELD, json_decode( wp_json_encode( $merged ) ) );

		$new_status = isset( $payload['license'] ) ? $payload['license'] : ( isset( $payload['status'] ) ? $payload['status'] : 'valid' );

		if ( is_string( $new_status ) && '' !== $new_status ) {
			update_option( self::API_KEY_OPTION_STATUS_FIELD, $new_status );
		}
	}

	/**
	 * @param array $payload
	 *
	 * @return string
	 */
	private static function get_explicit_status( $payload ) {
		if ( ! is_array( $payload ) ) {
			return '';
		}

		foreach ( [ 'error', 'license', 'status' ] as $key ) {
			if ( isset( $payload[ $key ] ) && is_string( $payload[ $key ] ) && in_array( $payload[ $key ], [ 'expired', 'disabled', 'invalid' ], true ) ) {
				return $payload[ $key ];
			}
		}

		return '';
	}
}
