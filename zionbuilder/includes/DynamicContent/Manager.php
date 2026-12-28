<?php

namespace ZionBuilder\DynamicContent;

use ZionBuilder\DynamicContent\Fields\GlobalColor;
use ZionBuilder\DynamicContent\Fields\GlobalGradient;
use ZionBuilder\SavedContent;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class Manager
 *
 * Holds the dynamic data system: the field (source) registry, the field groups,
 * the `get_dynamic_data` API action and the parsing of `__dynamic_content__` values.
 *
 * Free registers the hidden global color and gradient fields used by variables.
 * Other plugins add their own sources on these actions:
 * - zionbuilder/dynamic_content_manager/register_field_groups
 * - zionbuilder/dynamic_content_manager/register_fields
 *
 * @package ZionBuilder\DynamicContent
 */
class Manager {
	/**
	 * Holds a reference to all registered fields
	 *
	 * @var array<string, BaseField>|null
	 */
	private $registered_fields = null;

	/**
	 * Holds a reference to all field groups
	 *
	 * @var array<string, array>
	 */
	private $registered_field_groups = [];

	/**
	 * Main class constructor
	 *
	 * @return void
	 */
	public function __construct() {
		// Applies the dynamic data to data models
		add_filter( 'zionbuilder/options/model_parse', [ $this, 'apply_dynamic_content' ], 10 );

		// Register dynamic data API request
		add_filter( 'zionbuilder/api/bulk_actions', [ $this, 'add_dynamic_data_to_bulk_actions' ] );
	}

	/**
	 * Register fields
	 *
	 * Will register the built-in fields, the field groups and the fields added by others
	 *
	 * @return void
	 */
	private function register_fields() {
		$this->registered_fields = [];

		// Register default fields
		$this->register_default_fields();
		$this->register_field_groups();

		/*
		 * Allow others to register their own fields
		 */
		do_action( 'zionbuilder/dynamic_content_manager/register_fields', $this );
	}

	/**
	 * Adds the get_dynamic_data action to the bulk actions API
	 *
	 * @param array $actions
	 *
	 * @return array
	 */
	public function add_dynamic_data_to_bulk_actions( $actions ) {
		$actions['get_dynamic_data'] = [ $this, 'get_field_content' ];

		return $actions;
	}

	/**
	 * Returns the content for a dynamic field
	 *
	 * @param array{type?: string, options?: array<string, mixed>} $field_config
	 *
	 * @return mixed
	 */
	public function get_field_content( $field_config ) {
		// Don't proceed if we do not have a field type
		if ( empty( $field_config['type'] ) ) {
			return '';
		}

		$field_instance = $this->get_field_by_id( $field_config['type'] );
		$field_options  = isset( $field_config['options'] ) ? $field_config['options'] : [];

		return $field_instance ? $field_instance->get_content( $field_options ) : '';
	}

	/**
	 * Register field groups
	 *
	 * Free has no visible fields, so it has no groups. Others add theirs on the action.
	 *
	 * @return void
	 */
	private function register_field_groups() {
		/*
		 * Allow others to register their own fields groups
		 */
		do_action( 'zionbuilder/dynamic_content_manager/register_field_groups', $this );
	}

	/**
	 * Register a field group
	 *
	 * @param array{id: string, name: string} $field_group_config
	 *
	 * @return $this
	 */
	public function register_field_group( $field_group_config ) {
		$this->registered_field_groups[ $field_group_config['id'] ] = $field_group_config;

		// Allow chaining
		return $this;
	}

	/**
	 * Unregister field group
	 *
	 * @param string $field_group_id The field group id that you want to unregister
	 *
	 * @return bool|\WP_Error
	 */
	public function unregister_field_group( $field_group_id ) {
		if ( ! isset( $this->registered_field_groups[ $field_group_id ] ) ) {
			/* translators: %s: The field group id */
			return new \WP_Error( 'field_not_found', sprintf( esc_html__( 'The %s field requested was not found.', 'zionbuilder' ), $field_group_id ) );
		}

		unset( $this->registered_field_groups[ $field_group_id ] );
		return true;
	}

	/**
	 * Get groups
	 *
	 * Returns the list of registered groups
	 *
	 * @return array<string, array>
	 */
	public function get_groups() {
		return $this->registered_field_groups;
	}

	/**
	 * Register default fields
	 *
	 * The hidden fields that resolve global colors and gradients (variables)
	 *
	 * @return void
	 */
	private function register_default_fields() {
		$this->register_field( new GlobalColor() );
		$this->register_field( new GlobalGradient() );
	}

