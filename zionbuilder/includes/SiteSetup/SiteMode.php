<?php

namespace ZionBuilder\SiteSetup;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Decides which theme renders the site.
 *
 * - theme:       the active WordPress theme (default, nothing changes)
 * - blank_theme: the Zion theme is installed and activated as a normal theme
 * - themeless:   added by PRO (filter zionbuilder/site_mode/modes); PRO renders the site
 *                without the selected theme. Without PRO the saved mode falls back to theme.
 */
class SiteMode {
	const OPTION                = 'zionbuilder_site_mode';
	const PREVIOUS_THEME_OPTION = 'zionbuilder_previous_theme';
	const BLANK_THEME_SLUG      = 'zionbuilder-blank';

	/**
	 * Where the Zion theme is downloaded from until it is listed on WordPress.org
	 */
	const BLANK_THEME_PACKAGE_URL = 'https://zionbuilder.io/downloads/themes/zionbuilder-blank.zip';

	const MODE_THEME     = 'theme';
	const MODE_BLANK     = 'blank_theme';
	const MODE_THEMELESS = 'themeless';

	/**
	 * True while the saved (not swapped) theme options are read
	 *
	 * @var bool
	 */
	private static $read_saved_theme = false;

	/**
	 * Returns the available modes
	 *
	 * @return string[]
	 */
	public static function get_modes() {
		/**
		 * Allows adding site modes (PRO adds themeless)
		 *
		 * @param string[] $modes
		 */
		return (array) apply_filters( 'zionbuilder/site_mode/modes', [ self::MODE_THEME, self::MODE_BLANK ] );
	}

	/**
	 * Returns the saved site mode, or theme when the saved mode is not available (PRO inactive)
	 *
	 * @return string
	 */
	public static function get_mode() {
		$mode = get_option( self::OPTION, self::MODE_THEME );

		return in_array( $mode, self::get_modes(), true ) ? $mode : self::MODE_THEME;
	}

	/**
	 * Saves the site mode and switches themes when needed
	 *
	 * @param string $mode
	 *
	 * @return true|\WP_Error
	 */
	public static function set_mode( $mode ) {
		if ( ! in_array( $mode, self::get_modes(), true ) ) {
			return new \WP_Error( 'invalid_site_mode', esc_html__( 'Invalid site mode.', 'zionbuilder' ), [ 'status' => 400 ] );
		}

		$current_mode = self::get_mode();

		if ( self::MODE_BLANK === $mode ) {
			$installed = self::install_blank_theme();

			if ( is_wp_error( $installed ) ) {
				return $installed;
			}

			$current_theme = self::get_saved_theme();

			if ( self::BLANK_THEME_SLUG !== $current_theme ) {
				update_option( self::PREVIOUS_THEME_OPTION, $current_theme, false );
				switch_theme( self::BLANK_THEME_SLUG );
			}
		} elseif ( self::MODE_BLANK === $current_mode ) {
			// Leaving the Zion theme mode restores the theme used before it
			self::restore_previous_theme();
		}

		update_option( self::OPTION, $mode, true );

		/**
		 * Fires after the site mode changed
		 *
		 * @param string $mode
		 * @param string $current_mode The previous mode
		 */
		do_action( 'zionbuilder/site_mode/changed', $mode, $current_mode );

		return true;
	}

	/**
	 * Returns the theme selected in Appearance > Themes, even while PRO swaps the theme (themeless)
	 *
	 * @return string
	 */
	public static function get_saved_theme() {
		self::$read_saved_theme = true;
		$stylesheet             = (string) get_option( 'stylesheet' );
		self::$read_saved_theme = false;

		return $stylesheet;
	}

	/**
	 * True while get_saved_theme() reads the options, so theme swaps can step aside
	 *
	 * @return bool
	 */
	public static function is_reading_saved_theme() {
		return self::$read_saved_theme;
	}

	/**
	 * Re-activates the theme that was active before the Zion theme
	 *
	 * @return void
	 */
	private static function restore_previous_theme() {
		$previous_theme = get_option( self::PREVIOUS_THEME_OPTION );

		if ( self::get_saved_theme() !== self::BLANK_THEME_SLUG || empty( $previous_theme ) ) {
			return;
		}

		$theme = wp_get_theme( $previous_theme );

		if ( $theme->exists() && ! $theme->errors() ) {
			switch_theme( $previous_theme );
		}

		delete_option( self::PREVIOUS_THEME_OPTION );
	}

