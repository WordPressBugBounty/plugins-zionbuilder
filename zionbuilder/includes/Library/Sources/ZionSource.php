<?php

namespace ZionBuilder\Library\Sources;

use ZionBuilder\Account\License;
use ZionBuilder\Plugin;
use ZionBuilder\Library\LibraryDependencies;

class ZionSource extends BaseSource {
	const CACHE_KEY = 'zionbuilder_library_catalog';

	/**
	 * The list is used for this long, unless the heartbeat reports a new version.
	 */
	const MAX_AGE = WEEK_IN_SECONDS;

	/**
	 * It is stored longer than it is used, as a fallback for when the server can't be reached.
	 */
	const CACHE_TTL = 3 * MONTH_IN_SECONDS;

	/**
	 * True if you want to use the browser cache to cache the template list
	 *
	 * @var boolean
	 */
	public $use_cache = true;

	/**
	 * The browser source must only load the list when the site is connected to an account
	 *
	 * @var boolean
	 */
	public $requires_account = true;

	public function get_type() {
		return self::TYPE_ZION;
	}

	/**
	 * @param array $source_config
	 *
	 * @return void
	 */
	protected function on_init( $source_config ) {
		$this->last_changed = $this->get_latest_version();
	}

	/**
	 * Returns the library items and categories.
	 *
	 * The list is the same for every site. It is stored here and downloaded again only when the heartbeat reports a
	 * new version, when it gets old, or on request. An old list is used while the server can't be reached.
	 *
	 * @param array $args Request arguments (refresh).
	 *
	 * @return array|\WP_Error
	 */
	public function get_items_and_categories( $args = [] ) {
		$account = Plugin::instance()->account;

		if ( ! $account || ! $account->is_connected() ) {
			return new \WP_Error(
				'account_not_connected',
				__( 'Sign in to your Zion Builder account to use the library.', 'zionbuilder' ),
				[ 'status' => 401 ]
			);
		}

		$refresh = ! empty( $args['refresh'] );
		$cached  = $this->get_cached_list();

		if ( $cached && ( $refresh ? $cached['time'] > time() - MINUTE_IN_SECONDS : $this->is_current( $cached ) ) ) {
			return $this->get_response( $cached );
		}

		if ( $cached && ! $refresh && $account->is_api_paused() ) {
			return $this->get_response( $cached );
		}

		// The version in the URL lets the server's CDN answer, and a new version is a new URL
		$version  = $refresh ? '' : $this->get_latest_version();
		$path     = $account->product_path( '/library/catalog' );
		$response = $account->request(
			'GET',
			'' !== $version ? add_query_arg( 'v', $version, $path ) : $path,
			null,
			false,
			[ 'headers' => $cached ? [ 'If-None-Match' => '"' . $cached['version'] . '"' ] : [] ]
		);

		if ( is_wp_error( $response ) ) {
			return $cached && ! $refresh ? $this->get_response( $cached ) : $this->map_api_error( $response );
		}

		if ( $cached && ! empty( $response['not_modified'] ) ) {
			$list = $cached;
		} else {
			$list = [
				'version'    => isset( $response['version'] ) ? sanitize_key( (string) $response['version'] ) : '',
				'items'      => $this->map_items( isset( $response['items'] ) && is_array( $response['items'] ) ? $response['items'] : [] ),
				'categories' => $this->map_categories( isset( $response['categories'] ) && is_array( $response['categories'] ) ? $response['categories'] : [] ),
			];
		}

		$list['time'] = time();
		set_transient( self::CACHE_KEY, $list, self::CACHE_TTL );

		return $this->get_response( $list );
	}

	/**
	 * Version of the list reported by the last heartbeat.
	 *
	 * @return string
	 */
	private function get_latest_version() {
		$account = Plugin::instance()->account;

		return $account ? $account->heartbeat->get_data()['catalog_version'] : '';
	}

	/**
	 * @return array|null
	 */
	private function get_cached_list() {
		$cached = get_transient( self::CACHE_KEY );

		return is_array( $cached ) && isset( $cached['version'], $cached['time'], $cached['items'], $cached['categories'] ) ? $cached : null;
	}

	/**
	 * @param array $cached
	 *
	 * @return bool
	 */
	private function is_current( $cached ) {
		if ( $cached['time'] < time() - self::MAX_AGE ) {
			return false;
		}

		$heartbeat = Plugin::instance()->account->heartbeat->get_data();

		// A list downloaded after the heartbeat can be newer than the version it reported
		return '' === $heartbeat['catalog_version'] || $cached['version'] === $heartbeat['catalog_version'] || $cached['time'] > $heartbeat['time'];
	}

	/**
	 * @param array $cached
	 *
	 * @return array
	 */
	private function get_response( $cached ) {
		return [
			'items'      => $cached['items'],
			'categories' => $cached['categories'],
			'account'    => Plugin::instance()->account->get_data(),
		];
	}

