<?php

namespace ZionBuilder\FontsManager\Fonts;

use ZionBuilder\Plugin;
use ZionBuilder\Settings;
use ZionBuilder\Utils;
use ZionBuilder\Variables;
use ZionBuilder\FileSystem;
use ZionBuilder\FontsManager\FontProvider;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class GoogleFonts
 *
 * Manages Google fonts catalog lookups, used-font persistence, and frontend enqueue.
 *
 * @package ZionBuilder\FontsManager\Fonts
 */
class GoogleFonts extends FontProvider {
	const META_KEY          = '_zionbuilder_google_fonts';
	const GLOBAL_OPTION_KEY = '_zionbuilder_global_google_fonts';
	const DEFAULT_VARIANTS  = [ 'regular', '700', 'italic', '700italic' ];
	const DEFAULT_SUBSETS   = [ 'latin' ];

	/**
	 * Cached set of Google font family names from the catalog JSON.
	 *
	 * @var array<string, true>|null
	 */
	private static $catalog_families = null;

	/**
	 * Families collected while generating page CSS.
	 *
	 * @var array<string, true>
	 */
	private static $collected_families = [];

	public static function get_id() {
		return 'google_fonts';
	}

	/**
	 * Main class constructor
	 */
	public function __construct() {
		parent::__construct();
		add_action( 'zionbuilder/frontend/before_load_styles', [ __CLASS__, 'enqueue_global_fonts' ] );
		// @phpstan-ignore-next-line return.void -- enqueue_fonts_for_post() returns the css for direct callers
		add_action( 'zionbuilder/assets/enqueue_assets_for_post', [ __CLASS__, 'enqueue_fonts_for_post' ] );
		add_action( 'zionbuilder/settings/save', [ __CLASS__, 'clear_local_google_fonts_cache' ] );
	}

	/**
	 * Legacy settings getter (kept for backward compatibility).
	 *
	 * @return array
	 */
	public static function get_fonts() {
		return Settings::get_value( 'google_fonts', [] );
	}

	/**
	 * Clear the local Google fonts cache when relevant settings change.
	 *
	 * @param array $new_values
	 *
	 * @return void
	 */
	public static function clear_local_google_fonts_cache( $new_values ) {
		if ( Settings::get_value( 'performance.local_google_fonts', false ) === true ) {
			LocalGoogleFonts::delete_cache();
		}
	}

	/**
	 * Google fonts catalog is loaded in the builder via REST; no settings whitelist.
	 *
	 * @return array
	 */
	public function get_data_set() {
		return [];
	}

	/**
	 * Returns a map of valid Google font family names.
	 *
	 * @return array<string, true>
	 */
	public static function get_catalog_families() {
		if ( null !== self::$catalog_families ) {
			return self::$catalog_families;
		}

		self::$catalog_families = [];
		$google_fonts_json      = Utils::get_file_path( 'includes/data_sets/google_fonts.json' );
		$google_fonts           = json_decode( FileSystem::get_file_system()->get_contents( $google_fonts_json ), true );

		if ( empty( $google_fonts['items'] ) || ! is_array( $google_fonts['items'] ) ) {
			return self::$catalog_families;
		}

		foreach ( $google_fonts['items'] as $font ) {
			if ( ! empty( $font['family'] ) && is_string( $font['family'] ) ) {
				self::$catalog_families[ $font['family'] ] = true;
			}
		}

		return self::$catalog_families;
	}

	/**
	 * @param string $family
	 *
	 * @return bool
	 */
	public static function is_google_font( $family ) {
		if ( ! is_string( $family ) || '' === $family ) {
			return false;
		}

		$catalog = self::get_catalog_families();
		return isset( $catalog[ $family ] );
	}

	/**
	 * @return void
	 */
	public static function reset_collected_families() {
		self::$collected_families = [];
	}

	/**
	 * The base family and every mode override family a font-family value uses. A font variable
	 * may use one family by default and another one in a mode; all of them need loading.
	 *
	 * @param string $font_family
	 *
	 * @return list<string>
	 */
	public static function google_families_from_value( $font_family ) {
		$resolved = Variables::get_value_by_token( $font_family );

		if ( null === $resolved ) {
			return [ $font_family ];
		}

		$families = [];

		foreach ( array_merge( [ $resolved ], self::mode_values_by_token( $font_family ) ) as $value ) {
			$parts  = explode( ',', (string) $value );
			$family = trim( trim( $parts[0] ), "\"' " );

			if ( '' !== $family && ! in_array( $family, $families, true ) ) {
				$families[] = $family;
			}
		}

		return $families;
	}

