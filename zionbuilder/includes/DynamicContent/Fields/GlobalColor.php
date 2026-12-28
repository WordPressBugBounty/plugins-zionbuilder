<?php

namespace ZionBuilder\DynamicContent\Fields;

use ZionBuilder\DynamicContent\BaseField;
use ZionBuilder\Settings;
use ZionBuilder\Variables;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class GlobalColor
 *
 * Will return a global color (color variable) from the saved options
 *
 * @package ZionBuilder\DynamicContent\Fields
 */
class GlobalColor extends BaseField {
	public function get_category() {
		return self::CATEGORY_HIDDEN;
	}

	public function get_group() {
		return false;
	}

	public function get_id() {
		return 'global-color';
	}

	public function get_name() {
		return esc_html__( 'Global Color', 'zionbuilder' );
	}

	public function get_content( $config ) {
		if ( empty( $config['color_id'] ) ) {
			return '';
		}

		// Colors are stored as variables now. Legacy tags keep resolving by their color id.
		// Return the CSS reference, not the value, so cached page CSS follows later value changes.
		$variable_color = Variables::get_color_css_value( $config['color_id'] );

		if ( null !== $variable_color ) {
			return $variable_color;
		}

		$global_colors   = Settings::get_global_colors();
		$color_to_return = '';

		if ( is_array( $global_colors ) ) {
			foreach ( $global_colors as $value ) {
				if ( isset( $value['id'] ) && $value['id'] === $config['color_id'] ) {
					$color_to_return = $value['color'];

					break;
				}
			}
		}

		return $color_to_return;
	}

	/**
	 * Return the data for this field used in preview/editor
	 */
	public function get_data() {
		return Settings::get_global_colors();
	}
}
