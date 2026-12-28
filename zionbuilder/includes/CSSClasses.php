<?php

namespace ZionBuilder;

use ZionBuilder\Elements\Style;
use ZionBuilder\Assets;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * CSS classes
 *
 * @package ZionBuilder
 */
class CSSClasses {
	const CLASSES_OPTION_KEY = '_zionbuilder_css_classes';

	/**
	 * Holds the static classes
	 *
	 * These classes are injected by 3rd party plugins and cannot be modified by zionbuilder
	 */
	private static $static_classes = null;

	/**
	 * Holds a cached version of the css classes
	 *
	 * @var array<int, array{id: string, name: string, styles: array<string, mixed>}>
	 */
	private static $cached_css_classes = null;

	/**
	 * Save the css classes to DB
	 *
	 * @param array<int, array{id: string, name: string, styles: array<string, mixed>}> $classes
	 *
	 * @return bool
	 */
	public static function save_classes( $classes = [] ) {
		/*
		 * Lets add-ons remove values the current user may not save. Receives the new styles and the saved ones.
		 */
		$classes = apply_filters( 'zionbuilder/styles/before_save', $classes, self::get_classes() );
		$json    = wp_json_encode( $classes );

		// Autosaves send the whole list every time. Skip the rebuild when nothing changed.
		if ( $json === get_option( self::CLASSES_OPTION_KEY ) ) {
			return true;
		}

		// Update the cache before the rebuild, so the css is generated from the new classes.
		self::$cached_css_classes = json_decode( $json, true );
		$saved                    = update_option( self::CLASSES_OPTION_KEY, $json );

		Assets::compile_global_css();

		return $saved;
	}


	/**
	 * Get saved css classes from DB
	 *
	 * @return array<int, array{id?: string, uid: string, name: string, style?: array<string, mixed>, styles: array<string, mixed>}> The css classes saved in DB
	 */
	public static function get_classes() {
		if ( null === self::$cached_css_classes ) {
			$saved_css_classes        = get_option( self::CLASSES_OPTION_KEY );
			$decoded_classes          = json_decode( (string) $saved_css_classes, true );
			self::$cached_css_classes = is_array( $decoded_classes ) ? $decoded_classes : [];
		}

		return self::$cached_css_classes;
	}


	/**
	 * Returns the css for the saved css classes
	 *
	 * @return string The CSS for the saved CSS classes
	 */
	public static function get_css() {
		$css         = '';
		$css_classes = self::get_classes();

		if ( is_array( $css_classes ) ) {
			foreach ( $css_classes as $class_config ) {
				if ( isset( $class_config['id'] ) ) {
					$class_selector = '.' . $class_config['id'];

					// Resolves dynamic data (e.g. global colors)
					$class_model = apply_filters( 'zionbuilder/options/model_parse', $class_config );

					$css .= Style::get_css_from_selector( [ $class_selector ], $class_model );
				}
			}
		}

		return $css;
	}


	/**
	 * Returns the static classes
	 *
	 * @return array
	 */
	public static function get_static_classes() {
		if ( null === self::$static_classes ) {
			self::$static_classes = apply_filters( 'zionbuilder/css_classes/static_classes', [] );
		}

		return self::$static_classes;
	}

	/**
	 * Returns the css class string based on the provided id|class config
	 *
	 * @param string $uid_or_selector
	 *
	 * @return string
	 */
	public static function get_css_class_by_uid( $uid_or_selector ) {
		$css_classes = self::get_classes();
		if ( is_array( $css_classes ) ) {
			foreach ( $css_classes as $class_config ) {
				if ( $class_config['uid'] === $uid_or_selector ) {
					return $class_config['id'];
				}
			}
		}

		return $uid_or_selector;
	}
}
