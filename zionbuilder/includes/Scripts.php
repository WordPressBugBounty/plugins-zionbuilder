<?php

namespace ZionBuilder;

use ZionBuilder\Environment;
use ZionBuilder\Options\Schemas\StyleOptions;
use ZionBuilder\Options\Schemas\Typography;
use ZionBuilder\Options\Schemas\Advanced;
use ZionBuilder\Options\Schemas\Video;
use ZionBuilder\Options\Schemas\BackgroundImage;
use ZionBuilder\Options\Schemas\Shadow;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class Settings
 *
 * @package ZionBuilder
 */
class Scripts {
	/**
	 * Script and style handle of the shared UI package (@zionbuilder/ui): dist/ui/ui.js + ui.css.
	 * Entries that render the shared UI list it as a dependency.
	 */
	const UI_HANDLE = 'zionbuilder-ui';

	/**
	 * Keeps a reference to the project assets root URL
	 *
	 * This folder is automatically created during build process
	 *
	 * @var string The asset root folder URL for this project
	 */
	private $assets_root_url = null;

	/**
	 * Keeps a reference to the project assets root
	 *
	 * This folder is automatically created during build process
	 *
	 * @var string The asset root folder for this project
	 */
	private $assets_root_path = null;

	/**
	 * Holds the value of the debug flag
	 *
	 * @var boolean
	 */
	private $is_debug = false;

	/**
	 * Shared package handles whose ZBCommonData part was already added (see add_common_data())
	 *
	 * @var array<string, bool>
	 */
	private $common_data_added = [];

	/**
	 * Whether the icon fonts CSS was added to zb-common-base (see add_icons_css())
	 *
	 * @var bool
	 */
	private $icons_css_added = false;

	public function __construct() {
		$this->setup_environment();

		$this->is_debug = Environment::is_debug();

		// Registered early so any script or style (Free or PRO) can depend on them
		add_action( 'admin_enqueue_scripts', [ $this, 'register_ui_assets' ], 0 );
		add_action( 'wp_enqueue_scripts', [ $this, 'register_ui_assets' ], 0 );
		add_action( 'admin_enqueue_scripts', [ $this, 'register_common_packages' ], 0 );
		add_action( 'wp_enqueue_scripts', [ $this, 'register_common_packages' ], 0 );

		add_filter( 'print_scripts_array', [ $this, 'add_common_data' ] );
		add_filter( 'print_styles_array', [ $this, 'add_icons_css' ] );

		if ( $this->is_debug ) {
			add_filter( 'script_loader_src', [ $this, 'remove_script_version' ], 15, 1 );
			add_filter( 'style_loader_src', [ $this, 'remove_script_version' ], 15, 1 );
			add_filter( 'script_loader_tag', [ $this, 'add_module_attribute' ], 10, 3 );
		}
	}

	public function remove_script_version( $src ) {
		$parts = explode( '?ver', $src );
		return $parts[0];
	}

	public function add_module_attribute( $tag, $handle, $src ) {
		// if not your script, do nothing and return original $tag
		if ( $this->is_debug ) {

			$scripts_map = Environment::get_value( 'devScripts', [] );
			if ( in_array( $src, $scripts_map, true ) ) {
				// Only the external script becomes a module: $tag also holds the handle's inline scripts (translations,
				// 'before' data such as the ZBCommonData parts), which must keep printing.
				// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript
				$module_tag = '<script type="module" src="' . esc_url( $src ) . '"></script>';
				$tag        = (string) preg_replace( '#<script\b[^>]*\bsrc=[^>]*>\s*</script>#', $module_tag, $tag, 1 );
			}
		}

		// change the script tag by adding type="module" and return it.
		return $tag;
	}

	/**
	 * Sets the root path and url for the assets
	 *
	 * @return void
	 */
	public function setup_environment() {
		// Get the project root
		$output_directory       = Environment::get_value( 'outputDir' );
		$this->assets_root_url  = trailingslashit( Utils::get_file_url( $output_directory ) );
		$this->assets_root_path = trailingslashit( Utils::get_file_path( $output_directory ) );
	}

