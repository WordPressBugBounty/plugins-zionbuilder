<?php

namespace ZionBuilder\Elements\Concerns;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * CompilesValues trait
 *
 * Compilers for single style values (box-shadow, border, transform, font family, border radius and gradient)
 * into CSS.
 *
 * @package ZionBuilder
 */
trait CompilesValues {
	/**
	 * Compiles gradient config to valid gradient css
	 *
	 * @param array<int, mixed> $config
	 *
	 * @return string
	 */
	public static function compile_gradient( $config ) {
		if ( ! is_array( $config ) ) {
			return '';
		}

		$gradients = [];

		foreach ( $config as $gradient_config ) {
			$colors   = [];
			$position = '90deg';
			if ( ! empty( $gradient_config['colors'] ) ) {
				usort(
					$gradient_config['colors'],
					function ( $a, $b ) {
						return $a['position'] > $b['position'] ? 1 : -1;
					}
				);

				foreach ( $gradient_config['colors'] as $value ) {
					$colors[] = sprintf( '%s %s%%', $value['color'], $value['position'] );
				}

				if ( $gradient_config['type'] === 'radial' ) {
					$position_x = isset( $gradient_config['position']['x'] ) ? $gradient_config['position']['x'] : 50;
					$position_y = isset( $gradient_config['position']['y'] ) ? $gradient_config['position']['y'] : 50;
					$position   = sprintf( 'circle at %s%% %s%%', $position_x, $position_y );
				} else {
					$position = sprintf( '%sdeg', $gradient_config['angle'] );
				}

				$gradients[] = sprintf( '%s-gradient(%s, %s)', $gradient_config['type'], $position, implode( ', ', $colors ) );
			}
		}
		$reversed = array_reverse( $gradients );
		return implode( ', ', $reversed );
	}

	/**
	 * Compiles box shadow list to valid CSS
	 *
	 * @param array<string, string> $options
	 *
	 * @return string
	 */
	public static function compile_box_shadow( $options ) {
		$offset_x = isset( $options['offset-x'] ) ? $options['offset-x'] : 0;
		$offset_y = isset( $options['offset-y'] ) ? $options['offset-y'] : 0;

		if ( isset( $options['offset-x'] ) || isset( $options['offset-y'] ) || isset( $options['blur'] ) || isset( $options['spread'] ) || isset( $options['color'] ) || isset( $options['inset'] ) ) {
			$shadow_list = [ $offset_x, $offset_y ];

			if ( isset( $options['blur'] ) ) {
				$shadow_list[] = $options['blur'];
			}

			if ( isset( $options['spread'] ) ) {
				$shadow_list[] = $options['spread'];
			}

			if ( isset( $options['color'] ) ) {
				$shadow_list[] = $options['color'];
			}

			if ( isset( $options['inset'] ) && $options['inset'] ) {
				$shadow_list[] = 'inset';
			}

			return implode( ' ', $shadow_list );
		}

		return '';
	}

	/**
	 * Compiles border config to valid CSS
	 *
	 * @param array<string, array<string, string>> $border_config
	 *
	 * @return string
	 */
	public static function compile_border( $border_config ) {
		$css = '';
		if ( is_array( $border_config ) ) {
			foreach ( $border_config as $border_position => $border_value ) {
				if ( isset( $border_value['width'] ) ) {
					$color = isset( $border_value['color'] ) ? $border_value['color'] : false;
					$width = $border_value['width'];
					$style = isset( $border_value['style'] ) ? $border_value['style'] : 'solid';

					if ( $border_position === 'all' ) {
						$css .= sprintf( 'border: %s %s %s;', $width, $style, $color );
					} else {
						$css .= sprintf( 'border-%s: %s %s %s;', $border_position, $width, $style, $color );
					}
				}
			}
		}

		return $css;
	}

