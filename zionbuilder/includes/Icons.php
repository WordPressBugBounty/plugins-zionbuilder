<?php

namespace ZionBuilder;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class Icons
 *
 * @package ZionBuilder
 */
class Icons {
	/**
	 * Largest SVG markup, in bytes, accepted as an icon
	 */
	const MAX_SVG_SIZE = 65536;

	const MY_ICONS_OPTION  = '_zionbuilder_my_icons';
	const MY_ICONS_PACK_ID = 'zb-my-icons';

	private $icon_list      = null;
	private $icon_locations = null;
	private $pack_glyphs    = [];

	/**
	 * Holds the already sanitized SVG icons for the current request
	 *
	 * @var array<string, string>
	 */
	private static $sanitized_svgs = [];

	/**
	 * Icons constructor.
	 */
	public function __construct() {
		// Add icons css to dynamic file
		add_filter( 'zionbuilder/cache/dynamic_css', [ $this, 'add_styles_to_dynamic_css' ] );
	}

	/**
	 * Returns the list of all icons
	 */
	public function get_icons_list() {
		if ( null !== $this->icon_list ) {
			return $this->icon_list;
		}

		$icon_locations = $this->get_icons_locations();
		$all_icons      = [];
		foreach ( $icon_locations as $icon_pack_config ) {
			$pack_icons = FileSystem::get_file_system()->get_contents( $icon_pack_config['path'] . 'icons.json' );
			if ( $pack_icons ) {
				$icons_config = json_decode( $pack_icons, true );
				if ( $icons_config ) {
					$all_icons[] = $icons_config;
				}
			}
		}

		if ( ! empty( $this->get_my_icons() ) ) {
			$all_icons[] = $this->get_my_icons_pack();
		}

		$this->icon_list = $all_icons;
		return $all_icons;
	}

	/**
	 * Returns the SVG icons users added from the editor
	 *
	 * @return array<int, array{id: string, name: string, svg: string}>
	 */
	public function get_my_icons() {
		$icons = get_option( self::MY_ICONS_OPTION, [] );

		return is_array( $icons ) ? $icons : [];
	}

	/**
	 * Returns the "My icons" pack, in the format the icon library expects
	 *
	 * @return array<string, mixed>
	 */
	public function get_my_icons_pack() {
		return [
			'id'       => self::MY_ICONS_PACK_ID,
			'name'     => __( 'My icons', 'zionbuilder' ),
			'built_in' => true,
			'virtual'  => true,
			'icons'    => $this->get_my_icons(),
		];
	}

	/**
	 * Saves an SVG icon to the "My icons" pack
	 *
	 * @param string $name The icon name
	 * @param mixed  $svg  The SVG markup
	 *
	 * @return array|\WP_Error The saved icon
	 */
	public function add_my_icon( $name, $svg ) {
		$clean_svg = self::sanitize_svg( $svg );

		if ( '' === $clean_svg ) {
			return new \WP_Error( 'invalid_svg', __( 'This is not a valid SVG icon, or it is too large.', 'zionbuilder' ) );
		}

		$icon = [
			'id'   => uniqid( 'icon-' ),
			'name' => sanitize_text_field( $name ),
			'svg'  => $clean_svg,
		];

		$icons   = $this->get_my_icons();
		$icons[] = $icon;
		update_option( self::MY_ICONS_OPTION, $icons, false );

		return $icon;
	}

	/**
	 * Removes an icon from the "My icons" pack
	 *
	 * Pages using the icon are not affected, as each one keeps its own copy of the SVG.
	 *
	 * @param string $icon_id The icon id
	 *
	 * @return bool True if the icon was found and removed
	 */
	public function delete_my_icon( $icon_id ) {
		$icons     = $this->get_my_icons();
		$remaining = array_values(
			array_filter(
				$icons,
				function ( $icon ) use ( $icon_id ) {
					return $icon['id'] !== $icon_id;
				}
			)
		);

		if ( count( $remaining ) === count( $icons ) ) {
			return false;
		}

		update_option( self::MY_ICONS_OPTION, $remaining, false );

		return true;
	}

	public function get_icon_package_data( $icon_set_id ) {
		$icons_locations = $this->get_icons_locations();

		if ( isset( $icons_locations[$icon_set_id] ) ) {
			return $icons_locations[$icon_set_id];
		}

		return false;
	}