	/**
	 * Registers the shared UI package (@zionbuilder/ui) as UI_HANDLE: dist/ui/ui.js (sets window.zb.ui)
	 * and dist/ui/ui.css (every Tailwind utility), plus the Inter UI font it uses.
	 *
	 * @return void
	 */
	public function register_ui_assets() {
		if ( wp_script_is( self::UI_HANDLE, 'registered' ) ) {
			return;
		}

		$version = Plugin::instance()->get_version();

		wp_register_style( 'znpb-inter-font', 'https://fonts.googleapis.com/css2?family=Inter:wght@100..900&display=swap', [], $version );
		$this->register_style( self::UI_HANDLE, 'ui/ui', [ 'znpb-inter-font' ], $version );

		$this->register_script( 'zb-vue', 'vue', [], $version, true );
		$this->register_script( self::UI_HANDLE, 'ui/ui', [ 'zb-vue' ], $version, true );
	}

	/**
	 * The shared builder packages: one bundle per @zb/* specifier (src/common/entries, bin/map.mjs), in dependency order.
	 *
	 * The single place their scripts and styles are described; register_common_packages() turns it into
	 * registrations, so moving to script modules later only changes that function.
	 *
	 * - path:  dist path, without extension
	 * - deps:  script dependencies
	 * - style: style dependencies, when the package ships a stylesheet
	 * - data:  the ZBCommonData keys printed with the package (see get_common_data_value())
	 *
	 * @return array<string, array{path: string, deps: string[], style?: string[], data: string[]}> Keyed by script handle.
	 */
	public static function get_common_packages() {
		return [
			'zb-common-hooks'       => [
				'path' => 'common/hooks',
				'deps' => [],
				'data' => [],
			],
			// wp-deprecated: defineDeprecatedProperty() reports through wp.deprecated()
			'zb-common-utils'       => [
				'path' => 'common/utils',
				'deps' => [ self::UI_HANDLE, 'wp-deprecated' ],
				'data' => [],
			],
			'zb-common-api'         => [
				'path' => 'common/api',
				'deps' => [ 'zb-common-hooks', 'zb-common-utils', 'wp-api-fetch' ],
				'data' => [ 'rest' ],
			],
			'zb-common-store'       => [
				'path' => 'common/store',
				'deps' => [ 'zb-common-api', 'zb-common-utils', 'zb-vue', 'zb-pinia' ],
				'data' => [ 'environment' ],
			],
			'zb-common-composables' => [
				'path' => 'common/composables',
				'deps' => [ 'zb-common-store', 'zb-common-hooks' ],
				'data' => [ 'library', 'schemas', 'breakpoints' ],
			],
		];
	}

	/**
	 * Registers the shared packages (scripts, styles, translations) and the zb-common aliases that load all of them.
	 *
	 * Runs early on every page (like register_ui_assets) so any script can depend on a package handle, and again from
	 * the enqueue helpers for pages that don't fire the enqueue hooks.
	 *
	 * @return void
	 */
	public function register_common_packages() {
		if ( wp_script_is( 'zb-common', 'registered' ) ) {
			return;
		}

		$this->register_ui_assets();

		$version  = Plugin::instance()->get_version();
		$packages = self::get_common_packages();

		$this->register_script( 'zb-pinia', 'pinia', [], $version, true );
		$this->register_script( 'zb-vue-router', 'vue-router', [], $version, true );

		// Base styles (--zb-* tokens, scrollbar, helpers); the icon fonts are added when it prints (add_icons_css()).
		// No dependency on the UI stylesheet: pages that render shared components enqueue UI_HANDLE themselves.
		$this->register_style( 'zb-common-base', 'common', [], $version );

		$style_handles = [ 'zb-common-base' ];
		foreach ( $packages as $handle => $package ) {
			$this->register_script( $handle, $package['path'], $package['deps'], $version, true );
			wp_set_script_translations( $handle, 'zionbuilder' );

			if ( isset( $package['style'] ) ) {
				$this->register_style( $handle, $package['path'], $package['style'], $version );
				$style_handles[] = $handle;
			}
		}

		// Everything, for pages and add-ons that load the whole common layer (Scripts::enqueue_common()).
		// The code option needs CodeMirror's CSS; no package ships a stylesheet of its own anymore.
		if ( self::is_code_editor_enabled() ) {
			$style_handles[] = 'wp-codemirror';
		}
		wp_register_script( 'zb-common', false, array_keys( $packages ), $version, true );
		wp_register_style( 'zb-common', false, $style_handles, $version );
	}

