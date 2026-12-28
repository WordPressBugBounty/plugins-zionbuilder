<?php

namespace ZionBuilder\Options\Schemas;

use ZionBuilder\Options\Options;
use ZionBuilder\Options\Option;
use ZionBuilder\Options\BaseSchema;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class StyleOptions
 *
 * The style options schema now lives in JS (src/common/composables/schemas/styleOptions.ts) and can be changed
 * with the `zionbuilder/schema/style_options` JS filter. This class is kept so older code that calls it keeps working.
 *
 * @deprecated 3.6.18
 *
 * @package ZionBuilder\Editor
 */
class StyleOptions extends BaseSchema {
	/**
	 * @deprecated 3.6.18
	 *
	 * @param Option $options
	 *
	 * @return void
	 */
	public static function attach_typography_options( $options ) {
		_deprecated_function( __METHOD__, '3.6.18' );
	}

	/**
	 * @deprecated 3.6.18
	 *
	 * @param Option $options
	 *
	 * @return void
	 */
	public static function attach_border_options( $options ) {
		_deprecated_function( __METHOD__, '3.6.18' );
	}

	/**
	 * @deprecated 3.6.18
	 *
	 * @param Option $options
	 *
	 * @return void
	 */
	public static function attach_size_and_spacings_options( $options ) {
		_deprecated_function( __METHOD__, '3.6.18' );
	}

	/**
	 * @deprecated 3.6.18
	 *
	 * @param Option $options
	 *
	 * @return void
	 */
	public static function attach_box_shadow_options( $options ) {
		_deprecated_function( __METHOD__, '3.6.18' );
	}

	/**
	 * @deprecated 3.6.18
	 *
	 * @param Option $options
	 *
	 * @return void
	 */
	public static function attach_transform_options( $options ) {
		_deprecated_function( __METHOD__, '3.6.18' );
	}

	/**
	 * @deprecated 3.6.18
	 *
	 * @param Option $options
	 *
	 * @return void
	 */
	public static function attach_display_options( $options ) {
		_deprecated_function( __METHOD__, '3.6.18' );
	}

	/**
	 * @deprecated 3.6.18
	 *
	 * @param Option $options
	 *
	 * @return void
	 */
	public static function attach_filters_options( $options ) {
		_deprecated_function( __METHOD__, '3.6.18' );
	}

	/**
	 * @deprecated 3.6.18
	 *
	 * @param Option $options
	 *
	 * @return void
	 */
	public static function attach_transitions_options( $options ) {
		_deprecated_function( __METHOD__, '3.6.18' );
	}

	/**
	 * Returns an empty options instance. Style values compile from their raw data (see Style::get_css_from_selector()).
	 *
	 * @deprecated 3.6.18
	 *
	 * @return Options
	 */
	public static function get_options_instance() {
		_deprecated_function( __METHOD__, '3.6.18' );

		return new Options( 'zionbuilder/schema/style_options_deprecated' );
	}

	/**
	 * @deprecated 3.6.18
	 *
	 * @return array
	 */
	public static function get_schema() {
		_deprecated_function( __METHOD__, '3.6.18' );

		return [];
	}

	/**
	 * Warns code that still hooks the removed PHP filter
	 *
	 * @return void
	 */
	public static function maybe_warn_deprecated_hook() {
		if ( has_filter( 'zionbuilder/schema/style_options' ) ) {
			_deprecated_hook( 'zionbuilder/schema/style_options', '3.6.18', 'the zionbuilder/schema/style_options JS filter (window.zb.hooks.addFilter)' );
		}
	}
}