	private function get_builtin_icons() {
		return [
			'FontAwesome5Free-Regular'   => [
				'name'      => 'Font Awesome 5 Free Regular',
				'id'        => 'FontAwesome5Free-Regular',
				'url'       => Utils::get_file_url( 'assets/icons/FontAwesome5Free-Regular/', 'relative' ),
				'path'      => Utils::get_file_path( 'assets/icons/FontAwesome5Free-Regular/' ),
				'file_name' => 'fa-regular-400',
				'built_in'  => true,
			],
			'FontAwesome5Free-Solid'     => [
				'name'      => 'Font Awesome 5 Free Solid',
				'id'        => 'FontAwesome5Free-Solid',
				'url'       => Utils::get_file_url( 'assets/icons/FontAwesome5Free-Solid/', 'relative' ),
				'path'      => Utils::get_file_path( 'assets/icons/FontAwesome5Free-Solid/' ),
				'file_name' => 'fa-solid-900',
				'built_in'  => true,
			],
			'FontAwesome5Brands-Regular' => [
				'name'      => 'Font Awesome 5 Brands Regular',
				'id'        => 'FontAwesome5Brands-Regular',
				'url'       => Utils::get_file_url( 'assets/icons/FontAwesome5Brands-Regular/', 'relative' ),
				'path'      => Utils::get_file_path( 'assets/icons/FontAwesome5Brands-Regular/' ),
				'file_name' => 'fa-brands-400',
				'built_in'  => true,
			],
		];
	}

	/**
	 * Get icons locations
	 *
	 * Will return a list of icon locations
	 *
	 * @param bool $use_cache
	 *
	 * @return mixed|void|null
	 */
	public function get_icons_locations( $use_cache = true ) {
		if ( $use_cache && null !== $this->icon_locations ) {
			return $this->icon_locations;
		}

		// User custom locations
		$this->icon_locations = apply_filters( 'zionbuilder/icons/locations', $this->get_builtin_icons() );

		return $this->icon_locations;
	}


	/**
	 * Returns a specific icon unicode
	 *
	 * @param string $icon The icon config
	 *
	 * @return string
	 */
	public static function get_icon( $icon ) {
		if ( strpos( $icon, 'u' ) === 0 ) {
			$icon = json_decode( '"\\' . $icon . '"' );
		}
		return $icon;
	}


	/**
	 * Returns the icon attributes as list
	 *
	 * @param array $icon The icon config
	 *
	 * @return array The icon HTML attributes as list
	 */
	public static function get_icon_attributes( $icon ) {
		if ( ! is_array( $icon ) || empty( $icon['family'] ) || empty( $icon['unicode'] ) ) {
			return [];
		}

		return [
			'data-znpbiconfam' => $icon['family'],
			'data-znpbicon'    => self::get_icon( $icon['unicode'] ),
			'aria-hidden'      => 'true',
		];
	}


	/**
	 * Returns the inline SVG markup for an icon option value
	 *
	 * Pasted SVG icons always render this way. Font icons are converted from their pack's SVG font,
	 * so a page only pays for the glyphs it uses instead of a whole font file.
	 *
	 * @param array $icon The icon config
	 *
	 * @return string|null The SVG markup, or null when the icon must render through its font
	 */
	public static function get_icon_svg( $icon ) {
		if ( ! is_array( $icon ) ) {
			return null;
		}

		if ( isset( $icon['type'] ) && 'svg' === $icon['type'] ) {
			$svg = self::sanitize_svg( isset( $icon['svg'] ) ? $icon['svg'] : '' );
			return '' !== $svg ? $svg : null;
		}

		if ( empty( $icon['family'] ) || empty( $icon['unicode'] ) || Settings::get_value( 'performance.use_icon_fonts', false ) === true ) {
			return null;
		}

		return Plugin::instance()->icons->get_font_icon_svg( $icon['family'], $icon['unicode'] );
	}

	/**
	 * Converts a font icon to inline SVG
	 *
	 * @param string $family  The icon pack name
	 * @param string $unicode The glyph code, for example uf067
	 *
	 * @return string|null The SVG markup, or null when the pack or the glyph cannot be found
	 */
	private function get_font_icon_svg( $family, $unicode ) {
		$pack = $this->get_pack_glyphs( $family );

		if ( ! $pack || ! isset( $pack['glyphs'][$unicode] ) ) {
			return null;
		}

		$glyph   = $pack['glyphs'][$unicode];
		$ascent  = $pack['ascent'];
		$height  = $ascent - $pack['descent'];
		$em      = $pack['em'];
		$advance = $glyph['w'];

		return sprintf(
			'<svg class="znpb-icon-svg" aria-hidden="true" fill="currentColor" viewBox="0 %s %s %s" width="%sem" height="%sem"><path transform="scale(1,-1)" d="%s"/></svg>',
			self::format_number( -$ascent ),
			self::format_number( $advance ),
			self::format_number( $height ),
			self::format_number( $advance / $em ),
			self::format_number( $height / $em ),
			esc_attr( $glyph['d'] )
		);
	}