	/**
	 * Enqueues the whole common layer: every package, its styles and the media library.
	 *
	 * @return void
	 */
	public static function enqueue_common() {
		wp_enqueue_media();
		wp_print_styles( 'media-views' );
		self::enqueue_common_css();
		self::enqueue_common_js();
	}

	/**
	 * Enqueues only the given shared packages (and the ones they depend on), for pages that don't need all of them.
	 *
	 * @param string[] $packages Package names: hooks, utils, api, store, composables.
	 *
	 * @return void
	 */
	public static function enqueue_common_packages( array $packages ) {
		Plugin::instance()->scripts->register_common_packages();

		// The shared UI comes with the common layer, so pages that load it need the UI stylesheet too
		wp_enqueue_style( self::UI_HANDLE );
		wp_enqueue_style( 'zb-common-base' );

		foreach ( $packages as $package ) {
			$handle = 'zb-common-' . $package;
			if ( ! array_key_exists( $handle, self::get_common_packages() ) ) {
				_doing_it_wrong( __METHOD__, esc_html( sprintf( 'Unknown common package "%s".', $package ) ), '3.6.18' );
				continue;
			}

			wp_enqueue_script( $handle );

			if ( wp_style_is( $handle, 'registered' ) ) {
				wp_enqueue_style( $handle );
			}
		}
	}

	public static function enqueue_common_css() {
		Plugin::instance()->scripts->register_common_packages();
		wp_enqueue_style( self::UI_HANDLE );
		wp_enqueue_style( 'zb-common' );
	}

	public static function enqueue_common_js() {
		Plugin::instance()->scripts->register_common_packages();
		wp_enqueue_script( 'zb-common' );
	}

	/**
	 * Enqueues WordPress' CodeMirror for the code option (script and styles), unless the user turned syntax
	 * highlighting off. Pages that render InputCode outside the editor call this to load it.
	 *
	 * @return bool Whether CodeMirror was enqueued.
	 */
	public static function enqueue_code_editor() {
		if ( ! self::is_code_editor_enabled() ) {
			return false;
		}

		wp_enqueue_script( 'wp-codemirror' );
		wp_enqueue_style( 'wp-codemirror' );

		return true;
	}

	/**
	 * Whether the code option can use WordPress' bundled CodeMirror 5 (wp-codemirror, shared with WordPress' own
	 * file editors, so often cached already). False when the user turned syntax highlighting off in their profile,
	 * like wp_enqueue_code_editor(); InputCode then shows a plain textarea.
	 *
	 * @return bool
	 */
	private static function is_code_editor_enabled() {
		return ! ( is_user_logged_in() && wp_get_current_user()->syntax_highlighting === 'false' );
	}

	/**
	 * Adds each shared package's part of window.ZBCommonData right before it prints (print_scripts_array), so the
	 * data follows the package whichever way it was enqueued, and only printed packages build theirs.
	 *
	 * The zionbuilder/js/common/initial_data filter runs once per print pass on the keys printed in it. Keys a filter
	 * adds that no package owns are printed with the first package of the pass.
	 *
	 * @param string[] $to_do The handles WordPress is about to print.
	 *
	 * @return string[]
	 */
	public function add_common_data( $to_do ) {
		if ( ! is_array( $to_do ) ) {
			return $to_do;
		}

		$packages = self::get_common_packages();
		$printing = array_values(
			array_filter(
				$to_do,
				function ( $handle ) use ( $packages ) {
					return is_string( $handle ) && isset( $packages[ $handle ] ) && ! isset( $this->common_data_added[ $handle ] );
				}
			)
		);

		if ( empty( $printing ) ) {
			return $to_do;
		}

		$data   = [];
		$owners = [];
		foreach ( $printing as $handle ) {
			$this->common_data_added[ $handle ] = true;

			foreach ( $packages[ $handle ]['data'] as $key ) {
				$data[ $key ]   = self::get_common_data_value( $key );
				$owners[ $key ] = $handle;
			}
		}

		$data = apply_filters( 'zionbuilder/js/common/initial_data', $data );

		$slices = [];
		foreach ( (array) $data as $key => $value ) {
			$owner                    = isset( $owners[ $key ] ) ? $owners[ $key ] : $printing[0];
			$slices[ $owner ][ $key ] = $value;
		}

		foreach ( $slices as $handle => $slice ) {
			wp_add_inline_script(
				$handle,
				sprintf( 'window.ZBCommonData = Object.assign( window.ZBCommonData || {}, %s );', wp_json_encode( $slice ) ),
				'before'
			);
		}

		return $to_do;
	}

