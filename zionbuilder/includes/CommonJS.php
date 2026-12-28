<?php

namespace ZionBuilder;

use ZionBuilder\Plugin;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class CommonJS
 *
 * Front-end helpers shared by elements. The builder's shared scripts are registered by Scripts::get_common_packages().
 *
 * @package ZionBuilder
 */
class CommonJS {
	public static $enqueued_responsive_devices = false;

	/**
	 * Registered scripts and styles for files that are no longer built (dist/components.js, rest.js, i18n.js) and
	 * whose handles clashed with the shared packages. Does nothing now.
	 *
	 * @deprecated 3.6.18 The shared scripts are registered by Scripts::get_common_packages(); enqueue them with
	 *             Scripts::enqueue_common() or Scripts::enqueue_common_packages().
	 *
	 * @return void
	 */
	public static function register_scripts() {
		_deprecated_function( __METHOD__, '3.6.18', 'ZionBuilder\\Scripts::enqueue_common_packages()' );
	}

	/**
	 * Prints the REST settings (window.ZnRestConfig) with a script.
	 *
	 * @deprecated 3.6.18 The REST settings are part of window.ZBCommonData (zb-common-api).
	 *
	 * @param string $handle Script handle.
	 *
	 * @return void
	 */
	public static function localize_common_js_data( $handle ) {
		_deprecated_function( __METHOD__, '3.6.18' );

		wp_localize_script(
			$handle,
			'ZnRestConfig',
			[
				'nonce'     => Nonces::generate_nonce( Nonces::REST_API ),
				'rest_root' => esc_url_raw( rest_url() ),
			]
		);
	}

	public static function enqueue_responsive_devices( $handle ) {
		if ( self::$enqueued_responsive_devices ) {
			return;
		}

		wp_localize_script( $handle, 'zbFrontendResponsiveDevicesMobileFirst', Responsive::get_breakpoints_mobile_first() );

		self::$enqueued_responsive_devices = true;
	}
}