	/**
	 * Formats a number for SVG attributes, always with a dot as decimal separator
	 *
	 * @param float $number
	 *
	 * @return string
	 */
	private static function format_number( $number ) {
		return rtrim( rtrim( number_format( $number, 4, '.', '' ), '0' ), '.' );
	}

	/**
	 * Returns the glyphs of an icon pack
	 *
	 * @param string $family The icon pack name
	 *
	 * @return array|null
	 */
	private function get_pack_glyphs( $family ) {
		if ( ! array_key_exists( $family, $this->pack_glyphs ) ) {
			$this->pack_glyphs[$family] = $this->load_pack_glyphs( $family );
		}

		return $this->pack_glyphs[$family];
	}

	/**
	 * Loads the glyphs of an icon pack from cache, building the cache from the pack's SVG font if needed
	 *
	 * @param string $family The icon pack name
	 *
	 * @return array|null
	 */
	private function load_pack_glyphs( $family ) {
		$pack = null;

		// Icon values store the pack name, while the locations are keyed by the pack id
		foreach ( $this->get_icons_locations() as $location ) {
			if ( isset( $location['name'] ) && $location['name'] === $family ) {
				$pack = $location;
				break;
			}
		}

		if ( ! $pack || empty( $pack['path'] ) || empty( $pack['file_name'] ) ) {
			return null;
		}

		$font_file   = $pack['path'] . $pack['file_name'] . '.svg';
		$file_system = FileSystem::get_file_system();

		if ( ! $file_system || ! is_readable( $font_file ) ) {
			return null;
		}

		$cache_folder = FileSystem::get_zionbuilder_upload_dir( 'cache/icons/' );
		$cache_file   = $cache_folder['basedir'] . sanitize_file_name( $pack['id'] ) . '-' . filemtime( $font_file ) . '.json';

		if ( is_readable( $cache_file ) ) {
			$cached = json_decode( (string) $file_system->get_contents( $cache_file ), true );

			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$glyphs = $this->parse_svg_font( (string) $file_system->get_contents( $font_file ) );

		if ( $glyphs ) {
			$file_system->put_contents( $cache_file, wp_json_encode( $glyphs ), 0644 );
		}

		return $glyphs;
	}

	/**
	 * Extracts the glyphs from the contents of an SVG font
	 *
	 * @param string $contents The SVG font file contents
	 *
	 * @return array|null
	 */
	private function parse_svg_font( $contents ) {
		$previous_errors_state = libxml_use_internal_errors( true );
		$xml                   = simplexml_load_string( $contents, 'SimpleXMLElement', LIBXML_NONET );
		libxml_use_internal_errors( $previous_errors_state );

		if ( ! is_object( $xml ) || ! isset( $xml->defs->font->{'font-face'} ) ) {
			return null;
		}

		$font            = $xml->defs->font;
		$font_face       = $font->{'font-face'}->attributes();
		$default_advance = (float) $font->attributes()['horiz-adv-x'];
		$em              = (float) $font_face['units-per-em'];
		$em              = $em > 0 ? $em : 1000;
		$glyphs          = [];

		foreach ( $font->glyph as $glyph ) {
			$attributes = $glyph->attributes();
			$path       = trim( preg_replace( '/\s+/', ' ', (string) $attributes['d'] ) );
			// Same key format as the unicode values saved in icons.json
			$unicode = trim( (string) wp_json_encode( (string) $attributes['unicode'] ), '\\"' );

			if ( '' === $path || '' === $unicode ) {
				continue;
			}

			$advance = (float) $attributes['horiz-adv-x'];

			$glyphs[$unicode] = [
				'd' => $path,
				'w' => $advance > 0 ? $advance : $default_advance,
			];
		}

		if ( empty( $glyphs ) ) {
			return null;
		}

		return [
			'em'      => $em,
			'ascent'  => isset( $font_face['ascent'] ) ? (float) $font_face['ascent'] : $em,
			'descent' => isset( $font_face['descent'] ) ? (float) $font_face['descent'] : 0.0,
			'glyphs'  => $glyphs,
		];
	}

	/**
	 * Sanitizes SVG markup so it is safe to print
	 *
	 * Runs when an icon renders, not only when it is saved, so templates imported or
	 * written straight to the page data are covered as well.
	 *
	 * @param mixed $svg The SVG markup
	 *
	 * @return string The safe SVG markup, or an empty string if the value is not a usable SVG
	 */
	public static function sanitize_svg( $svg ) {
		if ( ! is_string( $svg ) || '' === $svg || strlen( $svg ) > self::MAX_SVG_SIZE ) {
			return '';
		}

		$key = md5( $svg );

		if ( ! isset( self::$sanitized_svgs[$key] ) ) {
			self::$sanitized_svgs[$key] = self::run_svg_sanitizer( $svg );
		}

		return self::$sanitized_svgs[$key];
	}

	/**
	 * Strips anything that is not on the SVG allowlist and normalizes the root element
	 *
	 * @param string $svg The SVG markup
	 *
	 * @return string
	 */
	private static function run_svg_sanitizer( $svg ) {
		if ( ! preg_match( '#<svg\b.*</svg>#is', $svg, $matches ) ) {
			return '';
		}

		// wp_kses keeps the text of removed tags, which would leave script source inside the icon
		$markup = preg_replace( '#<(script|style)\b.*?</\1\s*>#is', '', $matches[0] );
		$clean  = wp_kses( (string) $markup, self::get_svg_allowlist() );

		if ( ! preg_match( '/^\s*<svg\b([^>]*)>/i', $clean, $root ) ) {
			return '';
		}

		$attributes = $root[1];

		// Keep the drawing's scale when only a fixed size was provided
		if ( ! preg_match( '/\sviewbox\s*=/i', $attributes ) && preg_match( '/\swidth\s*=\s*["\']?\s*([\d.]+)(?:px)?\s*(?:["\'\s]|$)/i', $attributes, $width ) && preg_match( '/\sheight\s*=\s*["\']?\s*([\d.]+)(?:px)?\s*(?:["\'\s]|$)/i', $attributes, $height ) ) {
			$attributes .= sprintf( ' viewBox="0 0 %s %s"', $width[1], $height[1] );
		}

		$attributes = preg_replace( '/\s(width|height)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $attributes );
		$new_root   = sprintf( '<svg class="znpb-icon-svg znpb-icon-svg--custom" aria-hidden="true" width="1em" height="1em"%s>', $attributes );

		return $new_root . substr( ltrim( $clean ), strlen( ltrim( $root[0] ) ) );
	}

	/**
	 * Returns the tags and attributes allowed in an SVG icon
	 *
	 * Anything able to run code or load another resource is left out on purpose:
	 * script, style, foreignObject, use, image, href and every event attribute.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function get_svg_allowlist() {
		$presentation = array_fill_keys(
			[
				'id',
				'transform',
				'fill',
				'fill-opacity',
				'fill-rule',
				'stroke',
				'stroke-width',
				'stroke-linecap',
				'stroke-linejoin',
				'stroke-miterlimit',
				'stroke-dasharray',
				'stroke-dashoffset',
				'stroke-opacity',
				'opacity',
				'color',
				'clip-path',
				'clip-rule',
				'mask',
				'vector-effect',
				'paint-order',
			],
			true
		);

		$with = function ( $attributes ) use ( $presentation ) {
			return $presentation + array_fill_keys( $attributes, true );
		};

		$gradient = [ 'gradientunits', 'gradienttransform', 'spreadmethod', 'x1', 'x2', 'y1', 'y2', 'cx', 'cy', 'r', 'fx', 'fy' ];

		return [
			'svg'            => $with( [ 'xmlns', 'viewbox', 'width', 'height', 'preserveaspectratio' ] ),
			'g'              => $with( [] ),
			'defs'           => $with( [] ),
			'title'          => [],
			'desc'           => [],
			'path'           => $with( [ 'd', 'pathlength' ] ),
			'circle'         => $with( [ 'cx', 'cy', 'r' ] ),
			'ellipse'        => $with( [ 'cx', 'cy', 'rx', 'ry' ] ),
			'rect'           => $with( [ 'x', 'y', 'width', 'height', 'rx', 'ry' ] ),
			'line'           => $with( [ 'x1', 'x2', 'y1', 'y2' ] ),
			'polyline'       => $with( [ 'points' ] ),
			'polygon'        => $with( [ 'points' ] ),
			'lineargradient' => $with( $gradient ),
			'radialgradient' => $with( $gradient ),
			'stop'           => [
				'offset'       => true,
				'stop-color'   => true,
				'stop-opacity' => true,
			],
			'clippath'       => $with( [ 'clippathunits' ] ),
			'mask'           => $with( [ 'x', 'y', 'width', 'height', 'maskunits', 'maskcontentunits' ] ),
		];
	}

	/**
	 * Returns the HTML attributes for a specific icon
	 *
	 * @param array $icon The icon config
	 *
	 * @return string The HTML attributes required to render the icon
	 */
	public static function get_icon_attribute_string( $icon ) {
		$result = '';
		if ( ! is_array( $icon ) ) {
			return $result;
		}
		if ( empty( $icon['family'] ) || empty( $icon['unicode'] ) ) {
			return $result;
		}

		return 'data-znpbiconfam="' . $icon['family'] . '" data-znpbicon="' . self::get_icon( $icon['unicode'] ) . '"';
	}

	/**
	 * Adds styles for icons to dynamic css file
	 *
	 * @param string $css The current css for the dynamic css
	 *
	 * @return string Original css plus the icons css
	 */
	public function add_styles_to_dynamic_css( $css ) {
		$css .= $this->get_icons_css();

		return $css;
	}


	/**
	 * Returns the css for the icons
	 *
	 * @return string
	 */
	public function get_icons_css() {
		$icons_locations = $this->get_icons_locations();
		$output          = '
		[data-znpbicon]:before {
			content: attr(data-znpbicon)
		}
		.znpb-icon-svg {
			display: inline-block;
			vertical-align: -.125em;
		}';
		foreach ( $icons_locations as $font_data ) {
			$output .= $this->get_icon_package_css( $font_data );
		}
		return $output;
	}

	/**
	 * Returns the @font-face of the zb-elements icon font, its glyph rules, and the base class of the glyph span
 * (see UIElementIcon.vue).
	 * Added to zb-common-base with the other icon fonts (see Scripts::add_icons_css()).
	 *
	 * @return string
	 */
	public function get_element_icons_font_css() {
		$font_url = Utils::get_file_url( 'assets/fonts/zb-elements' );
		// One ::before rule per element icon, generated with the font (bin/build-element-font.py).
		$glyphs = FileSystem::get_file_system()->get_contents( Plugin::instance()->get_root_path() . 'assets/fonts/zb-elements.css' );

		// Browsers cache a font by its URL: a rebuilt font needs a new URL, or glyphs keep showing the old ones.
		$font_file = Plugin::instance()->get_root_path() . 'assets/fonts/zb-elements.woff2';
		$font_ver  = is_file( $font_file ) ? filemtime( $font_file ) : Plugin::instance()->get_version();

		return "
			@font-face {
				font-family: 'zb-elements';
				src: url('{$font_url}.woff2?ver={$font_ver}') format('woff2'),
					url('{$font_url}.woff?ver={$font_ver}') format('woff'),
					url('{$font_url}.ttf?ver={$font_ver}') format('truetype');
				font-weight: 400;
				font-style: normal;
				font-display: block;
			}
			.zb-element-glyph {
				font-family: 'zb-elements';
				font-style: normal;
				font-weight: 400;
			}
		" . $glyphs;
	}

	/**
	 * Returns the css for a specific icon config
	 *
	 * @param array $icon_package_config The icon config
	 *
	 * @return string The css based on the config provided
	 */
	public function get_icon_package_css( $icon_package_config ) {
		$font_name = esc_html( $icon_package_config['name'] );

		$icon_file            = $icon_package_config['url'] . $icon_package_config['file_name'];
		$normalized_font_name = preg_replace( '/\s+/', '_', $font_name );
		return "
			@font-face {
				font-family: \"{$font_name}\"; font-weight: normal; font-style: normal;
				src: url(\"{$icon_file}.eot\");
				src: url(\"{$icon_file}.eot#iefix\") format(\"embedded-opentype\"),
				url(\"{$icon_file}.woff\") format(\"woff\"),
				url(\"{$icon_file}.ttf\") format(\"truetype\"),
				url(\"{$icon_file}.svg#{$normalized_font_name}\") format(\"svg\");
				font-style: normal;
				font-weight: 400;
				font-display: block;
			}
			[data-znpbiconfam=\"{$font_name}\"]:before, [data-znpbiconfam=\"{$font_name}\"] {
				font-family: \"{$font_name}\";
				font-weight: 400;
			}
		";
	}
}
