<?php

namespace ZionBuilder\DynamicContent;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class BaseField
 *
 * Base class for all dynamic data fields (sources). Extend it and register the
 * field on the `zionbuilder/dynamic_content_manager/register_fields` action.
 *
 * @package ZionBuilder\DynamicContent
 */
abstract class BaseField {
	const CATEGORY_HIDDEN = 'CATEGORY_HIDDEN';
	const CATEGORY_TEXT   = 'TEXT';
	const CATEGORY_LINK   = 'LINK';
	const CATEGORY_IMAGE  = 'IMAGE';

	// Groups
	const GROUP_POST    = 'GROUP_POST';
	const GROUP_ARCHIVE = 'GROUP_ARCHIVE';

	/**
	 * Get Id
	 *
	 * Returns the field id
	 *
	 * @throws \Exception
	 *
	 * @return string
	 */
	public function get_id() {
		throw new \Exception( 'get_id() must be implemented in child class of BaseField' );
	}

	/**
	 * Get name
	 *
	 * Returns the field name shown in the editor
	 *
	 * @return string
	 */
	public function get_name() {
		return $this->get_id();
	}

	/**
	 * Render the dynamic field's value
	 *
	 * @param mixed $options
	 *
	 * @throws \Exception
	 *
	 * @return void
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Child classes use the options
	public function render( $options ) {
		throw new \Exception( 'render() must be implemented in child class of BaseField' );
	}

	/**
	 * Retrieve the content
	 *
	 * @param mixed $options
	 *
	 * @throws \Exception
	 *
	 * @return mixed
	 */
	public function get_content( $options ) {
		ob_start();
		$this->render( $options );
		return ob_get_clean();
	}

	/**
	 * Will load the field only if it passes the check
	 *
	 * @return boolean
	 */
	public function can_load() {
		return true;
	}

	/**
	 * Get Data
	 *
	 * Will return the field data for live fields. The data will be loaded on Editor screen
	 *
	 * @return mixed
	 */
	public function get_data() {
		return false;
	}

	/**
	 * Get Category
	 *
	 * Will return the field category
	 *
	 * @return string|string[]
	 */
	abstract public function get_category();

	/**
	 * Get Group
	 *
	 * Will return the field group
	 *
	 * @return string|false
	 */
	abstract public function get_group();

	/**
	 * Get options
	 *
	 * Will return the list of options for this field
	 *
	 * @return array The list of options for this field
	 */
	public function get_options() {
		return [];
	}
}
