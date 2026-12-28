<?php

namespace ZionBuilder\SiteSetup;

use ZionBuilder\Environment;
use ZionBuilder\Permissions;
use ZionBuilder\Plugin;
use ZionBuilder\Scripts;
use ZionBuilder\Utils;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Getting started wizard: site title, logo, favicon and primary color.
 */
class SiteSetup {
	const OPTION      = 'zionbuilder_site_setup';
	const SHOW_OPTION = 'zionbuilder_site_setup_redirect';

	/**
	 * Query arg that opens the wizard on the Zion Builder admin page
	 */
	const OPEN_QUERY_ARG = 'zionbuilder-site-setup';

	/**
	 * Set during admin_enqueue_scripts when the wizard should open on this request.
	 *
	 * @var bool
	 */
	private static $open_on_load = false;

	public function __construct() {
		// Priority 5: consume the flag before admin scripts localize data (priority 11).
		add_action( 'admin_enqueue_scripts', [ $this, 'maybe_show_wizard' ], 5 );
		add_action( 'zionbuilder/rest_api/register_controllers', [ $this, 'register_rest_controller' ] );
		add_filter( 'zionbuilder/admin/initial_data', [ $this, 'add_admin_data' ] );
	}

	/**
	 * Activation hook. Stores a one-shot flag; the modal opens on the next admin page load.
	 * In development mode the wizard always opens again after activation.
	 *
	 * @param bool $network_wide
	 *
	 * @return void
	 */
	public static function on_activate( $network_wide = false ) {
		if ( $network_wide ) {
			return;
		}

		if ( Environment::is_debug() ) {
			delete_option( self::OPTION );
			update_option( self::SHOW_OPTION, 1, false );
			return;
		}

		if ( ! self::is_completed() ) {
			update_option( self::SHOW_OPTION, 1, false );
		}
	}

	/**
	 * @return bool
	 */
	public static function is_completed() {
		$state = get_option( self::OPTION, [] );

		return is_array( $state ) && ! empty( $state['completed'] );
	}

	/**
	 * @param bool $completed
	 *
	 * @return void
	 */
	public static function set_completed( $completed ) {
		update_option(
			self::OPTION,
			[
				'completed'    => (bool) $completed,
				'completed_at' => $completed ? time() : null,
			],
			false
		);
	}