	/**
	 * Register field
	 *
	 * Will register a dynamic content field
	 *
	 * @param BaseField $field_class
	 *
	 * @return $this
	 */
	public function register_field( BaseField $field_class ) {
		if ( $field_class->can_load() ) {
			$this->registered_fields[ $field_class->get_id() ] = $field_class;
		}

		// Allow chaining
		return $this;
	}

	/**
	 * Unregister field
	 *
	 * Will unregister a dynamic field
	 *
	 * @param string $field_id
	 *
	 * @return bool
	 */
	public function unregister_field( $field_id ) {
		if ( isset( $this->registered_fields[ $field_id ] ) ) {
			unset( $this->registered_fields[ $field_id ] );
			return true;
		}
		return false;
	}

	/**
	 * Get registered fields
	 *
	 * Returns the list of registered fields
	 * If the method was not called before, it will also register the fields
	 *
	 * @return array<string, BaseField>
	 */
	public function get_registered_fields() {
		if ( null === $this->registered_fields ) {
			$this->register_fields();
		}

		return $this->registered_fields;
	}

	/**
	 * Get fields for editor
	 *
	 * Will return a list of all fields to be used in editor mode
	 *
	 * @return array{fields: array, field_groups: array}
	 */
	public function get_fields_for_editor() {
		// This needs to be first so we can register categories directly from field registration
		$fields      = $this->get_registered_fields();
		$groups      = $this->get_groups();
		$fields_data = [];

		foreach ( $fields as $field_class ) {
			$fields_data[] = [
				'category' => $field_class->get_category(),
				'name'     => $field_class->get_name(),
				'group'    => $field_class->get_group(),
				'id'       => $field_class->get_id(),
				'options'  => $field_class->get_options(),
			];
		}

		return [
			'fields'       => $fields_data,
			'field_groups' => $groups,
		];
	}

	/**
	 * Get fields data
	 *
	 * Will return the data for all fields that don't require a server call to get the value
	 *
	 * @return array<string, mixed>
	 */
	public function get_fields_data() {
		$fields = $this->get_registered_fields();
		$data   = [];

		foreach ( $fields as $field_id => $field_class ) {
			$field_data = $field_class->get_data();
			if ( $field_data ) {
				$data[ $field_id ] = $field_data;
			}
		}

		return $data;
	}

	/**
	 * Get field by id
	 *
	 * Will return the field class by specifying the field id
	 *
	 * @param string $field_id
	 *
	 * @return BaseField|null
	 */
	public function get_field_by_id( $field_id ) {
		$fields = $this->get_registered_fields();
		return isset( $fields[ $field_id ] ) ? $fields[ $field_id ] : null;
	}

	/**
	 * Parses a data model and checks if we need to apply dynamic content
	 *
	 * @param mixed $model
	 *
	 * @return mixed
	 */
	public function apply_dynamic_content( $model ) {
		if ( ! empty( $model ) && is_array( $model ) ) {
			foreach ( $model as $key => &$value ) {
				if ( $key === '__dynamic_content__' && is_array( $value ) ) {
					foreach ( $value as $option_id => $dynamic_content_data ) {
						if ( empty( $dynamic_content_data['type'] ) ) {
							continue;
						}
						$field_instance = $this->get_field_by_id( $dynamic_content_data['type'] );
						$content        = '';

						$field_options = isset( $dynamic_content_data['options'] ) ? $dynamic_content_data['options'] : [];

						$fallback = isset( $field_options['_fallback'] ) ? $field_options['_fallback'] : '';
						$before   = isset( $field_options['_before'] ) ? $field_options['_before'] : '';
						$after    = isset( $field_options['_after'] ) ? $field_options['_after'] : '';

						// If the field is not registered anymore, show an empty text or fallback
						if ( $field_instance ) {
							$content = $field_instance->get_content( $field_options );
						}

						$content = ! empty( $content ) ? $content : $fallback;

						if ( is_array( $content ) ) {
							$content = $this->apply_dynamic_content( $content );
						}

						if ( is_array( $content ) ) {
							$model[ $option_id ] = $content;
						} else {
							$model[ $option_id ] = sprintf( '%s%s%s', $before, $content, $after );
						}

						// A value from a post or a visitor must not turn a link into a script
						$model[ $option_id ] = SavedContent::clean_dynamic_url( $option_id, $model[ $option_id ], [ $before, $fallback ] );
					}
				} else {
					$model[ $key ] = $this->apply_dynamic_content( $value );
				}
			}
		}

		return $model;
	}
}