	/**
	 * The mode override values of the variable a token points at, if any
	 *
	 * @param string $token
	 *
	 * @return array<string, string>
	 */
	private static function mode_values_by_token( $token ) {
		if ( ! preg_match( '/^var\(--zb-var-([A-Za-z0-9_-]+)\)$/', trim( (string) $token ), $matches ) ) {
			return [];
		}

		foreach ( Variables::get_variables_with_names( Variables::get_data() ) as $variable ) {
			if ( $variable['id'] === $matches[1] && isset( $variable['mode_values'] ) && is_array( $variable['mode_values'] ) ) {
				return array_filter(
					$variable['mode_values'],
					function ( $value ) {
						return is_string( $value ) && '' !== trim( $value );
					}
				);
			}
		}

		return [];
	}

	/**
	 * Recursively collect Google font-family values from a styles tree.
	 *
	 * @param mixed $value
	 *
	 * @return void
	 */
	public static function collect_from_styles( $value ) {
		if ( ! is_array( $value ) ) {
			return;
		}

		if ( isset( $value['font-family'] ) && is_string( $value['font-family'] ) ) {
			foreach ( self::google_families_from_value( $value['font-family'] ) as $family ) {
				if ( self::is_google_font( $family ) ) {
					self::$collected_families[ $family ] = true;
				}
			}
		}

		if (
			isset( $value['font-typography'] ) &&
			is_array( $value['font-typography'] ) &&
			isset( $value['font-typography']['font-family'] ) &&
			is_string( $value['font-typography']['font-family'] )
		) {
			foreach ( self::google_families_from_value( $value['font-typography']['font-family'] ) as $family ) {
				if ( self::is_google_font( $family ) ) {
					self::$collected_families[ $family ] = true;
				}
			}
		}

		foreach ( $value as $child ) {
			if ( is_array( $child ) ) {
				self::collect_from_styles( $child );
			}
		}
	}

	/**
	 * @param array<int, string> $families
	 *
	 * @return array<int, array{font_family: string, font_variants: array<int, string>, font_subset: array<int, string>}>
	 */
	public static function families_to_font_configs( array $families ) {
		$configs = [];

		foreach ( array_unique( $families ) as $family ) {
			if ( ! self::is_google_font( $family ) ) {
				continue;
			}

			$configs[] = [
				'font_family'   => $family,
				'font_variants' => self::DEFAULT_VARIANTS,
				'font_subset'   => self::DEFAULT_SUBSETS,
			];
		}

		return $configs;
	}

	/**
	 * @return array<int, array{font_family: string, font_variants: array<int, string>, font_subset: array<int, string>}>
	 */
	public static function get_collected_font_configs() {
		return self::families_to_font_configs( array_keys( self::$collected_families ) );
	}

	/**
	 * Persist used Google fonts for a post.
	 *
	 * @param int   $post_id
	 * @param array $fonts
	 *
	 * @return void
	 */
	public static function save_fonts_for_post( $post_id, $fonts ) {
		$post_id = absint( $post_id );

		if ( ! $post_id ) {
			return;
		}

		if ( empty( $fonts ) ) {
			delete_post_meta( $post_id, self::META_KEY );
			return;
		}

		update_post_meta( $post_id, self::META_KEY, $fonts );
	}

	/**
	 * Persist Google fonts used by global CSS classes.
	 *
	 * @param array $fonts
	 *
	 * @return void
	 */
	public static function save_global_fonts( $fonts ) {
		if ( empty( $fonts ) ) {
			delete_option( self::GLOBAL_OPTION_KEY );
			return;
		}

		update_option( self::GLOBAL_OPTION_KEY, $fonts, false );
	}

	/**
	 * @param int $post_id
	 *
	 * @return array
	 */
	public static function get_fonts_for_post( $post_id ) {
		$fonts = get_post_meta( absint( $post_id ), self::META_KEY, true );
		return is_array( $fonts ) ? $fonts : [];
	}

