<?php

namespace ZionBuilder\Elements;

use ZionBuilder\Responsive;
use ZionBuilder\Elements\Concerns\CompilesLayers;
use ZionBuilder\Elements\Concerns\CompilesValues;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class Style
 *
 * @package ZionBuilder\Elements
 */
class Style {
	use CompilesLayers;
	use CompilesValues;

	/**
	 * Builds the CSS for a style config applied to one or more selectors.
	 *
	 * Compiles the element's own styles, then its child styles, each for the states and selectors it targets.
	 *
	 * @param string[] $selectors    Selectors the styles apply to.
	 * @param array    $style_config Style config with a 'styles' key and optionally 'child_styles'.
	 *
	 * @return string CSS.
	 */
	public static function get_css_from_selector( $selectors, $style_config ) {
		$css = '';

		if ( isset( $style_config['styles'] ) ) {
			$selector = implode( ',', $selectors );
			$css     .= self::get_styles( $selector, $style_config['styles'] );
		}

		if ( isset( $style_config['child_styles'] ) && is_array( $style_config['child_styles'] ) ) {
			foreach ( $style_config['child_styles'] as $child_style_config ) {
				$states   = isset( $child_style_config['states'] ) ? $child_style_config['states'] : [ 'default' ];
				$selector = isset( $child_style_config['selector'] ) ? $child_style_config['selector'] : null;

				if ( $selector ) {
					$child_selectors = [];

					foreach ( $selectors as $main_selector ) {
						foreach ( $states as $state ) {
							if ( $state === 'default' ) {
								$child_selectors[] = sprintf( '%s %s', $main_selector, $selector );
							} else {
								$child_selectors[] = sprintf( '%s%s %s', $main_selector, $state, $selector );
							}
						}
					}

					$css .= self::get_css_from_selector( $child_selectors, $child_style_config );
				}
			}
		}

		return $css;
	}

	/**
	 * @param string               $css_selector
	 * @param array<string, mixed> $style_options
	 *
	 * @return string
	 */
	public static function get_styles( $css_selector, $style_options = [] ) {
		$compiled_styles = '';
		$devices_order   = array_keys( Responsive::get_breakpoints_as_device_width() );

		foreach ( $devices_order as $responsive_device_id ) {
			if ( isset( $style_options[$responsive_device_id] ) ) {
				$pseudo_selectors = $style_options[$responsive_device_id];
				$custom_css       = '';

				// Handle custom css. This needs to be done before pseudo selectors so we can remove the invalid 'custom_css' key
				if ( isset( $pseudo_selectors['custom_css'] ) ) {
					$custom_css = str_replace( '[ELEMENT]', $css_selector, $pseudo_selectors['custom_css'] );
					unset( $pseudo_selectors['custom_css'] );
				}

				$pseudo_styles    = self::handle_pseudo_selectors( $css_selector, $pseudo_selectors );
				$compiled_styles .= self::handle_media_query( $responsive_device_id, $pseudo_styles );

				// Add custom css
				if ( ! empty( $custom_css ) ) {
					$compiled_styles .= self::handle_media_query( $responsive_device_id, $custom_css );
				}
			}
		}

		return $compiled_styles;
	}

	/**
	 * @param string $responsive_device_id
	 * @param string $styles
	 *
	 * @return bool|string
	 */
	public static function handle_media_query( $responsive_device_id, $styles ) {
		// Don't proceed if we do not have
		if ( ! $responsive_device_id || ! $styles ) {
			return false;
		}

		if ( 'default' === $responsive_device_id ) {
			return $styles;
		}

		$device_config = null;
		foreach ( Responsive::get_breakpoints() as $breakpoint ) {
			if ( $breakpoint['id'] === $responsive_device_id ) {
				$device_config = $breakpoint;
				break;
			}
		}

		$mode = $device_config['mode'] ?? 'simple';

		if ( 'custom' === $mode ) {
			$start = '@media ' . $device_config['query'] . ' {';
		} else {
			$media_queries = Responsive::get_breakpoints_as_device_width();
			$width_type    = $device_config['widthType'] ?? 'max';
			$property      = 'min' === $width_type ? 'min-width' : 'max-width';
			$start         = '@media (' . $property . ': ' . $media_queries[ $responsive_device_id ] . 'px) {';
		}

		$end = '}';

		return sprintf( '%s%s%s', $start, $styles, $end );
	}

	/**
	 * @param string                              $css_selector
	 * @param array<string, array<string, mixed>> $pseudo_selectors
	 *
	 * @return string
	 */
	public static function handle_pseudo_selectors( $css_selector, $pseudo_selectors ) {
		$compiled_css = '';
		if ( is_array( $pseudo_selectors ) ) {
			foreach ( $pseudo_selectors as $pseudo_selector => $selector_config ) {
				$compiled_css .= self::handle_pseudo_selector( $css_selector, $pseudo_selector, $selector_config );
			}
		}

		return $compiled_css;
	}