	/**
	 * Adds the icon fonts CSS to the base styles right before they print (print_styles_array), so the CSS is only
	 * built on pages that load them.
	 *
	 * @param string[] $to_do The style handles WordPress is about to print.
	 *
	 * @return string[]
	 */
	public function add_icons_css( $to_do ) {
		if ( ! $this->icons_css_added && is_array( $to_do ) && in_array( 'zb-common-base', $to_do, true ) ) {
			$this->icons_css_added = true;
			wp_add_inline_style( 'zb-common-base', Plugin::instance()->icons->get_icons_css() );
			wp_add_inline_style( 'zb-common-base', Plugin::instance()->icons->get_element_icons_font_css() );
		}

		return $to_do;
	}

	/**
	 * Builds one key of window.ZBCommonData.
	 *
	 * @param string $key rest, environment, library, schemas or breakpoints.
	 *
	 * @return mixed
	 */
	private static function get_common_data_value( $key ) {
		switch ( $key ) {
			case 'rest':
				return [
					'nonce'     => Nonces::generate_nonce( Nonces::REST_API ),
					'rest_root' => esc_url_raw( rest_url() ),
				];

			case 'environment':
				// Get info for zion builder plugins
				$plugin_updates     = get_site_transient( 'update_plugins' );
				$free_plugin_update = null;
				$pro_plugin_update  = null;
				if ( isset( $plugin_updates->response ) && is_array( $plugin_updates->response ) ) {
					if ( isset( $plugin_updates->response['zionbuilder/zionbuilder.php'] ) ) {
						$free_plugin_update = $plugin_updates->response['zionbuilder/zionbuilder.php'];
					}

					if ( isset( $plugin_updates->response['zionbuilder-pro/zionbuilder-pro.php'] ) ) {
						$pro_plugin_update = $plugin_updates->response['zionbuilder-pro/zionbuilder-pro.php'];
					}
				}

				return [
					'plugin_name' => Plugin::PLUGIN_NAME,
					'urls'        => [
						'zion_dashboard'    => admin_url( sprintf( 'admin.php?page=%s', Plugin::PLUGIN_SLUG ) ),
						'logo'              => Utils::get_logo_url(),
						'pro_logo'          => Utils::get_pro_png_url(),
						'plugin_root'       => Utils::get_file_url(),
						'updates_page'      => admin_url( 'update-core.php' ),
						'purchase_url'      => 'https://zionbuilder.io/pricing/',
						'documentation_url' => 'https://zionbuilder.io/help-center/',
						'free_changelog'    => 'https://zionbuilder.io/changelog-free-version/',
						'pro_changelog'     => 'https://zionbuilder.io/changelog-pro-version/',
					],
					'plugin_free' => [
						'is_active'      => true,
						'version'        => Plugin::instance()->get_version(),
						'update_version' => $free_plugin_update ? $free_plugin_update->new_version : null,
					],
					'plugin_pro'  => [
						'is_installed'      => Utils::is_pro_installed(),
						'has_license'       => Utils::is_pro_active(),
						'has_valid_license' => Utils::has_valid_license(),
						'version'           => class_exists( 'ZionBuilderPro\Plugin' ) ? \ZionBuilderPro\Plugin::instance()->get_version() : null,
						'update_version'    => $pro_plugin_update ? $pro_plugin_update->new_version : null,
					],
				];

			case 'library':
				return [
					'sources' => Plugin::$instance->library->get_sources(),
					'types'   => Plugin::$instance->templates->get_template_types(),
					'account' => Plugin::$instance->account ? Plugin::$instance->account->get_data() : [],
				];

			case 'breakpoints':
				return Responsive::get_breakpoints();

			case 'schemas':
					// The style options and the element Advanced, typography, video, background image and shadow
					// schemas moved to JS. Warn about PHP hooks that extended them, since those no longer fire.
					StyleOptions::maybe_warn_deprecated_hook();
					Advanced::maybe_warn_deprecated_hook();
					Typography::maybe_warn_deprecated_hook();
					Video::maybe_warn_deprecated_hook();
					BackgroundImage::maybe_warn_deprecated_hook();
					Shadow::maybe_warn_deprecated_hook();

				return apply_filters( 'zionbuilder/js/common/schemas', [] );

		}

		return null;
	}

