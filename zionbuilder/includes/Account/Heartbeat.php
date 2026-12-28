<?php

namespace ZionBuilder\Account;

use ZionBuilder\Plugin;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * The one routine call a site makes to the account API.
 *
 * It runs in WP cron, about once a day, and stores everything the plugins need to know: the plan, the beta setting,
 * the license status, the latest Pro release and the template library version. Screens only read the stored data, so
 * loading wp-admin never waits for the server.
 *
 * Sites without an account connection and without a license key don't call the server at all.
 */
class Heartbeat {
	const OPTION    = 'zionbuilder_heartbeat';
	const CRON_HOOK = 'zionbuilder_heartbeat';

	/**
	 * The server chooses the time to the next call, within these limits (in seconds).
	 */
	const MIN_INTERVAL = 12 * HOUR_IN_SECONDS;
	const MAX_INTERVAL = 14 * DAY_IN_SECONDS;

	/**
	 * How long past its time the call may be before a wp-admin request makes it (sites without working cron).
	 */
	const OVERDUE_AFTER = 2 * DAY_IN_SECONDS;

	/**
	 * Account client.
	 *
	 * @var Account
	 */
	private $account = null;

	public function __construct( Account $account ) {
		$this->account = $account;

		add_action( self::CRON_HOOK, [ $this, 'run_scheduled' ] );
		add_action( 'admin_init', [ $this, 'maybe_schedule' ], 20 );

		// Cron requests also schedule the call, for sites where nobody opens wp-admin. Other frontend requests don't.
		if ( wp_doing_cron() ) {
			add_action( 'wp_loaded', [ $this, 'maybe_schedule' ], 20 );
		}
	}

	/**
	 * Stored result of the last successful call.
	 *
	 * @return array{time: int, plan: array|null, release: array|null, catalog_version: string}
	 */
	public function get_data() {
		$data = get_option( self::OPTION, [] );
		$data = is_array( $data ) ? $data : [];

		return [
			'time'            => isset( $data['time'] ) ? (int) $data['time'] : 0,
			'plan'            => isset( $data['plan'] ) && is_array( $data['plan'] ) ? $data['plan'] : null,
			'release'         => isset( $data['release'] ) && is_array( $data['release'] ) ? $data['release'] : null,
			'catalog_version' => isset( $data['catalog_version'] ) ? (string) $data['catalog_version'] : '',
		];
	}

	/**
	 * Stores the plan received outside the heartbeat (connecting or logging out).
	 *
	 * @param array|null $plan
	 *
	 * @return void
	 */
	public function store_plan( $plan ) {
		$data         = $this->get_data();
		$data['plan'] = $plan;

		update_option( self::OPTION, $data, false );
	}

	/**
	 * Schedules the next call, or makes an overdue one after the response was sent.
	 *
	 * @return void
	 */
	public function maybe_schedule() {
		$next = wp_next_scheduled( self::CRON_HOOK );

		if ( ! $next ) {
			if ( null !== $this->get_request_body() ) {
				// Sites that update on the same day must not all call in the same hour
				$this->schedule( wp_rand( HOUR_IN_SECONDS, self::MIN_INTERVAL ) );
			}

			return;
		}

		$is_overdue = $next < time() - self::OVERDUE_AFTER;

		if ( $is_overdue && ! wp_doing_cron() && ! wp_doing_ajax() && ! $this->account->is_api_paused() ) {
			add_action( 'shutdown', [ $this, 'run_after_response' ] );
		}
	}

	/**
	 * @return void
	 */
	public function run_scheduled() {
		$this->run();
	}

	/**
	 * @return void
	 */
	public function run_after_response() {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}

		$this->run();
	}

	/**
	 * Refreshes the stored data when it is older than the given age.
	 *
	 * @param int $max_age Age in seconds.
	 *
	 * @return true|\WP_Error
	 */
	public function refresh( $max_age ) {
		$data = $this->get_data();

		if ( $data['time'] > time() - $max_age ) {
			return true;
		}

		return $this->run();
	}

	/**
	 * Calls the server and stores the answer. The stored data is kept when the call fails.
	 *
	 * @return true|\WP_Error
	 */
	public function run() {
		$body = $this->get_request_body();

		if ( null === $body ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );

			return true;
		}

		// Set before the request, so requests that arrive meanwhile don't start another one.
		$this->schedule( self::MIN_INTERVAL );

		$response = $this->account->request(
			'POST',
			$this->account->product_path( '/site/heartbeat' ),
			$body,
			$this->account->is_connected(),
			[ 'timeout' => 5 ]
		);

		if ( is_wp_error( $response ) ) {
			// When the server is down, try again after the pause, at a random moment so sites don't return all at once.
			// Any other error keeps the schedule set above: asking sooner would give the same answer.
			if ( $this->account->is_api_paused() ) {
				$this->schedule( $this->account->get_api_pause() + wp_rand( MINUTE_IN_SECONDS, HOUR_IN_SECONDS ) );
			}

			return $response;
		}

		if ( isset( $response['connected'] ) && false === $response['connected'] ) {
			$this->account->disconnect_locally();
		}

		$release = isset( $response['release'] ) && is_array( $response['release'] ) ? $response['release'] : null;

		update_option(
			self::OPTION,
			[
				'time'            => time(),
				'plan'            => $this->account->sanitize_plan( isset( $response['plan'] ) ? $response['plan'] : null ),
				'release'         => $release ? array_map( 'strval', array_filter( $release, 'is_scalar' ) ) : null,
				'catalog_version' => isset( $response['catalog_version'] ) ? sanitize_key( (string) $response['catalog_version'] ) : '',
			],
			false
		);

		if ( isset( $response['beta_updates'] ) ) {
			$this->account->store_beta_updates( (bool) $response['beta_updates'] );
		}

		License::update_from_heartbeat( $response );

		$next_check = isset( $response['next_check'] ) ? (int) $response['next_check'] : DAY_IN_SECONDS;
		$next_check = max( self::MIN_INTERVAL, min( self::MAX_INTERVAL, $next_check ) );
		$this->schedule( $next_check + wp_rand( 0, (int) ( $next_check / 10 ) ) );

		return true;
	}

	/**
	 * Replaces the scheduled call.
	 *
	 * @param int $delay Seconds from now.
	 *
	 * @return void
	 */
	private function schedule( $delay ) {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_schedule_single_event( time() + $delay, self::CRON_HOOK );
	}

	/**
	 * @return array|null Null when the site has nothing to ask: no account and no license key.
	 */
	private function get_request_body() {
		$license_key = (string) License::get_license_key();

		if ( ! $this->account->is_connected() && '' === $license_key ) {
			return null;
		}

		$license_fields = [];

		if ( '' !== $license_key ) {
			$license_fields['license'] = $license_key;

			if ( defined( 'ZIONBUILDER_PRO_VERSION' ) ) {
				$license_fields['pro_version'] = (string) ZIONBUILDER_PRO_VERSION;
			}
		}

		return array_merge(
			[
				'url'            => home_url(),
				'site_name'      => mb_substr( (string) get_bloginfo( 'name' ), 0, 200 ),
				'plugin_version' => (string) Plugin::instance()->get_version(),
			],
			$license_fields
		);
	}
}
