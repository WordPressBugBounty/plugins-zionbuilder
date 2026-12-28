<?php

namespace ZionBuilder\Elements;

use ZionBuilder\Utils;
use ZionBuilder\FileSystem;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class Masks
 *
 * @package ZionBuilder\Elements
 */
class Masks {
	final protected function __construct() {
	}
	/**
	 * Holds a list of masks
	 */
	public static function get_shapes() {
		$shapes = [
			'bottom-free-mask_01' => [
				'url'  => Utils::get_file_url( 'assets/masks/bottom-free-mask_01.svg' ),
				'path' => Utils::get_file_path( 'assets/masks/bottom-free-mask_01.svg' ),
			],
			'bottom-free-mask_02' => [
				'url'  => Utils::get_file_url( 'assets/masks/bottom-free-mask_02.svg' ),
				'path' => Utils::get_file_path( 'assets/masks/bottom-free-mask_02.svg' ),
			],
			'bottom-free-mask_03' => [
				'url'  => Utils::get_file_url( 'assets/masks/bottom-free-mask_03.svg' ),
				'path' => Utils::get_file_path( 'assets/masks/bottom-free-mask_03.svg' ),
			],
			'bottom-free-mask_04' => [
				'url'  => Utils::get_file_url( 'assets/masks/bottom-free-mask_04.svg' ),
				'path' => Utils::get_file_path( 'assets/masks/bottom-free-mask_04.svg' ),
			],
			'bottom-free-mask_05' => [
				'url'  => Utils::get_file_url( 'assets/masks/bottom-free-mask_05.svg' ),
				'path' => Utils::get_file_path( 'assets/masks/bottom-free-mask_05.svg' ),
			],
			'bottom-free-mask_06' => [
				'url'  => Utils::get_file_url( 'assets/masks/bottom-free-mask_06.svg' ),
				'path' => Utils::get_file_path( 'assets/masks/bottom-free-mask_06.svg' ),
			],
		];
		return apply_filters( 'zionbuilder/masks', $shapes );
	}
	/*
	 * Returns ruleset for svg
	 */
	public static function get_kses_extended_ruleset() {
		$kses_defaults = wp_kses_allowed_html( 'post' );

		$svg_args = [
			'svg'   => [
				'class'               => true,
				'aria-hidden'         => true,
				'aria-labelledby'     => true,
				'role'                => true,
				'xmlns'               => true,
				'width'               => true,
				'height'              => true,
				'viewbox'             => true, // <= Must be lower case!
				'style'               => true,
				'preserveaspectratio' => true,
			],
			'g'     => [ 'fill' => true ],
			'title' => [ 'title' => true ],
			'path'  => [
				'd'            => true,
				'fill'         => true,
				'fill-opacity' => true,
			],
		];
		return array_merge( $kses_defaults, $svg_args );
	}

