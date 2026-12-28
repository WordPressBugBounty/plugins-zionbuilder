<?php

namespace ZionBuilder;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class Settings
 *
 * @package ZionBuilder
 */
class Settings {
	const SETTINGS_OPTION_KEY = '_zionbuilder_options';

	/**
	 * Holds a reference to the cached saved builder options
	 *
	 * @var array|null Returns the saved values or null if they are not init
	 */
	private static $saved_values = null;

	/**
	 * Holds a reference to the default option values
	 *
	 * @var array
	 */
	private static $default_options = [
		'allowed_post_types' => [ 'post', 'page' ],
		'performance'        => [
			'selector_mode'          => 'class',
			'disable_jquery_migrate' => true,
			'disable_emojis'         => true,
			'disable_normalize_css'  => true,
			'disable_area_wrappers'  => true,
		],
	];

	/**
	 * Restore Defaults
	 *
	 * Restores the options to default values
	 *
	 * @return boolean true if option value has changed, false if not or if update failed
	 */
	public static function restore_defaults() {
		return update_option( self::SETTINGS_OPTION_KEY, wp_json_encode( self::$default_options ) );
	}

	/**
	 * Get value
	 *
	 * Returns a value from DB
	 *
	 * @param string $setting_key
	 * @param mixed  $default_value     The default value to return if no value was saved for the requested option
	 *
	 * @return null|mixed
	 */
	public static function get_value( $setting_key, $default_value = null ) {
		return self::get_value_from_path( $setting_key, $default_value );
	}

	/**
	 * Get all values
	 *
	 * Returns all saved values from DB
	 *
	 * @return mixed|array
	 */
	public static function get_all_values() {
		if ( null === self::$saved_values ) {
			$saved_values       = get_option( self::SETTINGS_OPTION_KEY );
			self::$saved_values = json_decode( $saved_values, true );
		}

		return self::$saved_values;
	}

		/**
	 * Returns a saved value from the model
	 *
	 * @param string $path The path to the requested option value
	 * @param mixed $default_value The return value in case a saved one is not available
	 *
	 * @return mixed|null The saved value. In case the value is not saved, null is returned
	 */
	public static function get_value_from_path( $path = '', $default_value = null ) {
		$path_locations = explode( '.', $path );
		$active_model   = self::get_all_values();
		$paths_count    = count( $path_locations );
		$i              = 1;

		foreach ( $path_locations as $path_location ) {
			if ( ! is_array( $active_model ) || ! array_key_exists( $path_location, $active_model ) ) {
				return $default_value;
			}

			if ( $i === $paths_count ) {
				return $active_model[$path_location];
			}

			$active_model = $active_model[$path_location];
			++$i;
		}

		return $default_value;
	}

	/**
	 * Clear cache
	 *
	 * Clears the options cache
	 *
	 * @return void
	 */
	public static function clear_cache() {
		self::$saved_values = null;
	}


	/**
	 * Save Settings
	 *
	 * Will update the SETTINGS_OPTION_KEY option with the new values
	 *
	 * @param mixed $new_values
	 *
	 * @return mixed
	 */
	public static function save_settings( $new_values ) {
		// Clear the cache so all new request have the updated values
		self::clear_cache();

		// Allow others to use our data
		do_action( 'zionbuilder/settings/save', $new_values );

		// Save the options to database
		$result = update_option( self::SETTINGS_OPTION_KEY, wp_json_encode( $new_values ) );

		do_action( 'zionbuilder/settings/after_save', $new_values );

		return $result;
	}

	/**
	 * Get Allowed Post Types
	 *
	 * Will return all the post types for which the editor is allowed
	 *
	 * @return mixed|null
	 */
	public static function get_allowed_post_types() {
		$value = self::get_value( 'allowed_post_types' );

		if ( ! is_array( $value ) || empty( $value ) ) {
			return self::$default_options['allowed_post_types'];
		}

		return $value;
	}

	/**
	 * Get user role permissions settings
	 *
	 * Returns the user permissions from DB
	 *
	 * @return array
	 */
	public static function get_user_role_permissions_settings() {
		return self::get_value( 'user_roles_permissions' );
	}


	/**
	 * Get user permissions settings
	 *
	 * Returns saved permissions values for users
	 *
	 * @return array
	 */
	public static function get_users_permissions_settings() {
		return self::get_value( 'users_permissions' );
	}


	/**
	 * Get global colors
	 *
	 * Returns saved global colors
	 *
	 * @return array
	 */
	public static function get_global_colors() {
		return self::get_value( 'global_colors' );
	}
}
