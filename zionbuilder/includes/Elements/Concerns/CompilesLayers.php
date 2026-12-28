<?php

namespace ZionBuilder\Elements\Concerns;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * CompilesLayers trait
 *
 * Compilers for layered style values (background, filter, transition and box-shadow layers) into CSS.
 *
 * @package ZionBuilder
 */
trait CompilesLayers {
	/**
	 * Returns true if a style value is set
	 *
	 * @param mixed $value
	 *
	 * @return bool
	 */
	private static function has_style_value( $value ) {
		return $value !== null && $value !== '';
	}

	/**
	 * Returns a value that can be used in a background list (initial and inherit are not allowed there)
	 *
	 * @param mixed $value
	 *
	 * @return string|null
	 */
	private static function get_background_list_value( $value ) {
		if ( ! is_string( $value ) || $value === '' || $value === 'initial' || $value === 'inherit' ) {
			return null;
		}

		return $value;
	}

	/**
	 * Returns the background-image value of a layer
	 *
	 * @param array<string, mixed> $layer
	 *
	 * @return string|null
	 */
	private static function get_background_layer_image( $layer ) {
		$type = isset( $layer['type'] ) ? $layer['type'] : '';

		if ( $type === 'color' ) {
			$color = isset( $layer['background-color'] ) ? $layer['background-color'] : null;
			return is_string( $color ) && $color !== '' ? sprintf( 'linear-gradient(%1$s, %1$s)', $color ) : null;
		}

		if ( $type === 'gradient' ) {
			$value = isset( $layer['background-gradient'] ) ? $layer['background-gradient'] : null;

			// A gradient variable is referenced by its token, which resolves to the variable's css value
			if ( is_string( $value ) ) {
				return $value !== '' ? $value : null;
			}

			$gradient = self::compile_gradient( $value );
			return $gradient !== '' ? $gradient : null;
		}

		if ( $type === 'image' ) {
			$image = isset( $layer['background-image'] ) ? $layer['background-image'] : null;

			if ( ! is_string( $image ) || $image === '' ) {
				return null;
			}

			// An image variable is referenced by its token, which resolves to the variable's css value
			if ( preg_match( '/^var\(--zb-var-[A-Za-z0-9_-]+\)$/', trim( $image ) ) ) {
				return trim( $image );
			}

			return sprintf( 'url(%s)', $image );
		}

		return null;
	}

	/**
	 * Returns the background list values (position, size, ...) of an image or gradient layer
	 *
	 * @param array<string, mixed> $layer
	 *
	 * @return array<string, string|null>
	 */
	private static function get_background_layer_properties( $layer ) {
		$position_x = isset( $layer['background-position-x'] ) ? $layer['background-position-x'] : null;
		$position_y = isset( $layer['background-position-y'] ) ? $layer['background-position-y'] : null;
		$position   = null;

		if ( self::has_style_value( $position_x ) || self::has_style_value( $position_y ) ) {
			$position = sprintf(
				'%s %s',
				self::has_style_value( $position_x ) ? $position_x : '50%',
				self::has_style_value( $position_y ) ? $position_y : '50%'
			);
		}

		$size = self::get_background_list_value( isset( $layer['background-size'] ) ? $layer['background-size'] : null );
		if ( isset( $layer['background-size'] ) && $layer['background-size'] === 'custom' ) {
			$units  = isset( $layer['background-size-units'] ) && is_array( $layer['background-size-units'] ) ? $layer['background-size-units'] : [];
			$size_x = isset( $units['x'] ) ? $units['x'] : null;
			$size_y = isset( $units['y'] ) ? $units['y'] : null;
			$size   = null;

			if ( self::has_style_value( $size_x ) || self::has_style_value( $size_y ) ) {
				$size = sprintf(
					'%s %s',
					self::has_style_value( $size_x ) ? $size_x : 'auto',
					self::has_style_value( $size_y ) ? $size_y : 'auto'
				);
			}
		}

		$properties = [
			'background-position' => $position,
			'background-size'     => $size,
		];

		foreach ( [ 'background-repeat', 'background-attachment', 'background-blend-mode', 'background-clip' ] as $property ) {
			$properties[ $property ] = self::get_background_list_value( isset( $layer[ $property ] ) ? $layer[ $property ] : null );
		}

		return $properties;
	}

	/**
	 * Compiles the background layers (top layer first) to CSS
	 *
	 * Must stay in sync with compileBackgroundLayers() in src/editor/utils/backgroundLayers.ts
	 *
	 * @param mixed $layers
	 *
	 * @return string
	 */
	public static function compile_background_layers( $layers ) {
		if ( ! is_array( $layers ) ) {
			return '';
		}

		$visible_layers = [];
		foreach ( $layers as $layer ) {
			// Video layers are rendered as a separate background element, they are not CSS background layers
			if ( is_array( $layer ) && empty( $layer['hidden'] ) && ( ! isset( $layer['type'] ) || $layer['type'] !== 'video' ) ) {
				$visible_layers[] = $layer;
			}
		}

		$css        = '';
		$last_layer = end( $visible_layers );

		// The bottom color layer is printed as background-color
		if ( is_array( $last_layer ) && isset( $last_layer['type'] ) && $last_layer['type'] === 'color' ) {
			array_pop( $visible_layers );

			if ( isset( $last_layer['background-color'] ) && self::has_style_value( $last_layer['background-color'] ) ) {
				$css .= sprintf( 'background-color: %s;', $last_layer['background-color'] );
			}
		}

		$images = [];
		$lists  = array_fill_keys( array_keys( self::BACKGROUND_LIST_DEFAULTS ), [] );

		foreach ( $visible_layers as $layer ) {
			$image = self::get_background_layer_image( $layer );

			if ( $image === null ) {
				continue;
			}

			$images[] = $image;

			// Colors above the bottom layer are flat gradients that fill the element, they don't use these settings
			$properties = $layer['type'] === 'color' ? [] : self::get_background_layer_properties( $layer );

			foreach ( array_keys( $lists ) as $property ) {
				$lists[ $property ][] = isset( $properties[ $property ] ) ? $properties[ $property ] : null;
			}
		}

		if ( empty( $images ) ) {
			return $css;
		}

		$css .= sprintf( 'background-image: %s;', implode( ', ', $images ) );

		foreach ( $lists as $property => $values ) {
			if ( count( array_filter( $values, 'is_string' ) ) === 0 ) {
				continue;
			}

			$default = self::BACKGROUND_LIST_DEFAULTS[ $property ];
			$values  = array_map(
				function ( $value ) use ( $default ) {
					return $value === null ? $default : $value;
				},
				$values
			);

			$css .= sprintf( '%s: %s;', $property, implode( ', ', $values ) );
		}

		return $css;
	}

