<?php

namespace ZionBuilder\SiteSetup;

use ZionBuilder\Variables;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Site branding colors live in a "Site" variables collection so the editor and PRO skins share them.
 */
class SiteColors {
	const COLLECTION_ID = 'zb_site_colors';

	const CONTAINER_WIDTH_DEFAULT = '1140px';

	/**
	 * Variable id key => [ name, css custom property ]
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	const COLOR_VARIABLES = [
		'primary'    => [ 'Primary', '--zb-site-primary' ],
		'text'       => [ 'Text', '--zb-site-text' ],
		'heading'    => [ 'Heading', '--zb-site-heading' ],
		'background' => [ 'Background', '--zb-site-background' ],
		'muted'      => [ 'Muted', '--zb-site-muted' ],
		'border'     => [ 'Border', '--zb-site-border' ],
	];

	/**
	 * Returns the current primary color from the site variables, if set
	 *
	 * @return string
	 */
	public static function get_primary_color() {
		foreach ( Variables::get_data()['collections'] as $collection ) {
			if ( self::COLLECTION_ID !== $collection['id'] ) {
				continue;
			}

			foreach ( $collection['variables'] as $variable ) {
				if ( self::get_variable_id( 'primary' ) === $variable['id'] ) {
					return $variable['value'];
				}
			}
		}

		return '';
	}

	/**
	 * Saves the primary color variable. Other site colors are not touched.
	 *
	 * @param string $color Hex color
	 *
	 * @return true|\WP_Error
	 */
	public static function set_primary_color( $color ) {
		$sanitized_color = sanitize_hex_color( $color );

		if ( ! $sanitized_color ) {
			return new \WP_Error( 'invalid_color', esc_html__( 'The primary color must be a hex color.', 'zionbuilder' ), [ 'status' => 400 ] );
		}

		Variables::save_data( self::merge_colors_into_variables( Variables::get_data(), [ 'primary' => $sanitized_color ] ) );

		return true;
	}

	/**
	 * Returns the current container width from the site variables, if set
	 *
	 * @return string
	 */
	public static function get_container_width() {
		foreach ( Variables::get_data()['collections'] as $collection ) {
			if ( self::COLLECTION_ID !== $collection['id'] ) {
				continue;
			}

			foreach ( $collection['variables'] as $variable ) {
				if ( self::get_variable_id( 'container_width' ) === $variable['id'] ) {
					return (string) $variable['value'];
				}
			}
		}

		return '';
	}

	/**
	 * Adds the container width size variable when the Site collection has none yet.
	 *
	 * An existing value is always kept: the user may have changed it in the editor.
	 *
	 * @param array  $data  Variables data.
	 * @param string $value Width to use when creating the variable (a CSS dimension).
	 *
	 * @return array
	 */
	public static function ensure_container_width_variable( $data, $value = self::CONTAINER_WIDTH_DEFAULT ) {
		$value = is_string( $value ) && 1 === preg_match( '/^\d+(?:\.\d+)?(?:px|rem|em|vw|%)$/', trim( $value ) ) ? trim( $value ) : self::CONTAINER_WIDTH_DEFAULT;

		$collection_index = self::collection_index( $data );

		if ( ! isset( $data['collections'][ $collection_index ]['types'] ) || ! is_array( $data['collections'][ $collection_index ]['types'] ) ) {
			$data['collections'][ $collection_index ]['types'] = [];
		}

		if ( ! in_array( 'size', $data['collections'][ $collection_index ]['types'], true ) ) {
			$data['collections'][ $collection_index ]['types'][] = 'size';
		}

		foreach ( $data['collections'][ $collection_index ]['variables'] as $variable ) {
			if ( self::get_variable_id( 'container_width' ) === $variable['id'] ) {
				return $data;
			}
		}

		$data['collections'][ $collection_index ]['variables'][] = [
			'id'              => self::get_variable_id( 'container_width' ),
			'name'            => 'Container width',
			'custom_css_name' => '--zb-site-container-width',
			'type'            => 'size',
			'folder_id'       => null,
			'value'           => $value,
		];

		return $data;
	}

	/**
	 * Returns the index of the Site collection, creating it when missing
	 *
	 * @param array $data Variables data.
	 *
	 * @return int
	 */
	private static function collection_index( &$data ) {
		foreach ( $data['collections'] as $index => $collection ) {
			if ( self::COLLECTION_ID === $collection['id'] ) {
				return $index;
			}
		}

		$data['collections'][] = [
			'id'        => self::COLLECTION_ID,
			'name'      => 'Site',
			'icon'      => 'palette',
			'types'     => [ 'color' ],
			'modes'     => [],
			'folders'   => [],
			'variables' => [],
		];

		return count( $data['collections'] ) - 1;
	}

	/**
	 * Adds or updates the "Site" collection with the given colors.
	 * Variables the user created in the collection, and colors not passed, are kept.
	 *
	 * @param array                 $data
	 * @param array<string, string> $colors Color key => value
	 *
	 * @return array
	 */
	public static function merge_colors_into_variables( $data, $colors ) {
		$collection_index = self::collection_index( $data );
		$variables        = $data['collections'][ $collection_index ]['variables'];

		foreach ( self::COLOR_VARIABLES as $key => $config ) {
			if ( ! isset( $colors[ $key ] ) ) {
				continue;
			}

			$variable_id = self::get_variable_id( $key );
			$found       = false;

			foreach ( $variables as $index => $variable ) {
				if ( $variable['id'] === $variable_id ) {
					$variables[ $index ]['value'] = $colors[ $key ];
					$found                        = true;
					break;
				}
			}

			if ( ! $found ) {
				$variables[] = [
					'id'              => $variable_id,
					'name'            => $config[0],
					'custom_css_name' => $config[1],
					'type'            => 'color',
					'folder_id'       => null,
					'value'           => $colors[ $key ],
				];
			}
		}

		$data['collections'][ $collection_index ]['variables'] = $variables;

		return $data;
	}

	/**
	 * @param string $key
	 *
	 * @return string
	 */
	public static function get_variable_id( $key ) {
		return 'zb_site_' . $key;
	}
}