	/**
	 * Text for a double-quoted CSS string. Quotes that aren't escaped yet are escaped and line breaks become \A;
	 * backslashes are kept, so CSS escapes such as \f101 (icon fonts) still work.
	 * The editor does the same (escapeCssString() in src/editor/utils/style.js).
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	public static function escape_css_string( $value ) {
		$value = (string) preg_replace( '/(?<!\\\\)((?:\\\\\\\\)*)"/', '$1\\"', $value );
		$value = str_replace( [ "\r\n", "\n", "\r" ], '\\A ', $value );

		// A trailing lone backslash would escape the closing quote
		if ( preg_match( '/(?<!\\\\)(?:\\\\\\\\)*\\\\$/', $value ) ) {
			$value .= '\\';
		}

		// A closing tag would end an inline <style> element
		return str_ireplace( '</style', '<\\/style', $value );
	}

	/**
	 * @param string               $css_selector
	 * @param string               $pseudo_selector
	 * @param array<string, mixed> $style_options
	 *
	 * @return string
	 */
	public static function handle_pseudo_selector( $css_selector, $pseudo_selector, $style_options ) {
		$append          = 'default' !== $pseudo_selector ? $pseudo_selector : '';
		$compiled_styles = self::compile_styles( $style_options );
		$content         = isset( $style_options['content'] ) && is_string( $style_options['content'] ) ? $style_options['content'] : '';
		$content_style   = '' !== $content ? sprintf( 'content: "%s";', self::escape_css_string( $content ) ) : '';
		$compiled_css    = '';

		if ( $compiled_styles || $content_style ) {
			$compiled_css = sprintf( '%s%s {%s%s}', $css_selector, $append, $content_style, $compiled_styles );
		}

		return $compiled_css;
	}


	/**
	 * The CSS filter functions the filter layers can use, in the order of the editor list
	 *
	 * @var string[]
	 */
	const FILTER_TYPES = [ 'grayscale', 'sepia', 'blur', 'brightness', 'hue-rotate', 'saturate', 'opacity', 'contrast', 'invert' ];

	/**
	 * The unit of each filter value. Filters without a unit use a percentage
	 *
	 * @var array<string, string>
	 */
	const FILTER_UNITS = [
		'blur'       => 'px',
		'hue-rotate' => 'deg',
	];

	/**
	 * The keys of the single background, replaced by the background layers
	 *
	 * @var string[]
	 */
	const BACKGROUND_LEGACY_KEYS = [
		'background-color',
		'background-gradient',
		'background-image',
		'background-repeat',
		'background-attachment',
		'background-position-x',
		'background-position-y',
		'background-size',
		'background-size-units',
		'background-clip',
		'background-blend-mode',
	];

	/**
	 * CSS initial values for the background lists, used for layers that don't set a property
	 *
	 * @var array<string, string>
	 */
	const BACKGROUND_LIST_DEFAULTS = [
		'background-position'   => '0% 0%',
		'background-size'       => 'auto',
		'background-repeat'     => 'repeat',
		'background-attachment' => 'scroll',
		'background-blend-mode' => 'normal',
		'background-clip'       => 'border-box',
	];