	/**
	 * Compiles transform config to valid css
	 *
	 * @param array<int, array<string, mixed>> $value
	 *
	 * @return string
	 */
	public static function compile_transform( $value ) {
		$transform_string     = '';
		$origin_string        = '';
		$combined_styles      = '';
		$perspective_origin_x = '';
		$perspective_origin_y = '';
		$origin               = '';
		$x_axis               = '';
		$y_axis               = '';

		if ( is_array( $value ) ) {
			foreach ( $value as $transform_config ) {
				// Hidden transform layers
				if ( ! is_array( $transform_config ) || ! empty( $transform_config['hidden'] ) ) {
					continue;
				}

				$property                = isset( $transform_config['property'] ) ? $transform_config['property'] : 'translate';
				$current_property_config = isset( $transform_config[$property] ) ? $transform_config[$property] : [];

				if ( is_array( $current_property_config ) ) {
					foreach ( $current_property_config as $property_id => $property_value ) {
						if ( $property === 'transform-origin' ) {
							$origin_string .= $property_value . ' ';
						} elseif ( $property === 'perspective' ) {
							if ( $property_id === 'perspective_value' ) {
								$transform_string .= sprintf( 'perspective(%s) ', $property_value );
							}
							if ( $property_id === 'perspective_origin_x_axis' ) {
								$perspective_origin_x .= sprintf( '%s', $property_value );
							}
							if ( $property_id === 'perspective_origin_y_axis' ) {
								$perspective_origin_y .= sprintf( '%s', $property_value );
							}
						} else {
							$transform_string .= sprintf( '%s(%s) ', $property_id, $property_value );
						}
					}
				}
			}

			if ( ! empty( $transform_string ) ) {
				$combined_styles .= sprintf( 'transform: %s;', $transform_string );
			}
		}

		return $combined_styles;
	}

	/**
	 * Quotes a font-family value for valid CSS output.
	 *
	 * @param string $font_family
	 *
	 * @return string
	 */
	public static function format_font_family( $font_family ) {
		$font_family = trim( (string) $font_family );

		if ( '' === $font_family ) {
			return $font_family;
		}

		// A font stack ("system-ui, sans-serif") or a variable is already valid CSS. A single family name never has a comma.
		if ( false !== strpos( $font_family, ',' ) || 0 === strpos( $font_family, 'var(' ) ) {
			return $font_family;
		}

		$first = $font_family[0];
		$last  = substr( $font_family, -1 );

		if ( ( '"' === $first && '"' === $last ) || ( "'" === $first && "'" === $last ) ) {
			return $font_family;
		}

		// Generic families and CSS-wide keywords stay unquoted: quoting turns them into family names.
		// CSS keywords are case-insensitive; the original spelling is preserved.
		static $unquoted_keywords = null;

		if ( null === $unquoted_keywords ) {
			$unquoted_keywords = [
				'serif',
				'sans-serif',
				'cursive',
				'fantasy',
				'monospace',
				'system-ui',
				'ui-serif',
				'ui-sans-serif',
				'ui-monospace',
				'ui-rounded',
				'emoji',
				'math',
				'fangsong',
				'inherit',
				'initial',
				'unset',
				'revert',
				'revert-layer',
			];
		}

		if ( in_array( strtolower( $font_family ), $unquoted_keywords, true ) ) {
			return $font_family;
		}

		return '"' . str_replace( '"', '\\"', $font_family ) . '"';
	}

	/**
	 * Compiles border radius config to valid CSS
	 *
	 * @param array<string, string> $border_radius_config
	 *
	 * @return string
	 */
	public static function compile_border_radius( $border_radius_config ) {
		$css = '';

		if ( is_array( $border_radius_config ) ) {
			$border_top_left_radius     = ! empty( $border_radius_config['border-top-left-radius'] ) ? $border_radius_config['border-top-left-radius'] : 0;
			$border_top_right_radius    = ! empty( $border_radius_config['border-top-right-radius'] ) ? $border_radius_config['border-top-right-radius'] : 0;
			$border_bottom_right_radius = ! empty( $border_radius_config['border-bottom-right-radius'] ) ? $border_radius_config['border-bottom-right-radius'] : 0;
			$border_bottom_left_radius  = ! empty( $border_radius_config['border-bottom-left-radius'] ) ? $border_radius_config['border-bottom-left-radius'] : 0;

			$borders_array = [ $border_top_left_radius, $border_top_right_radius, $border_bottom_right_radius, $border_bottom_left_radius ];
			$equal_borders = count( array_unique( $borders_array ) ) === 1;

			if ( $equal_borders ) {
				$css .= sprintf( 'border-radius: %s;', $border_top_left_radius );
			} else {
				$css .= sprintf( 'border-radius: %s %s %s %s;', $border_top_left_radius, $border_top_right_radius, $border_bottom_right_radius, $border_bottom_left_radius );
			}
		}

		return $css;
	}
}