	/**
	 * Opens the getting-started modal on the current admin page after activation (no redirect).
	 *
	 * @param string $hook
	 *
	 * @return void
	 */
	public function maybe_show_wizard( $hook ) {
		if ( ! get_option( self::SHOW_OPTION ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of the bulk activation flag
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Production: only open once. Development: always open when the activation flag is set.
		if ( self::is_completed() && ! Environment::is_debug() ) {
			return;
		}

		delete_option( self::SHOW_OPTION );
		self::$open_on_load = true;

		if ( $this->is_zion_admin_page( $hook ) ) {
			return;
		}

		$this->enqueue_standalone_wizard();
	}

	/**
	 * @param string $hook Current admin page hook
	 *
	 * @return bool
	 */
	private function is_zion_admin_page( $hook ) {
		return sprintf( 'toplevel_page_%s', Plugin::PLUGIN_SLUG ) === $hook;
	}

	/**
	 * Loads a lightweight Vue app that shows the wizard modal on the current WP admin page.
	 *
	 * @return void
	 */
	private function enqueue_standalone_wizard() {
		// The wizard needs the hooks for the step filters and utils for the
		// account sign-in popup: it calls the REST API with wp.apiFetch and uses no shared stores or components.
		// The media library is for the logo/favicon pickers.
		Scripts::enqueue_common_packages( [ 'hooks', 'utils' ] );
		wp_enqueue_media();

		$this->force_script_src( 'zb-vue', Utils::get_file_url( 'dist/vue.js' ) );
		$this->force_script_src( 'zb-pinia', Utils::get_file_url( 'dist/pinia.js' ) );
		$this->force_style_src( 'zb-common-base', Utils::get_file_url( 'dist/common.css' ) );
		foreach ( Scripts::get_common_packages() as $handle => $package ) {
			$this->force_script_src( $handle, Utils::get_file_url( "dist/{$package['path']}.js" ) );
			if ( isset( $package['style'] ) ) {
				$this->force_style_src( $handle, Utils::get_file_url( "dist/{$package['path']}.css" ) );
			}
		}

		Plugin::instance()->scripts->enqueue_style(
			'zb-site-setup-styles',
			'site-setup',
			[ 'zb-common-base' ],
			Plugin::instance()->get_version()
		);

		Plugin::instance()->scripts->enqueue_script(
			'zb-site-setup-script',
			'site-setup',
			[
				'zb-vue',
				'zb-common-hooks',
				'zb-common-utils',
				Scripts::UI_HANDLE,
				'wp-i18n',
				'wp-api-fetch',
			],
			Plugin::instance()->get_version(),
			true
		);

		wp_set_script_translations( 'zb-site-setup-script', 'zionbuilder', Plugin::instance()->get_root_path() . '/languages' );

		$site_setup                = self::get_state();
		$site_setup['open_wizard'] = true;

		/**
		 * Lets PRO (and others) enqueue scripts that register getting-started steps before the wizard mounts.
		 *
		 * @param array $site_setup Wizard state including open_wizard.
		 */
		do_action( 'zionbuilder/site_setup/enqueue', $site_setup );

		wp_localize_script(
			'zb-site-setup-script',
			'ZnPbSiteSetupData',
			[
				'site_setup' => $site_setup,
			]
		);
	}

	/**
	 * @param string $handle
	 * @param string $src
	 *
	 * @return void
	 */
	private function force_script_src( $handle, $src ) {
		global $wp_scripts;

		if ( isset( $wp_scripts->registered[ $handle ] ) ) {
			$wp_scripts->registered[ $handle ]->src = $src;
		}
	}

	/**
	 * @param string $handle
	 * @param string $src
	 *
	 * @return void
	 */
	private function force_style_src( $handle, $src ) {
		global $wp_styles;

		if ( isset( $wp_styles->registered[ $handle ] ) ) {
			$wp_styles->registered[ $handle ]->src = $src;
		}
	}

	/**
	 * @param \ZionBuilder\Api\RestApi $rest_manager
	 *
	 * @return void
	 */
	public function register_rest_controller( $rest_manager ) {
		$rest_manager->register_controller( new RestController() );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_state() {
		$logo_id = (int) get_option( 'site_logo', 0 );

		if ( ! $logo_id ) {
			$logo_id = (int) get_theme_mod( 'custom_logo', 0 );
		}

		$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';

		$favicon_id  = (int) get_option( 'site_icon', 0 );
		$favicon_url = $favicon_id ? wp_get_attachment_image_url( $favicon_id, 'thumbnail' ) : '';

		$saved_theme = wp_get_theme( SiteMode::get_saved_theme() );

		return [
			'completed'             => self::is_completed(),
			'site_title'            => get_option( 'blogname', '' ),
			'logo'                  => [
				'id'  => $logo_id,
				'url' => $logo_url ? $logo_url : '',
			],
			'favicon'               => [
				'id'  => $favicon_id,
				'url' => $favicon_url ? $favicon_url : '',
			],
			'primary_color'         => SiteColors::get_primary_color(),
			'site_mode'             => SiteMode::get_mode(),
			'active_theme'          => $saved_theme->exists() ? $saved_theme->get( 'Name' ) : '',
			'blank_theme_installed' => SiteMode::is_blank_theme_installed(),
			'can_install_themes'    => current_user_can( 'install_themes' ),
			'themeless_available'   => in_array( SiteMode::MODE_THEMELESS, SiteMode::get_modes(), true ),
			'initial_step'          => 'welcome',
			'is_pro_installed'      => Utils::is_pro_installed(),
			'urls'                  => [
				'site'      => home_url( '/' ),
				'dashboard' => admin_url( sprintf( 'admin.php?page=%s', Plugin::PLUGIN_SLUG ) ),
				'new_page'  => admin_url( 'post-new.php?post_type=page' ),
				'wizard'    => self::get_wizard_url(),
			],
			'account'               => Plugin::instance()->account ? Plugin::instance()->account->get_data() : [
				'connected'   => false,
				'email'       => '',
				'name'        => '',
				'account_url' => '',
				'plan'        => null,
				'license'     => null,
			],
			'images'                => [
				'start_building' => Utils::get_file_url( 'assets/img/history_illustration.svg' ),
				'dashboard'      => Utils::get_file_url( 'assets/img/get-pro-illustration.png' ),
			],
		];
	}

	/**
	 * @param array $data
	 *
	 * @return array
	 */
	public function add_admin_data( $data ) {
		$data['site_setup'] = self::get_state();

		$open_wizard = ( self::$open_on_load && ( Environment::is_debug() || ! self::is_completed() ) ) || self::is_wizard_requested();

		// Returning from a full-page sign-in in the wizard reopens it at the welcome step with the signed-in state.
		if ( 'success' === self::get_connect_status() && self::is_wizard_requested() ) {
			$open_wizard = true;
		}

		$data['site_setup']['open_wizard'] = $open_wizard;

		return $data;
	}

	/**
	 * Result of the account connect callback in the URL (zionbuilder-connect), or an empty string.
	 *
	 * @return string
	 */
	private static function get_connect_status() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display of the connect result.
		if ( ! isset( $_GET['zionbuilder-connect'] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display of the connect result.
		return sanitize_key( wp_unslash( $_GET['zionbuilder-connect'] ) );
	}

	/**
	 * Links such as the Themes screen notice open the wizard with ?zionbuilder-site-setup=1
	 *
	 * @return bool
	 */
	private static function is_wizard_requested() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only opens the wizard, nothing is saved
		return isset( $_GET[ self::OPEN_QUERY_ARG ] ) && '1' === $_GET[ self::OPEN_QUERY_ARG ] && current_user_can( 'manage_options' );
	}

	/**
	 * Returns the admin URL that opens the getting started wizard
	 *
	 * @return string
	 */
	public static function get_wizard_url() {
		return add_query_arg( self::OPEN_QUERY_ARG, '1', admin_url( sprintf( 'admin.php?page=%s', Plugin::PLUGIN_SLUG ) ) );
	}

	/**
	 * @param string $title
	 *
	 * @return true|\WP_Error
	 */
	public static function save_site_title( $title ) {
		$title = sanitize_text_field( $title );

		if ( '' === $title ) {
			return new \WP_Error( 'invalid_title', esc_html__( 'The site title cannot be empty.', 'zionbuilder' ), [ 'status' => 400 ] );
		}

		update_option( 'blogname', $title );

		return true;
	}

	/**
	 * Creates a new draft page with the builder enabled and returns its editor URL.
	 *
	 * @return array{post_id: int, edit_url: string}|\WP_Error
	 */
	public static function create_start_page() {
		if ( ! current_user_can( 'edit_pages' ) || ! Permissions::allowed_post_type( 'page' ) ) {
			return new \WP_Error( 'rest_forbidden', esc_html__( 'You do not have permissions to create a page.', 'zionbuilder' ), [ 'status' => 403 ] );
		}

		$post_id = wp_insert_post(
			[
				'post_title'  => '',
				'post_type'   => 'page',
				'post_status' => 'draft',
			],
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$post_instance = Plugin::$instance->post_manager->get_post_instance( $post_id );

		if ( ! $post_instance || ! Permissions::can_edit_post( $post_id ) ) {
			wp_delete_post( $post_id, true );

			return new \WP_Error( 'rest_forbidden', esc_html__( 'You do not have permissions to edit this page.', 'zionbuilder' ), [ 'status' => 403 ] );
		}

		$post_instance->set_builder_status( true );

		return [
			'post_id'  => $post_id,
			'edit_url' => $post_instance->get_edit_url(),
		];
	}

	/**
	 * Saves the site logo for every theme (WordPress uses the site_logo option for the custom logo).
	 *
	 * @param int $attachment_id 0 removes the logo
	 *
	 * @return true|\WP_Error
	 */
	public static function save_logo( $attachment_id ) {
		$attachment_id = absint( $attachment_id );

		if ( 0 === $attachment_id ) {
			delete_option( 'site_logo' );
			remove_theme_mod( 'custom_logo' );

			return true;
		}

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return new \WP_Error( 'invalid_logo', esc_html__( 'The logo must be an image from the media library.', 'zionbuilder' ), [ 'status' => 400 ] );
		}

		update_option( 'site_logo', $attachment_id );
		set_theme_mod( 'custom_logo', $attachment_id );

		return true;
	}

	/**
	 * Saves the site icon (favicon) via the core site_icon option.
	 *
	 * @param int $attachment_id 0 removes the icon
	 *
	 * @return true|\WP_Error
	 */
	public static function save_favicon( $attachment_id ) {
		$attachment_id = absint( $attachment_id );

		if ( 0 === $attachment_id ) {
			delete_option( 'site_icon' );

			return true;
		}

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return new \WP_Error( 'invalid_favicon', esc_html__( 'The favicon must be an image from the media library.', 'zionbuilder' ), [ 'status' => 400 ] );
		}

		update_option( 'site_icon', $attachment_id );

		return true;
	}
}