	/**
	 * Register a script.
	 *
	 * Registers the script if $src provided (does NOT overwrite).
	 *
	 * @since 1.0.0
	 *
	 * @param string           $handle    Name of the script. Should be unique.
	 * @param string           $src       relative URL of the script, or path of the script relative to the Project root directory.
	 *                                    Default empty.
	 * @param string[]         $deps      Optional. An array of registered script handles this script depends on. Default empty array.
	 * @param string|bool|null $ver       Optional. String specifying script version number, if it has one, which is added to the URL
	 *                                    as a query string for cache busting purposes. If version is set to false, a version
	 *                                    number is automatically added equal to current installed WordPress version.
	 *                                    If set to null, no version is added.
	 * @param bool             $in_footer Optional. Whether to enqueue the script before </body> instead of in the <head>.
	 *                                    Default 'false'.
	 *
	 * @return void
	 */
	public function register_script( $handle, $src = '', $deps = [], $ver = false, $in_footer = false ) {
		wp_register_script( $handle, $this->get_script_url( $src, 'js' ), $deps, $ver, $in_footer );
	}

	/**
	 * Enqueue a script.
	 *
	 * Registers the script if $src provided (does NOT overwrite), and enqueues it.
	 *
	 * @since 1.0.0
	 *
	 * @param string           $handle    Name of the script. Should be unique.
	 * @param string           $src       relative URL of the script, or path of the script relative to the Project root directory.
	 *                                    Default empty.
	 * @param string[]         $deps      Optional. An array of registered script handles this script depends on. Default empty array.
	 * @param string|bool|null $ver       Optional. String specifying script version number, if it has one, which is added to the URL
	 *                                    as a query string for cache busting purposes. If version is set to false, a version
	 *                                    number is automatically added equal to current installed WordPress version.
	 *                                    If set to null, no version is added.
	 * @param bool             $in_footer Optional. Whether to enqueue the script before </body> instead of in the <head>.
	 *                                    Default 'false'.
	 *
	 * @return void
	 */
	public function enqueue_script( $handle, $src = '', $deps = [], $ver = false, $in_footer = false ) {
		wp_enqueue_script( $handle, $this->get_script_url( $src, 'js' ), $deps, $ver, $in_footer );
	}

	/**
	 * Register a style.
	 *
	 * Registers the style if $src provided (does NOT overwrite).
	 *
	 * @since 1.0.2
	 *
	 * @param string           $handle Name of the style. Should be unique.
	 * @param string           $src    relative URL of the style, or path of the style relative to the Project root directory.
	 *                                 Default empty.
	 * @param string[]         $deps   Optional. An array of registered style handles this style depends on. Default empty array.
	 * @param string|bool|null $ver    Optional. String specifying style version number, if it has one, which is added to the URL
	 *                                 as a query string for cache busting purposes. If version is set to false, a version
	 *                                 number is automatically added equal to current installed WordPress version.
	 *                                 If set to null, no version is added.
	 * @param string           $media  (Optional) The media for which this stylesheet has been defined. Accepts media types like
	 *                                 'all', 'print' and 'screen', or media queries like '(orientation: portrait)' and
	 *                                 '(max-width: 640px)'.
	 *
	 * @return void
	 */
	public function register_style( $handle, $src = '', $deps = [], $ver = false, $media = 'all' ) {
		// In Vite debug mode, CSS is injected by the JS module entry: keep the handle and its
		// dependencies, with no file, the same as enqueue_style().
		if ( $this->is_debug && isset( Environment::get_value( 'devScripts', [] )[ $src ] ) ) {
			wp_register_style( $handle, false, $deps, $ver, $media );
			return;
		}

		wp_register_style( $handle, $this->get_script_url( $src, 'css' ), $deps, $ver, $media );
	}


