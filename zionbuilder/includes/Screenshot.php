<?php

namespace ZionBuilder;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class Install
 *
 * @package ZionBuilder
 */
class Screenshot {

	const URL_ARGUMENT        = 'zionbuilder-generate-screenshot';
	const PROXY_URL_ARGUMENT  = 'zionbuilder-proxy';
	const PROXY_URL_NONCE_KEY = 'zionbuilder-proxy-nonce';
	const PROXY_ASSET_PARAM   = 'zionbuilder-asset';

	public function __construct() {
		if ( isset( $_GET[self::URL_ARGUMENT] ) && $_GET[self::URL_ARGUMENT] === '1' ) {
			add_action( 'wp_enqueue_scripts', [ $this, 'on_enqueue_scripts' ] );
		}
		if ( Permissions::user_allowed_edit() && isset( $_GET[self::PROXY_URL_NONCE_KEY] ) && wp_verify_nonce( sanitize_key( $_GET[self::PROXY_URL_NONCE_KEY] ), self::PROXY_URL_NONCE_KEY ) && isset( $_GET[self::PROXY_URL_ARGUMENT] ) && isset( $_GET[self::PROXY_ASSET_PARAM] ) ) {
			$this->print_proxy_asset( sanitize_url( wp_unslash( $_GET[self::PROXY_ASSET_PARAM] ) ) );
		}
	}

	public function print_proxy_asset( $asset ) {
		// Same conversion utf8_decode() did (deprecated in PHP 8.2)
		$asset_url = function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $asset, 'ISO-8859-1', 'UTF-8' ) : $asset;

		if ( ! self::is_proxyable_url( $asset_url ) ) {
			status_header( 400 );
			die;
		}

		// The safe variant refuses private and loopback addresses, so the editor cannot reach internal hosts.
		$response = wp_safe_remote_get( $asset_url );

		if ( is_wp_error( $response ) ) {
			return '';
		}

		$content_type = wp_remote_retrieve_header( $response, 'content-type' );

		if ( ! self::is_proxyable_content_type( $content_type ) ) {
			status_header( 415 );
			die;
		}

		header( 'content-type: ' . $content_type );
		header( 'X-Content-Type-Options: nosniff' );

		echo wp_remote_retrieve_body( $response ); // phpcs:ignore -- We output the asset data
		die;
	}

	/**
	 * Only http(s) URLs may be proxied.
	 *
	 * @param string $url The URL requested by the editor.
	 *
	 * @return bool
	 */
	public static function is_proxyable_url( $url ) {
		$scheme = wp_parse_url( (string) $url, PHP_URL_SCHEME );

		return in_array( strtolower( (string) $scheme ), [ 'http', 'https' ], true );
	}

	/**
	 * The screenshot only needs stylesheets and images, so other media types are refused.
	 * shortcut: SVG is refused because a proxied SVG runs its scripts if opened on the site origin; SVG logos will not render in screenshots, upgrade by sanitizing SVG before proxying.
	 *
	 * @param string $content_type The Content-Type header from the remote response.
	 *
	 * @return bool
	 */
	public static function is_proxyable_content_type( $content_type ) {
		$media_type = strtolower( trim( explode( ';', (string) $content_type )[0] ) );

		if ( 'image/svg+xml' === $media_type ) {
			return false;
		}

		return 'text/css' === $media_type || 0 === strpos( $media_type, 'image/' );
	}

	public function on_enqueue_scripts() {
		// Load Scripts (no stylesheet: the screenshot script sets the styles it needs inline)
		Plugin::instance()->scripts->enqueue_script(
			'zb-screenshot',
			'screenshot',
			[],
			Plugin::instance()->get_version(),
			true
		);

		wp_localize_script(
			'zb-screenshot',
			'ZnPbScreenshotData',
			[
				'home_url'  => home_url(),
				'is_debug'  => Environment::is_debug(),
				'constants' => [
					'PROXY_URL_ARGUMENT'  => self::PROXY_URL_ARGUMENT,
					'PROXY_URL_NONCE_KEY' => self::PROXY_URL_NONCE_KEY,
					'PROXY_ASSET_PARAM'   => self::PROXY_ASSET_PARAM,
				],
				'assets'    => [
					'placeholder_iframe' => Utils::get_file_url( 'assets/img/frame.svg' ),
				],
				'nonce_key' => wp_create_nonce( self::PROXY_URL_NONCE_KEY ),
			]
		);
	}
}