	/**
	 * Returns true if the Zion theme is installed
	 *
	 * @return bool
	 */
	public static function is_blank_theme_installed() {
		return wp_get_theme( self::BLANK_THEME_SLUG )->exists();
	}

	/**
	 * Returns the zip the Zion theme is installed from
	 *
	 * @return string
	 */
	public static function get_blank_theme_package() {
		/**
		 * Allows changing where the Zion theme is downloaded from
		 *
		 * @param string $package A zip URL or path
		 */
		return (string) apply_filters( 'zionbuilder/site_mode/blank_theme_package', self::BLANK_THEME_PACKAGE_URL );
	}

	/**
	 * Downloads and installs the Zion theme
	 *
	 * @return true|\WP_Error
	 */
	public static function install_blank_theme() {
		if ( self::is_blank_theme_installed() ) {
			return true;
		}

		if ( ! current_user_can( 'install_themes' ) ) {
			return new \WP_Error( 'cannot_install_theme', esc_html__( 'You do not have permission to install themes.', 'zionbuilder' ), [ 'status' => 403 ] );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';

		// Development: copy the theme from the monorepo (mounted by wp-env) instead of downloading it
		if ( defined( 'ZIONBUILDER_DEV_BLANK_THEME_DIR' ) && is_file( ZIONBUILDER_DEV_BLANK_THEME_DIR . '/style.css' ) ) {
			return self::copy_blank_theme( ZIONBUILDER_DEV_BLANK_THEME_DIR );
		}

		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		$skin     = new \WP_Ajax_Upgrader_Skin();
		$upgrader = new \Theme_Upgrader( $skin );
		$result   = $upgrader->install( self::get_blank_theme_package() );

		if ( is_wp_error( $result ) ) {
			return self::get_install_error( $result->get_error_message() );
		}

		if ( is_wp_error( $skin->result ) ) {
			return self::get_install_error( $skin->result->get_error_message() );
		}

		if ( $skin->get_errors()->has_errors() ) {
			return self::get_install_error( $skin->get_error_messages() );
		}

		wp_clean_themes_cache();

		// The filesystem could not be reached (FTP credentials needed) or the package holds another theme
		if ( ! wp_get_theme( self::BLANK_THEME_SLUG )->exists() ) {
			return self::get_install_error( esc_html__( 'Check that WordPress can write to the themes folder.', 'zionbuilder' ) );
		}

		return true;
	}

	/**
	 * Copies the theme from a local folder (development only)
	 *
	 * @param string $source
	 *
	 * @return true|\WP_Error
	 */
	private static function copy_blank_theme( $source ) {
		$destination = get_theme_root() . '/' . self::BLANK_THEME_SLUG;

		if ( ! WP_Filesystem( false, get_theme_root() ) ) {
			return self::get_install_error( esc_html__( 'Could not access the filesystem.', 'zionbuilder' ) );
		}

		global $wp_filesystem;

		if ( ! $wp_filesystem->is_dir( $destination ) && ! $wp_filesystem->mkdir( $destination, FS_CHMOD_DIR ) ) {
			return self::get_install_error( esc_html__( 'Check that WordPress can write to the themes folder.', 'zionbuilder' ) );
		}

		// Development files stay out, like in the theme zip
		$copied = copy_dir( $source, $destination, [ 'bin', 'node_modules', 'package.json' ] );

		if ( is_wp_error( $copied ) ) {
			return self::get_install_error( $copied->get_error_message() );
		}

		search_theme_directories( true );
		wp_clean_themes_cache();

		return true;
	}

	/**
	 * @param string $reason
	 *
	 * @return \WP_Error
	 */
	private static function get_install_error( $reason ) {
		return new \WP_Error(
			'blank_theme_install_failed',
			sprintf(
				/* translators: %s: Why the install failed */
				esc_html__( 'The Zion theme could not be installed: %s Install it from Appearance > Themes, or choose another option.', 'zionbuilder' ),
				wp_strip_all_tags( $reason )
			),
			[ 'status' => 500 ]
		);
	}
}
