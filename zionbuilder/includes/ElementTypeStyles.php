<?php

namespace ZionBuilder;

use ZionBuilder\Elements\Style;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Element type styles
 *
 * @package ZionBuilder
 */
class ElementTypeStyles {
	const GLOBAL_OPTION_KEY = '_zionbuilder_element_type_styles_global';
	const PAGE_META_KEY     = '_zionbuilder_element_type_styles_page';

	/**
	 * Holds a cached version of the global element type styles
	 *
	 * @var array<string, array<string, array{styles: array<string, mixed>}>>|null
	 */
	private static $cached_global_type_styles = null;

	/**
	 * Save global element type styles to DB
	 *
	 * @param array<string, array<string, array{styles: array<string, mixed>}>> $styles
	 *
	 * @return bool
	 */
	public static function save_global_styles( $styles = [] ) {
		// Documented in CSSClasses::save_classes()
		$styles = apply_filters( 'zionbuilder/styles/before_save', $styles, self::get_global_styles() );
		$json   = wp_json_encode( $styles );

		// Autosaves send the whole set every time. Skip the rebuild when nothing changed.
		if ( $json === get_option( self::GLOBAL_OPTION_KEY ) ) {
			return true;
		}

		self::$cached_global_type_styles = json_decode( $json, true );

		$saved = update_option( self::GLOBAL_OPTION_KEY, $json );

		Assets::compile_global_css();

		return $saved;
	}

	/**
	 * Save page element type styles to DB
	 *
	 * @param int                                                                 $post_id
	 * @param array<string, array<string, array{styles: array<string, mixed>}>> $styles
	 *
	 * @return bool
	 */
	public static function save_page_styles( $post_id, $styles = [] ) {
		$post_id = absint( $post_id );

		if ( ! $post_id ) {
			return false;
		}

		// Documented in CSSClasses::save_classes()
		$styles = apply_filters( 'zionbuilder/styles/before_save', $styles, self::get_page_styles( $post_id ) );

		$saved = update_post_meta( $post_id, self::PAGE_META_KEY, wp_slash( wp_json_encode( $styles ) ) );

		Assets::generate_post_assets( $post_id );

		return $saved;
	}

	/**
	 * Get saved global element type styles from DB
	 *
	 * @return array<string, array<string, array{styles: array<string, mixed>}>>
	 */
	public static function get_global_styles() {
		if ( null === self::$cached_global_type_styles ) {
			$saved_styles                    = get_option( self::GLOBAL_OPTION_KEY );
			$decoded_styles                  = json_decode( (string) $saved_styles, true );
			self::$cached_global_type_styles = is_array( $decoded_styles ) ? $decoded_styles : [];
		}

		return self::$cached_global_type_styles;
	}

	/**
	 * Get saved page element type styles from DB
	 *
	 * @param int $post_id
	 *
	 * @return array<string, array<string, array{styles: array<string, mixed>}>>
	 */
	public static function get_page_styles( $post_id ) {
		$post_id = absint( $post_id );

		if ( ! $post_id ) {
			return [];
		}

		$saved_styles = get_post_meta( $post_id, self::PAGE_META_KEY, true );

		if ( empty( $saved_styles ) ) {
			return [];
		}

		$decoded = json_decode( $saved_styles, true );

		return is_array( $decoded ) ? $decoded : [];
	}

	/**
	 * Returns the css for global element type styles
	 *
	 * @return string
	 */
	public static function get_global_css() {
		return self::get_css( self::get_global_styles() );
	}

	/**
	 * Returns the css for page element type styles
	 *
	 * @param int $post_id
	 *
	 * @return string
	 */
	public static function get_page_css( $post_id ) {
		return self::get_css( self::get_page_styles( $post_id ) );
	}

	/**
	 * Returns the css for the provided element type styles
	 *
	 * @param array<string, array<string, array<string, mixed>>> $type_styles Saved data, so styles are checked before use
	 *
	 * @return string
	 */
	public static function get_css( $type_styles ) {
		$css = '';

		if ( ! is_array( $type_styles ) ) {
			return $css;
		}

		foreach ( $type_styles as $element_type => $style_elements ) {
			if ( ! is_array( $style_elements ) ) {
				continue;
			}

			$type_class = '.zb-el-' . Utils::camel_case( $element_type );

			foreach ( $style_elements as $style_element_id => $config ) {
				if ( empty( $config['styles'] ) || ! is_array( $config['styles'] ) ) {
					continue;
				}

				$selector = 'wrapper' === $style_element_id ? $type_class : $type_class . ' ' . $style_element_id;

				// Resolves dynamic data (e.g. global colors)
				$model = apply_filters( 'zionbuilder/options/model_parse', $config );

				$css .= Style::get_css_from_selector( [ $selector ], $model );
			}
		}

		return $css;
	}
}