	/**
	 * Enqueue a style.
	 *
	 * Registers the style if $src provided (does NOT overwrite), and enqueues it.
	 *
	 * @since 1.0.0
	 *
	 * @param string           $handle Name of the script. Should be unique.
	 * @param string           $src    relative URL of the script, or path of the script relative to the Project root directory.
	 *                                 Default empty.
	 * @param string[]         $deps   Optional. An array of registered script handles this script depends on. Default empty array.
	 * @param string|bool|null $ver    Optional. String specifying script version number, if it has one, which is added to the URL
	 *                                 as a query string for cache busting purposes. If version is set to false, a version
	 *                                 number is automatically added equal to current installed WordPress version.
	 *                                 If set to null, no version is added.
	 * @param string           $media  Optional. The media for which this stylesheet has been defined.
	 *                                 Default 'all'. Accepts media types like 'all', 'print' and 'screen', or media queries like
	 *                                 '(orientation: portrait)' and '(max-width: 640px)'.
	 *
	 *
	 * @return void
	 */
	public function enqueue_style( $handle, $src = '', $deps = [], $ver = false, $media = 'all' ) {
		// In Vite debug mode, CSS is injected by the JS module entry — skip dist/*.css.
		if ( $this->is_debug ) {
			$scripts_map = Environment::get_value( 'devScripts', [] );
			if ( isset( $scripts_map[ $src ] ) ) {
				// Registered WordPress style dependencies must still load in dev mode.
				foreach ( $deps as $dep ) {
					if ( wp_style_is( $dep, 'registered' ) ) {
						wp_enqueue_style( $dep );
					}
				}

				// Keep the handle, with no file, so styles added with wp_add_inline_style() still print.
				wp_register_style( $handle, false, [], $ver );
				wp_enqueue_style( $handle );
				return;
			}
		}

		wp_enqueue_style( $handle, $this->get_script_url( $src, 'css' ), $deps, $ver, $media );
	}


	/**
	 * Returns the script url to be used in enqueue functions
	 *
	 * If the project is in development mode, it will use webpack dev server host
	 * instead of the dist folder public path
	 *
	 * @param string $path The script relative path
	 *
	 * @return string
	 */
	public function get_script_url( $path, $extension ) {
		if ( $this->is_debug && $extension === 'js' ) {
			$scripts_map = Environment::get_value( 'devScripts', [] );

			if ( isset( $scripts_map[$path] ) ) {
				return $scripts_map[$path];
			}
		}

		return $this->assets_root_url . $path . '.' . $extension;
	}

	/**
	 * Dev mode: maps a stylesheet URL in the output folder (`dist/elements/Image/frontend.css`) to the dev server,
	 * as enqueue_style() does for handles. The dev server writes no dist files.
	 *
	 * Plugins map their own output folder with the `zionbuilder/scripts/dev_style_url` filter (see map_dev_style_url()).
	 *
	 * @param string $url The stylesheet URL.
	 *
	 * @return string|null The URL to load, or null when the entry's script injects the CSS.
	 */
	public function get_dev_style_url( $url ) {
		if ( ! $this->is_debug ) {
			return $url;
		}

		$mapped = self::map_dev_style_url( $url, $this->assets_root_url, Environment::get_value( 'devScripts', [] ) );

		return apply_filters( 'zionbuilder/scripts/dev_style_url', $mapped, $url );
	}

	/**
	 * Maps `{root}{entry}.css` to the dev server URL of `{entry}`.
	 *
	 * A stylesheet entry (`.scss`/`.css`) loads from the dev server. A script entry imports its stylesheet, so its
	 * CSS needs no file (null). URLs outside the root, or without an entry, come back unchanged.
	 *
	 * @param string                $url
	 * @param string|null           $root_url    The output folder URL, with a trailing slash.
	 * @param array<string, string> $dev_scripts Entry => dev server URL (the manifest's devScripts).
	 *
	 * @return string|null
	 */
	public static function map_dev_style_url( $url, $root_url, $dev_scripts ) {
		$root_url = (string) $root_url;

		if ( '' === $root_url || 0 !== strpos( $url, $root_url ) || '.css' !== substr( $url, -4 ) ) {
			return $url;
		}

		$entry = substr( $url, strlen( $root_url ), -4 );

		if ( ! isset( $dev_scripts[ $entry ] ) ) {
			return $url;
		}

		return preg_match( '/\.s?css$/', $dev_scripts[ $entry ] ) ? $dev_scripts[ $entry ] : null;
	}

	/**
	 * Returns the script path
	 *
	 * @param string $path The script relative path
	 *
	 * @return string
	 */
	public function get_script_path( $path ) {
		return $this->assets_root_path . $path;
	}
}
