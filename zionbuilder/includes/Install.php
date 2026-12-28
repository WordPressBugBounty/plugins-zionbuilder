<?php

namespace ZionBuilder;

use ZionBuilder\SiteSetup\SiteSetup;
use ZionBuilder\Upgrade\Upgrader;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class Install
 *
 * @package ZionBuilder
 */
class Install {
	/**
	 * Performs various actions on Plugin activation
	 *
	 * @return void
	 */
	public static function activate() {
		flush_rewrite_rules();

		// Load default settings
		self::load_default_options();

		// Set the DB version to current plugin version on fresh install
		// This prevents upgrade routines from running on new installs
		self::maybe_set_db_version();

		// Open the getting-started wizard on the next admin page load
		SiteSetup::on_activate();
	}

	/**
	 * Adds default plugin options to DB
	 *
	 * @return void
	 */
	public static function load_default_options() {
		if ( null === Settings::get_all_values() ) {
			Settings::restore_defaults();
		}
	}

	/**
	 * Sets the DB version if this is a fresh install
	 *
	 * Only sets the version if no version exists yet (true fresh install).
	 * This prevents upgrade routines from running on new installations,
	 * allowing them to use the default settings instead.
	 *
	 * @return void
	 */
	public static function maybe_set_db_version() {
		$current_db_version = get_option( 'zionbuilder_db_version' );

		// Only set if no version exists (fresh install)
		if ( empty( $current_db_version ) ) {
			Upgrader::update_db_version();
		}
	}
}