	/**
	 * @return array
	 */
	public static function get_global_fonts() {
		$fonts = get_option( self::GLOBAL_OPTION_KEY, [] );
		return is_array( $fonts ) ? $fonts : [];
	}

	/**
	 * Build the Google fonts stylesheet URL for a font config list.
	 *
	 * @param array $fonts
	 *
	 * @return string|false
	 */
	public static function get_enqueue_link( $fonts = null ) {
		if ( null === $fonts ) {
			$fonts = self::get_fonts();
		}

		if ( empty( $fonts ) ) {
			return false;
		}

		// Check if we need to load the fonts locally
		if ( Settings::get_value( 'performance.local_google_fonts', false ) === true ) {
			$local_fonts_instance = new LocalGoogleFonts( $fonts );

			if ( ! $local_fonts_instance->stylesheet_exists() ) {
				$local_fonts_instance->process_fonts();
			}

			return $local_fonts_instance->get_stylesheet_url();
		}

		$font_subsets = [];
		$font_links   = [];

		foreach ( $fonts as $font ) {
			if ( empty( $font['font_family'] ) ) {
				continue;
			}

			$variants = ! empty( $font['font_variants'] ) && is_array( $font['font_variants'] ) ? $font['font_variants'] : self::DEFAULT_VARIANTS;
			$subsets  = ! empty( $font['font_subset'] ) && is_array( $font['font_subset'] ) ? $font['font_subset'] : self::DEFAULT_SUBSETS;

			foreach ( $subsets as $subset ) {
				if ( ! in_array( $subset, $font_subsets, true ) ) {
					$font_subsets[] = $subset;
				}
			}

			$font_links[] = str_replace( ' ', '+', $font['font_family'] ) . ':' . implode( ',', $variants );
		}

		if ( empty( $font_links ) ) {
			return false;
		}

		$combined_fonts_string = implode( '|', $font_links ) . '&subset=' . implode( ',', $font_subsets ) . '&display=' . Settings::get_value( 'performance.fonts_display', 'swap' );

		return '//fonts.googleapis.com/css?family=' . $combined_fonts_string;
	}

	/**
	 * @param array  $fonts
	 * @param string $handle
	 *
	 * @return void
	 */
	public static function enqueue_font_list( $fonts, $handle = 'zion-google-fonts' ) {
		$enqueue_link = self::get_enqueue_link( $fonts );

		if ( $enqueue_link ) {
			wp_enqueue_style( $handle, $enqueue_link, [], Plugin::instance()->get_version() );
		}
	}

	/**
	 * Enqueue Google fonts used by global CSS classes.
	 *
	 * @return void
	 */
	public static function enqueue_global_fonts() {
		self::enqueue_global_fonts_handle();
	}

	/**
	 * Enqueue Google fonts used by a specific post.
	 *
	 * @param int $post_id
	 *
	 * @return string|false Style handle when fonts were enqueued, false otherwise.
	 */
	public static function enqueue_fonts_for_post( $post_id ) {
		$post_id = absint( $post_id );

		if ( ! $post_id ) {
			return false;
		}

		$fonts  = self::get_fonts_for_post( $post_id );
		$handle = 'zion-google-fonts-post-' . $post_id;

		if ( empty( $fonts ) ) {
			return false;
		}

		self::enqueue_font_list( $fonts, $handle );

		return wp_style_is( $handle, 'enqueued' ) ? $handle : false;
	}

	/**
	 * Enqueue Google fonts used by global CSS classes.
	 *
	 * @return string|false Style handle when fonts were enqueued, false otherwise.
	 */
	public static function enqueue_global_fonts_handle() {
		$fonts  = self::get_global_fonts();
		$handle = 'zion-google-fonts-global';

		if ( empty( $fonts ) ) {
			return false;
		}

		self::enqueue_font_list( $fonts, $handle );

		return wp_style_is( $handle, 'enqueued' ) ? $handle : false;
	}

	/**
	 * Legacy entry point kept for compatibility.
	 *
	 * @return void
	 */
	public static function enqueue_fonts() {
		self::enqueue_global_fonts();

		$registered_posts = Plugin::$instance->renderer->get_registered_areas();
		foreach ( array_keys( $registered_posts ) as $post_id ) {
			self::enqueue_fonts_for_post( $post_id );
		}
	}
}
