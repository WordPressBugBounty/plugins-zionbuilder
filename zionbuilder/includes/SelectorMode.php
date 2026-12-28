<?php

namespace ZionBuilder;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class SelectorMode
 *
 * Centralizes CSS selector generation for elements.
 * Supports two modes:
 * - 'id' (legacy/deprecated): Uses #elementId selectors
 * - 'class': Uses .elementId selectors
 *
 * @package ZionBuilder
 * @since 3.7.0
 */
class SelectorMode {
	/**
	 * Selector mode using ID selectors (legacy)
	 */
	const MODE_ID = 'id';

	/**
	 * Selector mode using class selectors
	 */
	const MODE_CLASS = 'class';

	/**
	 * Settings key for selector mode
	 */
	const SETTINGS_KEY = 'selector_mode';

	/**
	 * Full settings path (under performance section)
	 */
	const SETTINGS_PATH = 'performance.selector_mode';

	/**
	 * Cached selector mode value
	 *
	 * @var string|null
	 */
	private static $cached_mode = null;

	/**
	 * Previous selector mode value (before save)
	 *
	 * @var string|null
	 */
	private static $previous_mode = null;

	/**
	 * Initialize hooks for cache invalidation
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'zionbuilder/settings/save', [ __CLASS__, 'on_settings_save' ] );
		add_action( 'zionbuilder/settings/after_save', [ __CLASS__, 'on_settings_after_save' ] );
	}

	/**
	 * Called before settings are saved - capture the current mode
	 *
	 * @param array $new_values The new settings values
	 * @return void
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Hook callback signature
	public static function on_settings_save( $new_values ) {
		self::$previous_mode = self::get_mode();
	}

	/**
	 * Called after settings are saved - invalidate cache if mode changed
	 *
	 * @param array $new_values The new settings values
	 * @return void
	 */
	public static function on_settings_after_save( $new_values ) {
		// Clear cached mode so we get the new value
		self::clear_cache();

		// Extract new mode from performance.selector_mode path
		$new_mode = self::MODE_CLASS;
		if ( isset( $new_values['performance'][ self::SETTINGS_KEY ] ) ) {
			$new_mode = $new_values['performance'][ self::SETTINGS_KEY ];
		}

		// If selector mode changed, invalidate all cached CSS
		if ( self::$previous_mode !== null && self::$previous_mode !== $new_mode ) {
			Assets::delete_all_cache();
		}

		self::$previous_mode = null;
	}

	/**
	 * Get the current selector mode
	 *
	 * @return string The selector mode ('id' or 'class')
	 */
	public static function get_mode() {
		if ( null === self::$cached_mode ) {
			self::$cached_mode = Settings::get_value( self::SETTINGS_PATH, self::MODE_CLASS );
		}

		return self::$cached_mode;
	}

	/**
	 * Check if the current mode is ID (legacy)
	 *
	 * @return bool
	 */
	public static function is_id_mode() {
		return self::get_mode() === self::MODE_ID;
	}

	/**
	 * Check if the current mode is class
	 *
	 * @return bool
	 */
	public static function is_class_mode() {
		return self::get_mode() === self::MODE_CLASS;
	}

	/**
	 * Build a CSS selector for an element ID.
	 *
	 * This is the central function that should be used for all element CSS selectors.
	 *
	 * In class mode the selector is a bare class (e.g. `.eluid123`). It ties the
	 * page/global element type styles (`.zb-el-x`, specificity (0,1,0)) instead of
	 * losing to them. The per-element rules are emitted after the type baseline,
	 * so on that tie the single-element value wins. ID mode is unchanged: `#id`
	 * already outranks the type selectors.
	 *
	 * @param string $element_css_id The element's CSS identifier (uid or custom ID)
	 *
	 * @return string The CSS selector (e.g., '#eluid123' or '.eluid123')
	 */
	public static function build_selector( $element_css_id ) {
		if ( self::is_id_mode() ) {
			return sprintf( '#%s', $element_css_id );
		}

		return sprintf( '.%s', $element_css_id );
	}

	/**
	 * Get the CSS class name for an element
	 *
	 * This returns the class name that should be added to element wrappers
	 * to enable class-based selector targeting.
	 *
	 * @param string $element_css_id The element's CSS identifier (uid or custom ID)
	 *
	 * @return string The CSS class name (without the dot prefix)
	 */
	public static function get_element_class( $element_css_id ) {
		return $element_css_id;
	}

	/**
	 * Normalize a user-supplied custom element ID
	 *
	 * Empty values and the %%ELEMENT_UID%% placeholder are treated as "not set".
	 *
	 * @param mixed  $custom_id Raw custom ID from advanced options
	 * @param string $uid       Element uid, used to resolve the placeholder
	 *
	 * @return string|null
	 */
	public static function normalize_custom_id( $custom_id, $uid = '' ) {
		if ( ! is_string( $custom_id ) ) {
			return null;
		}

		$custom_id = trim( $custom_id );

		if ( '' === $custom_id ) {
			return null;
		}

		if ( '%%ELEMENT_UID%%' === $custom_id ) {
			return is_string( $uid ) && '' !== $uid ? $uid : null;
		}

		return $custom_id;
	}

	/**
	 * Resolve the HTML id attribute for an element wrapper
	 *
	 * Class mode: omit the id unless the user set a custom ID.
	 * ID mode (legacy): always return the custom ID or the element uid.
	 *
	 * @param string      $uid       The element's unique id
	 * @param mixed       $custom_id Custom ID from advanced options, if any
	 * @param string|null $mode      Selector mode. Defaults to the saved setting
	 *
	 * @return string|null The id to output, or null to omit the attribute
	 */
	public static function resolve_wrapper_html_id( $uid, $custom_id = null, $mode = null ) {
		if ( null === $mode ) {
			$mode = self::get_mode();
		}

		$normalized_custom_id = self::normalize_custom_id( $custom_id, $uid );

		if ( null !== $normalized_custom_id ) {
			return $normalized_custom_id;
		}

		if ( self::MODE_ID === $mode ) {
			return (string) $uid;
		}

		return null;
	}

	/**
	 * Clear the cached mode value
	 *
	 * Should be called when settings are updated.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		self::$cached_mode = null;
	}
}