	/**
	 * Checks whether the saved masks value uses the legacy top/bottom object.
	 *
	 * @param array $masks
	 *
	 * @return boolean
	 */
	public static function is_legacy_masks( $masks ) {
		if ( ! is_array( $masks ) ) {
			return false;
		}

		foreach ( [ 'top', 'bottom' ] as $position ) {
			if ( ! isset( $masks[ $position ] ) || ! is_array( $masks[ $position ] ) ) {
				continue;
			}

			$config = $masks[ $position ];

			if ( ! empty( $config['shape'] ) && ! isset( $config['uid'] ) && ! isset( $config['position'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Normalizes saved mask options into an array of divider items.
	 *
	 * Converts the legacy `{ top, bottom }` object into the item list used by
	 * render and CSS generation. Existing arrays are returned as-is.
	 *
	 * @param mixed $masks The mask options saved for the element.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function normalize_masks( $masks ) {
		if ( empty( $masks ) || ! is_array( $masks ) ) {
			return [];
		}

		if ( ! self::is_legacy_masks( $masks ) ) {
			$items = [];

			foreach ( $masks as $index => $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}

				if ( empty( $item['uid'] ) ) {
					$item['uid'] = 'sd_item_' . $index;
				}

				$items[] = $item;
			}

			return $items;
		}

		$items = [];

		foreach ( [ 'top', 'bottom' ] as $position ) {
			if ( empty( $masks[ $position ] ) || ! is_array( $masks[ $position ] ) ) {
				continue;
			}

			$config = $masks[ $position ];

			if ( empty( $config['shape'] ) ) {
				continue;
			}

			$items[] = [
				'uid'      => 'sd_legacy_' . $position,
				'shape'    => $config['shape'],
				'position' => $position,
				'layer'    => 'back',
				'width'    => [
					'default' => '100%',
				],
				'height'   => isset( $config['height'] ) ? $config['height'] : null,
				'color'    => isset( $config['color'] ) ? $config['color'] : '',
				'flipX'    => ! empty( $config['flip'] ),
				'flipY'    => false,
				'rotate'   => 0,
				'opacity'  => 100,
			];
		}

		return $items;
	}

	/**
	 * Returns a sanitized position value.
	 *
	 * @param mixed $position
	 *
	 * @return string
	 */
	public static function get_mask_position( $position ) {
		$allowed = [ 'top', 'bottom', 'left', 'right' ];

		if ( is_string( $position ) && in_array( $position, $allowed, true ) ) {
			return $position;
		}

		return 'bottom';
	}

	/**
	 * Returns a sanitized layer value.
	 *
	 * @param mixed $layer
	 *
	 * @return string
	 */
	public static function get_mask_layer( $layer ) {
		$allowed = [ 'back', 'front' ];

		if ( is_string( $layer ) && in_array( $layer, $allowed, true ) ) {
			return $layer;
		}

		return 'back';
	}

	/**
	 * Returns the SVG transform for a mask item.
	 *
	 * @param array<string, mixed> $item
	 *
	 * @return string
	 */
	public static function get_svg_transform( $item ) {
		$position    = self::get_mask_position( isset( $item['position'] ) ? $item['position'] : 'bottom' );
		$rotations   = [
			'top'    => 180,
			'bottom' => 0,
			'left'   => 90,
			'right'  => -90,
		];
		$base_rotate = isset( $rotations[ $position ] ) ? $rotations[ $position ] : 0;
		$flip_x      = ! empty( $item['flipX'] ) || ! empty( $item['flip'] );
		$flip_y      = ! empty( $item['flipY'] );
		$scale_x     = $flip_x ? -1 : 1;
		$scale_y     = $flip_y ? -1 : 1;
		$parts       = [];

		if ( 0 !== $base_rotate ) {
			$parts[] = sprintf( 'rotate(%sdeg)', $base_rotate );
		}

		if ( 1 !== $scale_x || 1 !== $scale_y ) {
			$parts[] = sprintf( 'scale(%s, %s)', $scale_x, $scale_y );
		}

		return empty( $parts ) ? 'none' : implode( ' ', $parts );
	}

	/**
	 * Returns a CSS length value from a responsive option.
	 *
	 * @param mixed  $value
	 * @param string $fallback
	 *
	 * @return string
	 */
	public static function get_css_length( $value, $fallback = '0px' ) {
		$normalized = self::normalize_responsive_value( $value );

		if ( empty( $normalized ) || ! is_array( $normalized ) ) {
			return $fallback;
		}

		$raw = isset( $normalized['default'] ) ? $normalized['default'] : reset( $normalized );

		if ( '' === $raw || null === $raw || false === $raw || 'auto' === $raw ) {
			return $fallback;
		}

		if ( is_numeric( $raw ) ) {
			return $raw . 'px';
		}

		return (string) $raw;
	}

	/**
	 * Returns the wrapper transform for a mask item.
	 *
	 * @param array<string, mixed> $item
	 *
	 * @return string
	 */
	public static function get_wrapper_transform( $item ) {
		$offset_x = self::get_css_length( isset( $item['offsetX'] ) ? $item['offsetX'] : null );
		$offset_y = self::get_css_length( isset( $item['offsetY'] ) ? $item['offsetY'] : null );
		$rotate   = isset( $item['rotate'] ) ? (float) $item['rotate'] : 0;

		return sprintf(
			'translate(var(--zb-mask-x, %s), var(--zb-mask-y, %s)) rotate(var(--zb-mask-r, %sdeg))',
			$offset_x,
			$offset_y,
			$rotate
		);
	}

	/**
	 * Normalizes a responsive option value into a device map.
	 *
	 * @param mixed $value
	 *
	 * @return array<string, mixed>|null
	 */
	public static function normalize_responsive_value( $value ) {
		if ( null === $value || '' === $value || false === $value ) {
			return null;
		}

		if ( is_array( $value ) ) {
			return empty( $value ) ? null : $value;
		}

		return [
			'default' => $value,
		];
	}

	/**
	 * Returns CSS rules for a single mask item.
	 *
	 * @param array<string, mixed> $item
	 *
	 * @return array<int, array{css_property: string, value: array<string, mixed>}>
	 */
	public static function get_mask_css_rules( $item ) {
		$rules = [];

		$width = self::normalize_responsive_value( isset( $item['width'] ) ? $item['width'] : null );
		if ( ! empty( $width ) ) {
			$rules[] = [
				'css_property' => 'width',
				'value'        => $width,
			];
		}

		$height = self::normalize_responsive_value( isset( $item['height'] ) ? $item['height'] : null );
		if ( ! empty( $height ) ) {
			$rules[] = [
				'css_property' => 'height',
				'value'        => $height,
			];
		}

		$offset_x = self::normalize_responsive_value( isset( $item['offsetX'] ) ? $item['offsetX'] : null );
		if ( self::has_visible_responsive_value( $offset_x, true ) ) {
			$rules[] = [
				'css_property' => '--zb-mask-x',
				'value'        => $offset_x,
			];
		}

		$offset_y = self::normalize_responsive_value( isset( $item['offsetY'] ) ? $item['offsetY'] : null );
		if ( self::has_visible_responsive_value( $offset_y, true ) ) {
			$rules[] = [
				'css_property' => '--zb-mask-y',
				'value'        => $offset_y,
			];
		}

		$rotate = isset( $item['rotate'] ) ? (float) $item['rotate'] : 0;
		if ( $rotate ) {
			$rules[] = [
				'css_property' => '--zb-mask-r',
				'value'        => [
					'default' => sprintf( '%sdeg', $rotate ),
				],
			];
		}

		if ( isset( $item['opacity'] ) && '' !== $item['opacity'] && null !== $item['opacity'] && (float) $item['opacity'] !== 100.0 ) {
			$rules[] = [
				'css_property' => 'opacity',
				'value'        => [
					'default' => (string) ( (float) $item['opacity'] / 100 ),
				],
			];
		}

		return $rules;
	}

	/**
	 * Checks whether a responsive value has a visible CSS value.
	 *
	 * @param array<string, mixed>|null $value
	 * @param boolean                   $ignore_zero
	 *
	 * @return boolean
	 */
	private static function has_visible_responsive_value( $value, $ignore_zero = false ) {
		if ( empty( $value ) || ! is_array( $value ) ) {
			return false;
		}

		foreach ( $value as $entry ) {
			if ( '' === $entry || null === $entry ) {
				continue;
			}

			if ( $ignore_zero && ( 0 === $entry || '0' === $entry || '0px' === $entry ) ) {
				continue;
			}

			return true;
		}

		return false;
	}

	/*
	 * Returns mask markup
	 *
	 * @param mixed $masks The mask options saved for the element
	 *
	 * @return void
	 */
	public static function render_masks( $masks ) {
		$items = self::normalize_masks( $masks );

		foreach ( $items as $item ) {
			if ( empty( $item['shape'] ) ) {
				continue;
			}

			$uid           = isset( $item['uid'] ) ? $item['uid'] : '';
			$position      = self::get_mask_position( isset( $item['position'] ) ? $item['position'] : 'bottom' );
			$layer         = self::get_mask_layer( isset( $item['layer'] ) ? $item['layer'] : 'back' );
			$shape_path    = $item['shape'];
			$style_parts   = [];
			$svg_transform = self::get_svg_transform( $item );

			if ( ! empty( $item['color'] ) ) {
				$style_parts[] = sprintf( 'color: %s;', $item['color'] );
			}

			if ( $svg_transform ) {
				$style_parts[] = sprintf( '--zb-mask-svg-transform: %s;', $svg_transform );
			}

			$style_parts[] = sprintf( 'transform: %s;', self::get_wrapper_transform( $item ) );

			$classes = [
				'zb-mask',
				'zb-mask--' . sanitize_html_class( $uid ),
				'zb-mask-pos--' . sanitize_html_class( $position ),
				'zb-mask-layer--' . sanitize_html_class( $layer ),
			];
			?>
			<span class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
				<?php
				// The transform is always added, so there is always a style
				printf( 'style="%s"', esc_attr( implode( ' ', $style_parts ) ) );
				?>
			>
			<?php
				self::get_mask( $shape_path );
			?>
			</span>
			<?php
		}
	}

	/*
	 * Returns string from shape id
	 *
	 * @param string $shape_id The shape id for which the attributes will be retrieved
	 *
	 * @return void
	 */
	public static function get_mask( $shape_id ) {
		// bail if we do not have any attributes
		if ( empty( $shape_id ) ) {
			return;
		}
		$all_shapes = self::get_shapes();

		// Old system where the shape was saved with url
		if ( strrpos( $shape_id, '.svg' ) ) {
			echo wp_kses( FileSystem::get_file_system()->get_contents( $shape_id ), self::get_kses_extended_ruleset() );
		} else {
			$shape_config = $all_shapes[$shape_id];

			if ( isset( $shape_config['path'] ) ) {
				echo wp_kses( FileSystem::get_file_system()->get_contents( $shape_config['path'] ), self::get_kses_extended_ruleset() );
			}
		}
	}
}
