<?php

namespace ZionBuilder\DynamicContent\Fields;

use ZionBuilder\DynamicContent\BaseField;
use ZionBuilder\Variables;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class GlobalGradient
 *
 * Will return a global gradient from the saved options
 *
 * @package ZionBuilder\DynamicContent\Fields
 */
class GlobalGradient extends BaseField {
	public function get_category() {
		return self::CATEGORY_HIDDEN;
	}

	public function get_group() {
		return false;
	}

	public function get_id() {
		return 'global-gradient';
	}

	public function get_name() {
		return esc_html__( 'Global Gradient', 'zionbuilder' );
	}

	public function get_content( $config ) {
		if ( empty( $config['gradient_id'] ) ) {
			return '';
		}

		// Gradients are gradient variables. Saved references keep the variable id.
		$data = Variables::get_data();

		foreach ( $data['collections'] as $collection ) {
			foreach ( $collection['variables'] as $variable ) {
				if ( isset( $variable['id'] ) && $variable['id'] === $config['gradient_id'] && 'gradient' === $variable['type'] ) {
					return isset( $variable['config'] ) && is_array( $variable['config'] ) ? $variable['config'] : '';
				}
			}
		}

		return '';
	}
}