	/**
	 * Compiles the filter layers (first filter first) to CSS
	 *
	 * Must stay in sync with compileFilterLayers() in src/editor/utils/filterLayers.ts
	 *
	 * @param mixed $layers
	 *
	 * @return string
	 */
	public static function compile_filter_layers( $layers ) {
		if ( ! is_array( $layers ) ) {
			return '';
		}

		$filters = [];

		foreach ( $layers as $layer ) {
			if ( ! is_array( $layer ) || ! empty( $layer['hidden'] ) || ! isset( $layer['type'], $layer['value'] ) ) {
				continue;
			}

			if ( ! in_array( $layer['type'], self::FILTER_TYPES, true ) || ! is_numeric( $layer['value'] ) ) {
				continue;
			}

			$unit      = isset( self::FILTER_UNITS[ $layer['type'] ] ) ? self::FILTER_UNITS[ $layer['type'] ] : '%';
			$filters[] = sprintf( '%s(%s%s)', $layer['type'], $layer['value'], $unit );
		}

		return implode( ' ', $filters );
	}

	/**
	 * Compiles the transition layers to the transition value
	 *
	 * Must stay in sync with compileTransitionLayers() in src/editor/utils/transitionLayers.ts
	 *
	 * @param mixed $layers
	 *
	 * @return string
	 */
	public static function compile_transition_layers( $layers ) {
		if ( ! is_array( $layers ) ) {
			return '';
		}

		$transitions = [];

		foreach ( $layers as $layer ) {
			if ( ! is_array( $layer ) || ! empty( $layer['hidden'] ) ) {
				continue;
			}

			// A transition without a duration does nothing
			$duration = self::get_transition_ms( isset( $layer['duration'] ) ? $layer['duration'] : null );

			if ( $duration === null ) {
				continue;
			}

			$property = isset( $layer['property'] ) && $layer['property'] !== '' ? $layer['property'] : 'all';
			$timing   = isset( $layer['timing-function'] ) && $layer['timing-function'] !== '' ? $layer['timing-function'] : 'ease';
			$delay    = self::get_transition_ms( isset( $layer['delay'] ) ? $layer['delay'] : null );

			$transitions[] = sprintf( '%s %sms %s', $property, $duration, $timing ) . ( $delay === null ? '' : sprintf( ' %sms', $delay ) );
		}

		return implode( ', ', $transitions );
	}

	/**
	 * Returns a number of ms that is not 0, or null
	 *
	 * @param mixed $value
	 *
	 * @return int|float|null
	 */
	private static function get_transition_ms( $value ) {
		if ( is_string( $value ) ) {
			$value = trim( $value );
		}

		if ( ! is_numeric( $value ) || (float) $value === 0.0 ) {
			return null;
		}

		return $value + 0;
	}

	/**
	 * Compiles the box shadow layers (top shadow first) to the box-shadow value
	 *
	 * Must stay in sync with compileBoxShadowLayers() in src/editor/utils/boxShadowLayers.ts
	 *
	 * @param mixed $layers
	 *
	 * @return string
	 */
	public static function compile_box_shadow_layers( $layers ) {
		if ( ! is_array( $layers ) ) {
			return '';
		}

		$shadows = [];

		foreach ( $layers as $layer ) {
			if ( ! is_array( $layer ) || ! empty( $layer['hidden'] ) ) {
				continue;
			}

			$shadow = self::compile_shadow_layer( $layer );

			if ( $shadow !== '' ) {
				$shadows[] = $shadow;
			}
		}

		return implode( ', ', $shadows );
	}

	/**
	 * Compiles one shadow layer. Values are used like compileShadow() in JS uses them (empty values are skipped)
	 *
	 * @param array<string, mixed> $layer
	 *
	 * @return string
	 */
	private static function compile_shadow_layer( $layer ) {
		$values = [];

		foreach ( [ 'offset-x', 'offset-y', 'blur', 'spread', 'color', 'inset' ] as $key ) {
			$value          = isset( $layer[ $key ] ) ? $layer[ $key ] : null;
			$values[ $key ] = $value !== null && $value !== false && $value !== '' && $value !== 0 && $value !== 0.0 ? $value : null;
		}

		if ( count( array_filter( $values, 'is_null' ) ) === count( $values ) ) {
			return '';
		}

		$shadow_list = [
			$values['offset-x'] === null ? 0 : $values['offset-x'],
			$values['offset-y'] === null ? 0 : $values['offset-y'],
		];

		foreach ( [ 'blur', 'spread', 'color' ] as $key ) {
			if ( $values[ $key ] !== null ) {
				$shadow_list[] = $values[ $key ];
			}
		}

		if ( $values['inset'] !== null ) {
			$shadow_list[] = 'inset';
		}

		return implode( ' ', $shadow_list );
	}
}
