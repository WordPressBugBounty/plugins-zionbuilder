<?php

namespace ZionBuilder\Upgrade;

use ZionBuilder\Plugin;
use ZionBuilder\Settings;
use ZionBuilder\CSSClasses;
use ZionBuilder\Utils;
use ZionBuilder\Assets;
use ZionBuilder\SelectorMode;
use ZionBuilder\Variables;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class Updater
 *
 * @since 1.0.1
 *
 * @package ZionBuilder
 */
class Upgrades {


	/**
	 * Updates local gradients
	 *
	 * @return void
	 */
	public static function upgrade_v_1_0_1_update_local_gradients() {
		$saved_settings = Settings::get_all_values();
		$new_values     = [];

		if ( isset( $saved_settings['local_gradients'] ) && is_array( $saved_settings['global_gradients'] ) ) {
			foreach ( $saved_settings['local_gradients'] as $key => $value ) {
				$preset_name  = sprintf( 'gradientPreset%s', $key );
				$new_values[] = [
					'id'     => $preset_name,
					'name'   => $preset_name,
					'config' => $value,
				];
			}
		}

		if ( ! empty( $new_values ) ) {
			$saved_settings['local_gradients'] = $new_values;
			Settings::save_settings( $saved_settings );
		}
	}

	/**
	 * Updates local gradients
	 *
	 * @return void
	 */
	public static function upgrade_v_2_3_0_update_css_classes() {
		$saved_css_classes = CSSClasses::get_classes();
		$new_values        = [];

		if ( is_array( $saved_css_classes ) ) {
			foreach ( $saved_css_classes as $class_config ) {
				if ( isset( $class_config['style'] ) ) {
					$class_config['styles'] = $class_config['style'];
					unset( $class_config['style'] );
				}

				$new_values[] = $class_config;
			}
		}

		if ( ! empty( $new_values ) ) {
			$saved_css_classes = CSSClasses::save_classes( $new_values );

			// Clear all cache
			Plugin::instance()->assets->compile_global_css();
		}
	}

	/**
	 * Updates local gradients
	 *
	 * @return void
	 */
	public static function upgrade_v_3_0_0_update_css_classes() {
		$saved_css_classes = CSSClasses::get_classes();
		$new_values        = [];

		if ( is_array( $saved_css_classes ) ) {
			foreach ( $saved_css_classes as $class_config ) {
				/** @phpstan-ignore-next-line -- We ignore this error as the upgrade functions adds the UID if it is missing */
				if ( ! isset( $class_config['uid'] ) ) {
					$class_config['uid'] = Utils::generate_uid();
				}

				$new_values[] = $class_config;
			}
		}

		if ( ! empty( $new_values ) ) {
			$saved_css_classes = CSSClasses::save_classes( $new_values );
		}
	}

	/**
	 * Sets selector mode to 'id' (legacy) for existing installs
	 *
	 * Existing sites upgrading from versions before 3.7.0 should continue using
	 * ID-based selectors to avoid breaking their existing styles.
	 *
	 * Fresh installs are protected because:
	 * 1. Install::activate() sets the DB version, preventing upgrade routines from running
	 * 2. Even if activation didn't run, we check for existing settings before modifying
	 * 3. The setting default in Settings::$default_options is 'class'
	 *
	 * @since 3.7.0
	 * @return void
	 */
	public static function upgrade_v_3_7_0_set_legacy_selector_mode() {
		$saved_settings = Settings::get_all_values();

		// Guard: if settings are null/empty, this is likely a fresh install
		// or corrupted state. Don't touch anything - let defaults apply.
		if ( ! is_array( $saved_settings ) || empty( $saved_settings ) ) {
			return;
		}

		// Ensure the performance array exists
		if ( ! isset( $saved_settings['performance'] ) || ! is_array( $saved_settings['performance'] ) ) {
			$saved_settings['performance'] = [];
		}

		// Only set to legacy 'id' mode if not already configured
		// The key is stored under performance.selector_mode
		if ( ! isset( $saved_settings['performance'][ SelectorMode::SETTINGS_KEY ] ) ) {
			$saved_settings['performance'][ SelectorMode::SETTINGS_KEY ] = SelectorMode::MODE_ID;
			Settings::save_settings( $saved_settings );

			// Clear all cached CSS since we changed the selector mode
			Assets::delete_all_cache();
		}
	}

	/**
	 * Copies the legacy local and global colors into the variables store (Colors collection)
	 *
	 * The legacy settings keys are kept so a rollback still has the original data.
	 *
	 * @since 3.7.0
	 * @return void
	 */
	public static function upgrade_v_3_7_0_migrate_colors_to_variables() {
		if ( Variables::is_migrated() ) {
			return;
		}

		Variables::save_data( Variables::build_data_from_legacy_settings( Settings::get_all_values() ) );
	}
}