	/**
	 * Inserts a template into the DB
	 *
	 * @param integer $item_id
	 *
	 * @return \WP_Error|array
	 */
	public function insert_item( $item_id ) {
		$account = Plugin::instance()->account;

		if ( ! $account || ! $account->is_connected() ) {
			return new \WP_Error(
				'account_not_connected',
				__( 'Sign in to your Zion Builder account to use the library.', 'zionbuilder' ),
				[ 'status' => 401 ]
			);
		}

		$item   = $this->find_item( $item_id );
		$is_pro = is_array( $item ) && ! empty( $item['pro'] );
		$body   = [];

		if ( $is_pro && License::get_license_key() ) {
			$body['license'] = License::get_license_key();
			$body['url']     = home_url();
		}

		$body = apply_filters( 'zionbuilder/library/zion_library/remote_arguments', $body, $item, $is_pro );

		if ( ! is_array( $body ) ) {
			$body = [];
		}

		$request_body = empty( $body ) ? (object) [] : $body;
		$response     = $account->request(
			'POST',
			$account->product_path( '/library/' . rawurlencode( (string) $item_id ) . '/download' ),
			$request_body
		);

		if ( is_wp_error( $response ) ) {
			return $this->map_api_error( $response );
		}

		if ( empty( $response['download_url'] ) ) {
			return new \WP_Error( 'template_data_not_valid', __( 'The template archive could not be found!', 'zionbuilder' ) );
		}

		$template_file_download = download_url( $response['download_url'] );

		if ( is_wp_error( $template_file_download ) ) {
			$template_file_download->add_data( [ 'status' => 500 ] );
			return $template_file_download;
		}

		$import_response = Plugin::instance()->import_export->insert_template_package( $template_file_download );

		// prepare the template data
		if ( is_wp_error( $import_response ) ) {
			$import_response->add_data( [ 'status' => 500 ] );
			return $import_response;
		}

		if ( empty( $import_response['template_data'] ) ) {
			return new \WP_Error( 'template_data_not_valid', __( 'The uploaded template is not valid!', 'zionbuilder' ) );
		}

		$this->insert_dependencies = array_intersect_key(
			$import_response,
			array_flip( [ LibraryDependencies::REPORT_KEY, LibraryDependencies::SITE_KEY ] )
		);

		// Send back the response
		return $import_response['template_data'];
	}

	/**
	 * Finds a mapped item in the cached list (or fetches the list when it is not cached yet).
	 *
	 * @param string|int $item_id
	 *
	 * @return array|null
	 */
	private function find_item( $item_id ) {
		$cached = $this->get_cached_list();
		$items  = $cached ? $cached['items'] : [];

		if ( empty( $items ) ) {
			$list = $this->get_items_and_categories();

			if ( is_wp_error( $list ) ) {
				return null;
			}

			$items = isset( $list['items'] ) && is_array( $list['items'] ) ? $list['items'] : [];
		}

		foreach ( $items as $item ) {
			if ( isset( $item['id'] ) && (string) $item['id'] === (string) $item_id ) {
				return $item;
			}
		}

		return null;
	}

	/**
	 * @param array $items
	 *
	 * @return array
	 */
	private function map_items( $items ) {
		$mapped = [];

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$urls = isset( $item['urls'] ) && is_array( $item['urls'] ) ? $item['urls'] : [];

			if ( ! isset( $urls['preview_url'] ) && isset( $urls['preview'] ) ) {
				$urls['preview_url'] = $urls['preview'];
			}

			$mapped[] = [
				'id'        => isset( $item['id'] ) ? (string) $item['id'] : '',
				'name'      => isset( $item['name'] ) ? (string) $item['name'] : '',
				'category'  => isset( $item['category'] ) && is_array( $item['category'] ) ? array_map( 'intval', $item['category'] ) : [],
				'thumbnail' => isset( $item['thumbnail'] ) ? (string) $item['thumbnail'] : '',
				'tags'      => isset( $item['tags'] ) && is_array( $item['tags'] ) ? array_values( array_map( 'strval', $item['tags'] ) ) : [],
				'urls'      => $urls,
				'type'      => isset( $item['type'] ) ? (string) $item['type'] : 'template',
				'pro'       => ! empty( $item['pro'] ),
			];
		}

		return $mapped;
	}

	/**
	 * @param array $categories
	 *
	 * @return array
	 */
	private function map_categories( $categories ) {
		$mapped = [];

		foreach ( $categories as $category ) {
			if ( ! is_array( $category ) ) {
				continue;
			}

			$mapped_category = [
				'term_id' => isset( $category['term_id'] ) ? (int) $category['term_id'] : 0,
				'name'    => isset( $category['name'] ) ? (string) $category['name'] : '',
				'slug'    => isset( $category['slug'] ) ? (string) $category['slug'] : '',
				'parent'  => isset( $category['parent'] ) ? (int) $category['parent'] : 0,
			];

			if ( isset( $category['order'] ) ) {
				$mapped_category['order'] = (int) $category['order'];
			}

			$mapped[] = $mapped_category;
		}

		return $mapped;
	}

	/**
	 * Maps account client errors to WP_Error with the server's status and handles an expired token.
	 *
	 * @param \WP_Error $error
	 *
	 * @return \WP_Error
	 */
	private function map_api_error( $error ) {
		$code   = $error->get_error_code();
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500;

		if ( 'invalid_token' === $code ) {
			return new \WP_Error(
				'account_not_connected',
				$error->get_error_message() ? $error->get_error_message() : __( 'Your site connection has expired. Please sign in again.', 'zionbuilder' ),
				[ 'status' => 401 ]
			);
		}

		if ( $status <= 0 ) {
			$status = 500;
		}

		return new \WP_Error(
			$code ? $code : 'api_error',
			$error->get_error_message(),
			[ 'status' => $status ]
		);
	}
}