	/**
	 * @param array<string, mixed> $style_options
	 *
	 * @return string
	 */
	public static function compile_styles( $style_options ) {
		$background_layers_css = '';
		$filter_layers_css     = null;
		$box_shadow_layers_css = '';

		// The box shadow layers replace the single box shadow
		if ( isset( $style_options['box-shadow-layers'] ) && is_array( $style_options['box-shadow-layers'] ) ) {
			$box_shadow = self::compile_box_shadow_layers( $style_options['box-shadow-layers'] );

			if ( $box_shadow !== '' ) {
				$box_shadow_layers_css = sprintf( 'box-shadow: %s;', $box_shadow );
			}

			unset( $style_options['box-shadow'] );
		}

		unset( $style_options['box-shadow-layers'] );

		// The filter layers replace the single filter values
		if ( isset( $style_options['filter-layers'] ) && is_array( $style_options['filter-layers'] ) ) {
			$filter_layers_css = self::compile_filter_layers( $style_options['filter-layers'] );

			foreach ( self::FILTER_TYPES as $filter_type ) {
				unset( $style_options[ $filter_type ] );
			}
		}

		unset( $style_options['filter-layers'] );

		// The background layers replace the single background values
		if ( isset( $style_options['background-layers'] ) && is_array( $style_options['background-layers'] ) ) {
			$background_layers_css = self::compile_background_layers( $style_options['background-layers'] );

			foreach ( self::BACKGROUND_LEGACY_KEYS as $legacy_key ) {
				unset( $style_options[ $legacy_key ] );
			}
		}

		unset( $style_options['background-layers'] );

		// Pseudo element text: handle_pseudo_selector() prints it as a quoted string
		unset( $style_options['content'] );

		$compiled_css            = '';
		$background_position_x   = false;
		$background_position_y   = false;
		$background_image_config = [];
		$text_decoration_value   = [];
		$filter_properties       = [ 'grayscale', 'sepia', 'blur', 'brightness', 'saturate', 'opacity', 'contrast', 'hue-rotate', 'invert' ];
		$transform_origin_x      = '';
		$transform_origin_y      = '';
		$transform_origin_z      = '';
		$compiled_filter         = null === $filter_layers_css ? '' : $filter_layers_css;
		$flex_reverse            = isset( $style_options['flex-reverse'] ) ? $style_options['flex-reverse'] : false;

		foreach ( $style_options as $attribute => $value ) {

			switch ( $attribute ) {
				case in_array( $attribute, $filter_properties, true ):
					switch ( $attribute ) {
						case 'hue-rotate':
							$compiled_filter .= sprintf( '%s(%sdeg) ', $attribute, $value );
							break;

						case 'blur':
							$compiled_filter .= sprintf( '%s(%spx) ', $attribute, $value );
							break;

						default:
							$compiled_filter .= sprintf( '%s(%s%%) ', $attribute, $value );
							break;

					}
					break;

				case 'transform_origin_x_axis':
					$transform_origin_x = $value;
					break;

				case 'transform_origin_y_axis':
					$transform_origin_y = $value;
					break;

				case 'transform_origin_z_axis':
					$transform_origin_z = $value;
					break;

				case 'transform_style':
					$compiled_css .= sprintf( 'transform-style: %s;', $value );
					break;

				case 'flex-reverse':
					break;

				case 'flex-direction':
					if ( ! $flex_reverse ) {
						$compiled_css .= sprintf( 'flex-direction: %s;', $value );
					} else {
						$compiled_css .= ( $value === 'row' ) ? sprintf( 'flex-direction: row-reverse;' ) : sprintf( 'flex-direction: column-reverse;' );
					}

					break;

				case 'order':
				case 'custom-order':
					$compiled_css .= sprintf( 'order: %s;', $value );
					break;

				case 'align-items':
					$compiled_css .= sprintf( 'align-items: %s;', $value );
					break;

				case 'justify-content':
					$compiled_css .= sprintf( 'justify-content: %s;', $value );
					break;

				case 'flex-wrap':
					$compiled_css .= sprintf( 'flex-wrap: %s;', $value );
					break;

				case 'align-content':
					$compiled_css .= sprintf( 'align-content: %s;', $value );
					break;

				case 'flex-grow':
					$compiled_css .= sprintf( 'flex-grow: %s;', $value );
					break;

				case 'flex-shrink':
					$compiled_css .= sprintf( 'flex-shrink: %s;', $value );
					break;

				case 'flex-basis':
					$compiled_css .= sprintf( 'flex-basis: %s;', $value );
					break;

				case 'align-self':
					$compiled_css .= sprintf( 'align-self: %s;', $value );
					break;

				case 'background-gradient':
					$gradient_config = self::compile_gradient( $value );
					if ( ! empty( $gradient_config ) ) {
						$background_image_config[0] = $gradient_config;
					}
					break;

				case 'background-image':
					if ( $value ) {
						$background_image_config[1] = sprintf( 'url(%s)', $value );
					}
					break;

				case 'background-size':
				case 'background-video':
				case 'background-size-units':
					break;
				case 'background-position-x':
					$background_position_x = $value;
					break;
				case 'background-position-y':
					$background_position_y = $value;
					break;
				case 'text-decoration':
					if ( is_array( $value ) ) {
						if ( in_array( 'underline', $value, true ) ) {
							$text_decoration_value[] = 'underline';
						}

						if ( in_array( 'line-through', $value, true ) ) {
							$text_decoration_value[] = 'line-through';
						}

						if ( in_array( 'italic', $value, true ) ) {
							$compiled_css .= sprintf( 'font-style: italic;' );
						}
					}
					break;
				case 'text-shadow':
					$text_shadow = self::compile_box_shadow( $value );
					if ( ! empty( $text_shadow ) ) {
						$compiled_css .= sprintf( 'text-shadow: %s;', $text_shadow );
					}
					break;
				case 'border':
					$border = self::compile_border( $value );
					if ( ! empty( $border ) ) {
						$compiled_css .= $border;
					}
					break;
				case 'border-radius':
					$border_radius = self::compile_border_radius( $value );
					if ( ! empty( $border_radius || $value === 0 ) ) {
						$compiled_css .= $border_radius;
					}
					break;
				case 'box-shadow':
					$box_shadow = self::compile_box_shadow( $value );
					if ( ! empty( $box_shadow || $value === 0 ) ) {
						$compiled_css .= sprintf( 'box-shadow: %s;', $box_shadow );
					}
					break;
				case 'transition-layers':
				case 'transition-property':
				case 'transition-delay':
				case 'transition-duration':
				case 'transition-timing-function':
				case 'custom_css':
					break;
				case 'transform':
					$compiled_css .= self::compile_transform( $value );
					break;
				case 'font-family':
					if ( is_string( $value ) && $value !== '' ) {
						$compiled_css .= sprintf( 'font-family: %s;', self::format_font_family( $value ) );
					}
					break;
				default:
					if ( ( ! empty( $value ) || $value === 0 || $value === '0' ) && ! is_array( $value ) ) {
						$compiled_css .= sprintf( '%s: %s;', $attribute, $value );
					}
					break;
			}
		}

		// Background size
		if ( isset( $style_options['background-size'] ) ) {
			$bg_size_value = $style_options['background-size'];

			if ( $bg_size_value !== 'custom' ) {
				$compiled_css .= sprintf( 'background-size: %s;', $bg_size_value );
			} elseif ( isset( $style_options['background-size-units'] ) ) {
				$bg_size_units = $style_options['background-size-units'];

				if ( isset( $bg_size_units['x'] ) || isset( $bg_size_units['y'] ) ) {
					$x             = isset( $bg_size_units['x'] ) ? $bg_size_units['x'] : 'auto';
					$y             = isset( $bg_size_units['y'] ) ? $bg_size_units['y'] : 'auto';
					$compiled_css .= sprintf( 'background-size: %s %s;', $x, $y );
				}
			}
		}

		// Transform origin
		if ( ! empty( $transform_origin_x ) || ! empty( $transform_origin_y ) || ! empty( $transform_origin_z ) ) {
			$compiled_css .= sprintf( 'transform-origin: %s %s %s;', $transform_origin_x, $transform_origin_y, $transform_origin_z );
		}

		// Filters
		if ( ! empty( $compiled_filter ) ) {
			$compiled_css .= sprintf( '-webkit-filter: %s;', $compiled_filter );
			$compiled_css .= sprintf( 'filter: %s;', $compiled_filter );
		}

		$compiled_css .= $background_layers_css;
		$compiled_css .= $box_shadow_layers_css;

		// Background image
		if ( ! empty( $background_image_config ) ) {
			sort( $background_image_config );
			$background_value = implode( ', ', $background_image_config );
			$compiled_css    .= sprintf( 'background-image: %s;', $background_value );
		}

		// Background position
		if ( $background_position_x || $background_position_y ) {
			$background_position_x = $background_position_x ? $background_position_x : 'center';
			$background_position_y = $background_position_y ? $background_position_y : 'center';
			$compiled_css         .= sprintf( 'background-position: %s %s;', $background_position_x, $background_position_y );
		}

		// Text decoration
		if ( ! empty( $text_decoration_value ) ) {
			$text_decoration_value_string = implode( ' ', $text_decoration_value );
			$compiled_css                .= sprintf( 'text-decoration: %s;', $text_decoration_value_string );
		}

		// Check for transitions. The layers replace the single transition values
		if ( isset( $style_options['transition-layers'] ) && is_array( $style_options['transition-layers'] ) ) {
			$transition = self::compile_transition_layers( $style_options['transition-layers'] );

			if ( $transition !== '' ) {
				$compiled_css .= sprintf( 'transition: %s;', $transition );
			}
		} elseif ( ! empty( $style_options['transition-duration'] ) ) {
			$property        = isset( $style_options['transition-property'] ) ? $style_options['transition-property'] : 'all';
			$duration        = $style_options['transition-duration'];
			$timing_function = isset( $style_options['transition-timing-function'] ) ? $style_options['transition-timing-function'] : 'ease';
			$delay           = isset( $style_options['transition-delay'] ) ? $style_options['transition-delay'] : 0;

			if ( $delay !== 0 ) {
				$compiled_css .= sprintf( 'transition: %s %sms %s %sms;', $property, $duration, $timing_function, $delay );
			} else {
				$compiled_css .= sprintf( 'transition: %s %sms %s ;', $property, $duration, $timing_function );
			}
		}

		return $compiled_css;
	}
}
