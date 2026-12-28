<?php

namespace ZionBuilder;

use ZionBuilder\Elements\Concerns\CompilesValues;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Variables
 *
 * Stores the variable collections (colors, gradients, ...) organised in folders.
 * Element values reference a variable through a uid token (var(--zb-var-{uid})).
 * The token is replaced with the readable CSS name (--{collection}--{folder}--{variable})
 * when CSS is generated, so renaming never touches element data.
 *
 * @package ZionBuilder
 */
class Variables {
	use CompilesValues;

	const OPTION_KEY = '_zionbuilder_variables';

	const DATA_VERSION = 1;

	/**
	 * Matches the uid token written into element values
	 */
	const TOKEN_REGEX = '/var\(--zb-var-([A-Za-z0-9_-]+)\)/';

	/**
	 * Cached data for the current request
	 *
	 * @var array|null
	 */
	private static $cached_data = null;

	/**
	 * Returns the stored variables data
	 *
	 * @return array
	 */
	public static function get_data() {
		if ( null === self::$cached_data ) {
			$saved = get_option( self::OPTION_KEY );
			$data  = json_decode( (string) $saved, true );

			self::$cached_data = self::normalize_data( is_array( $data ) ? $data : [] );

			// Sites that did not run the upgrade yet get their legacy colors and gradients copied on first read
			if ( ! self::$is_migrating ) {
				if ( empty( self::$cached_data['migrated'] ) ) {
					self::migrate_legacy_colors_once();
				} elseif ( empty( self::$cached_data['gradients_migrated'] ) ) {
					self::migrate_legacy_gradients_once();
				}
			}
		}

		return self::$cached_data;
	}

	/**
	 * Set while the legacy colors are being copied, so the save does not start another copy
	 *
	 * @var bool
	 */
	private static $is_migrating = false;

	/**
	 * Copies the legacy local and global colors into the variables store, once.
	 *
	 * @return void
	 */
	private static function migrate_legacy_colors_once() {
		self::$is_migrating = true;

		self::save_data( self::build_data_from_legacy_settings( Settings::get_all_values() ) );

		self::$is_migrating = false;
	}

	/**
	 * Copies the legacy local and global gradients into the variables store, once.
	 * Used by sites whose colors were copied before gradients were added.
	 *
	 * @return void
	 */
	private static function migrate_legacy_gradients_once() {
		self::$is_migrating = true;

		$data       = self::get_data();
		$settings   = Settings::get_all_values();
		$collection = self::build_gradients_collection(
			is_array( $settings ) && isset( $settings['local_gradients'] ) ? $settings['local_gradients'] : [],
			is_array( $settings ) && isset( $settings['global_gradients'] ) ? $settings['global_gradients'] : []
		);

		if ( null !== $collection ) {
			$data['collections'][] = $collection;
		}

		$data['gradients_migrated'] = true;
		self::save_data( $data );

		self::$is_migrating = false;
	}

	/**
	 * Saves the variables data.
	 *
	 * Normalizes slugs, then regenerates the global CSS. When a readable CSS name changed
	 * (rename, move, delete) the whole CSS cache is removed so it rebuilds with the new names.
	 *
	 * @param array $data
	 *
	 * @return bool
	 */
	public static function save_data( $data ) {
		$old_data = self::get_data();
		// Documented in CSSClasses::save_classes()
		$new_data = self::normalize_data( apply_filters( 'zionbuilder/styles/before_save', $data, $old_data ) );

		// Page saves send the variables every time. Skip the CSS work when nothing changed.
		if ( wp_json_encode( $old_data ) === wp_json_encode( $new_data ) ) {
			return true;
		}

		$old_map = self::get_css_name_map( $old_data );
		$new_map = self::get_css_name_map( $new_data );

		self::$cached_data = $new_data;
		$result            = update_option( self::OPTION_KEY, wp_json_encode( $new_data ) );

		if ( self::has_renamed_or_removed( $old_map, $new_map ) ) {
			// Generated CSS embeds the readable names, so the cached files are stale
			Assets::delete_all_cache();
		}

		Assets::compile_global_css();

		return $result;
	}

	/**
	 * Returns the uid => css name map for every variable
	 *
	 * @param array $data
	 *
	 * @return array<string, string>
	 */
	public static function get_css_name_map( $data ) {
		$map = [];

		foreach ( self::get_variables_with_names( $data ) as $item ) {
			$map[ $item['id'] ] = $item['css_name'];
		}

		return $map;
	}

	/**
	 * Returns a flat list of variables with their collection, folder and css name
	 *
	 * @param array $data
	 *
	 * @return array
	 */
	public static function get_variables_with_names( $data ) {
		$list = [];

		foreach ( $data['collections'] as $collection ) {
			foreach ( $collection['variables'] as $variable ) {
				$folder_slug = null;

				if ( ! empty( $variable['folder_id'] ) ) {
					foreach ( $collection['folders'] as $folder ) {
						if ( $folder['id'] === $variable['folder_id'] ) {
							$folder_slug = $folder['slug'];
							break;
						}
					}
				}

				$variable['css_name'] = self::build_css_name( $collection['slug'], $folder_slug, $variable['slug'] );
				$list[]               = $variable;
			}
		}

		// A custom name can match any other variable, so the default names claim theirs first
		$taken = [];

		foreach ( $list as $item ) {
			if ( empty( $item['custom_css_name'] ) ) {
				$taken[] = $item['css_name'];
			}
		}

		foreach ( $list as $index => $item ) {
			if ( ! empty( $item['custom_css_name'] ) ) {
				$list[ $index ]['css_name'] = self::unique_slug( $item['custom_css_name'], $taken );
				$taken[]                    = $list[ $index ]['css_name'];
			}
		}

		return $list;
	}

	/**
	 * Turns user input into a valid custom property name. Mirrors sanitizeCssName() in variables.ts.
	 *
	 * @param mixed $name
	 *
	 * @return string The name, or '' when the default name should be used
	 */
	public static function sanitize_css_name( $name ) {
		$body = preg_replace( '/^-+/', '', trim( (string) $name ) );
		$body = preg_replace( '/[^A-Za-z0-9_-]+/', '_', $body );

		return '' === $body || 0 === strpos( strtolower( $body ), 'zb-var-' ) ? '' : '--' . $body;
	}

	/**
	 * Builds the readable CSS custom property name
	 *
	 * @param string      $collection_slug
	 * @param string|null $folder_slug
	 * @param string      $variable_slug
	 *
	 * @return string
	 */
	public static function build_css_name( $collection_slug, $folder_slug, $variable_slug ) {
		$segments = [ $collection_slug ];

		if ( null !== $folder_slug && '' !== $folder_slug ) {
			$segments[] = $folder_slug;
		}

		$segments[] = $variable_slug;

		return '--' . implode( '--', $segments );
	}

	/**
	 * Turns a name into a css-safe slug: lowercase, symbols become "_", runs of "_" or "-" collapse
	 *
	 * @param string $name
	 *
	 * @return string
	 */
	public static function slugify( $name ) {
		$slug = strtolower( (string) $name );
		$slug = preg_replace( '/[^a-z0-9-]+/', '_', $slug );
		$slug = preg_replace( '/_+/', '_', $slug );
		$slug = preg_replace( '/-+/', '-', $slug );
		$slug = trim( $slug, '_-' );

		return '' === $slug ? 'item' : $slug;
	}

	/**
	 * Returns a slug that is not in $taken, appending -2, -3, ... on a clash
	 *
	 * @param string   $slug
	 * @param string[] $taken
	 *
	 * @return string
	 */
	public static function unique_slug( $slug, $taken ) {
		$candidate = $slug;
		$counter   = 2;

		while ( in_array( $candidate, $taken, true ) ) {
			$candidate = $slug . '-' . $counter;
			++$counter;
		}

		return $candidate;
	}

	/**
	 * Fills defaults, recomputes slugs (unique per scope) and drops invalid entries
	 *
	 * @param array $data
	 *
	 * @return array
	 */
	public static function normalize_data( $data ) {
		if ( ! is_array( $data ) ) {
			$data = [];
		}

		$collections      = [];
		$collection_slugs = [];

		foreach ( ( isset( $data['collections'] ) && is_array( $data['collections'] ) ? $data['collections'] : [] ) as $collection ) {
			if ( ! is_array( $collection ) || empty( $collection['id'] ) ) {
				continue;
			}

			$name = isset( $collection['name'] ) ? (string) $collection['name'] : '';
			$slug = self::unique_slug( self::slugify( $name ), $collection_slugs );

			$collection_slugs[] = $slug;

			$folders      = [];
			$folder_slugs = [];

			foreach ( ( isset( $collection['folders'] ) && is_array( $collection['folders'] ) ? $collection['folders'] : [] ) as $folder ) {
				if ( ! is_array( $folder ) || empty( $folder['id'] ) ) {
					continue;
				}

				$folder_slug    = self::unique_slug( self::slugify( isset( $folder['name'] ) ? $folder['name'] : '' ), $folder_slugs );
				$folder_slugs[] = $folder_slug;

				$folders[] = [
					'id'   => (string) $folder['id'],
					'name' => isset( $folder['name'] ) ? (string) $folder['name'] : '',
					'slug' => $folder_slug,
				];
			}

			$folder_ids  = array_column( $folders, 'id' );
			$variables   = [];
			$scope_slugs = [];

			foreach ( ( isset( $collection['variables'] ) && is_array( $collection['variables'] ) ? $collection['variables'] : [] ) as $variable ) {
				if ( ! is_array( $variable ) || empty( $variable['id'] ) ) {
					continue;
				}

				$type   = isset( $variable['type'] ) ? (string) $variable['type'] : 'color';
				$config = isset( $variable['config'] ) && is_array( $variable['config'] ) ? array_values( $variable['config'] ) : [];
				$value  = isset( $variable['value'] ) ? (string) $variable['value'] : '';

				// A gradient's css comes from its stops, so the saved css always matches them
				if ( 'gradient' === $type ) {
					$value = self::compile_gradient( $config );
				}

				$folder_id = isset( $variable['folder_id'] ) && in_array( $variable['folder_id'], $folder_ids, true ) ? $variable['folder_id'] : null;
				$scope     = null === $folder_id ? '' : $folder_id;

				$taken_slugs             = isset( $scope_slugs[ $scope ] ) ? $scope_slugs[ $scope ] : [];
				$variable_slug           = self::unique_slug( self::slugify( isset( $variable['name'] ) ? $variable['name'] : '' ), $taken_slugs );
				$scope_slugs[ $scope ][] = $variable_slug;

				$variables[] = [
					'id'              => (string) $variable['id'],
					'name'            => isset( $variable['name'] ) ? (string) $variable['name'] : '',
					'slug'            => $variable_slug,
					'custom_css_name' => isset( $variable['custom_css_name'] ) ? self::sanitize_css_name( $variable['custom_css_name'] ) : '',
					'type'            => $type,
					'folder_id'       => $folder_id,
					'value'           => $value,
					'config'          => $config,
					'mode_values'     => isset( $variable['mode_values'] ) && is_array( $variable['mode_values'] ) ? $variable['mode_values'] : [],
				];
			}

			$collections[] = [
				'id'        => (string) $collection['id'],
				'name'      => $name,
				'slug'      => $slug,
				'icon'      => self::normalize_icon( isset( $collection['icon'] ) ? $collection['icon'] : '' ),
				'types'     => isset( $collection['types'] ) && is_array( $collection['types'] ) ? array_values( $collection['types'] ) : [ 'color' ],
				'modes'     => isset( $collection['modes'] ) && is_array( $collection['modes'] ) ? array_values( $collection['modes'] ) : [],
				'folders'   => $folders,
				'variables' => $variables,
			];
		}

		return [
			'version'            => self::DATA_VERSION,
			'migrated'           => ! empty( $data['migrated'] ),
			'gradients_migrated' => ! empty( $data['gradients_migrated'] ),
			'collections'        => $collections,
		];
	}

	/**
	 * Returns true when any variable's css name changed or the variable was removed
	 *
	 * @param array $old_map
	 * @param array $new_map
	 *
	 * @return bool
	 */
	public static function has_renamed_or_removed( $old_map, $new_map ) {
		foreach ( $old_map as $uid => $css_name ) {
			if ( ! isset( $new_map[ $uid ] ) || $new_map[ $uid ] !== $css_name ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the value of the variable a token points at, e.g. var(--zb-var-<id>) for a font or a color.
	 * Null when the value is not a token or the variable no longer exists.
	 *
	 * @param mixed $value
	 *
	 * @return string|null
	 */
	public static function get_value_by_token( $value ) {
		if ( ! preg_match( '/^var\(--zb-var-([A-Za-z0-9_-]+)\)$/', trim( (string) $value ), $matches ) ) {
			return null;
		}

		foreach ( self::get_variables_with_names( self::get_data() ) as $variable ) {
			if ( $variable['id'] === $matches[1] ) {
				return (string) $variable['value'];
			}
		}

		return null;
	}

	/**
	 * Returns the :root block that defines every variable
	 *
	 * @return string
	 */
	public static function get_root_css() {
		$css = '';

		foreach ( self::get_variables_with_names( self::get_data() ) as $variable ) {
			$value = self::sanitize_css_value( $variable['value'] );

			if ( '' === $value ) {
				continue;
			}

			$css .= $variable['css_name'] . ':' . $value . ';';
		}

		$css = '' === $css ? '' : ':root{' . $css . '}';

		/**
		 * Filters the CSS that defines the variables, e.g. for Pro to add the values of each mode
		 *
		 * @param string               $css  The :root block
		 * @param array<string, mixed> $data The variables data
		 */
		return apply_filters( 'zionbuilder/variables/root_css', $css, self::get_data() );
	}

	/**
	 * Replaces every variable uid token with the readable css name
	 *
	 * @param string     $css
	 * @param array|null $name_map uid => css name. Defaults to the stored data
	 *
	 * @return string
	 */
	public static function resolve_css_tokens( $css, $name_map = null ) {
		if ( ! is_string( $css ) || false === strpos( $css, 'var(--zb-var-' ) ) {
			return $css;
		}

		if ( null === $name_map ) {
			$name_map = self::get_css_name_map( self::get_data() );
		}

		return preg_replace_callback(
			self::TOKEN_REGEX,
			function ( $matches ) use ( $name_map ) {
				if ( isset( $name_map[ $matches[1] ] ) ) {
					return 'var(' . $name_map[ $matches[1] ] . ')';
				}

				return $matches[0];
			},
			$css
		);
	}

	/**
	 * Returns the hex/rgba value of a color variable by its id
	 *
	 * @param string $id
	 *
	 * @return string|null
	 */
	public static function get_color_value( $id ) {
		foreach ( self::get_data()['collections'] as $collection ) {
			foreach ( $collection['variables'] as $variable ) {
				if ( $variable['id'] === $id && 'color' === $variable['type'] ) {
					return $variable['value'];
				}
			}
		}

		return null;
	}

	/**
	 * Returns the CSS reference of a color variable by its id (ex: var(--colors--brand--primary))
	 *
	 * Used where the color ends up in CSS, so pages follow later changes to the variable value
	 * (only the :root block changes).
	 *
	 * @param string $id
	 *
	 * @return string|null
	 */
	public static function get_color_css_value( $id ) {
		foreach ( self::get_variables_with_names( self::get_data() ) as $variable ) {
			if ( $variable['id'] === $id && 'color' === $variable['type'] ) {
				return 'var(' . $variable['css_name'] . ')';
			}
		}

		return null;
	}

	/**
	 * Replaces a color variable reference with its color value.
	 *
	 * For places that cannot use CSS variables (ex: a color sent in a URL).
	 * Accepts a uid token (var(--zb-var-{uid})) or a readable reference (var(--collection--variable)).
	 * Any other value is returned unchanged.
	 *
	 * @param mixed $value
	 *
	 * @return mixed
	 */
	public static function resolve_color_value( $value ) {
		// A variable can reference another variable, so follow a few levels
		for ( $depth = 0; $depth < 5; $depth++ ) {
			if ( ! is_string( $value ) || ! preg_match( '/^\s*var\((--[A-Za-z0-9_-]+)\)\s*$/', $value, $matches ) ) {
				return $value;
			}

			$color = null;

			if ( 0 === strpos( $matches[1], '--zb-var-' ) ) {
				$color = self::get_color_value( substr( $matches[1], strlen( '--zb-var-' ) ) );
			} else {
				foreach ( self::get_variables_with_names( self::get_data() ) as $variable ) {
					if ( $variable['css_name'] === $matches[1] && 'color' === $variable['type'] ) {
						$color = $variable['value'];
						break;
					}
				}
			}

			if ( null === $color ) {
				return $value;
			}

			$value = $color;
		}

		return $value;
	}

	/**
	 * Returns true when the legacy colors were already copied into the variables store
	 *
	 * @return bool
	 */
	public static function is_migrated() {
		return ! empty( self::get_data()['migrated'] );
	}

	/**
	 * Builds the variables data from the legacy colors and gradients saved in the settings.
	 *
	 * @param array|false|null $settings The saved settings
	 *
	 * @return array
	 */
	public static function build_data_from_legacy_settings( $settings ) {
		$settings = is_array( $settings ) ? $settings : [];

		$data = self::build_data_from_legacy_colors(
			isset( $settings['local_colors'] ) ? $settings['local_colors'] : [],
			isset( $settings['global_colors'] ) ? $settings['global_colors'] : []
		);

		$gradients = self::build_gradients_collection(
			isset( $settings['local_gradients'] ) ? $settings['local_gradients'] : [],
			isset( $settings['global_gradients'] ) ? $settings['global_gradients'] : []
		);

		if ( null !== $gradients ) {
			$data['collections'][] = $gradients;
		}

		$data['gradients_migrated'] = true;

		return self::normalize_data( $data );
	}

	/**
	 * Builds the "Gradients" collection from the legacy local and global gradients.
	 *
	 * Local and global gradients become gradient variables in one collection. Global gradients keep
	 * their id, so existing gradient references still resolve.
	 *
	 * @param array $local_gradients  List of arrays with id, name and config
	 * @param array $global_gradients List of arrays with id, name and config
	 *
	 * @return array|null The collection, or null when there is nothing to copy
	 */
	public static function build_gradients_collection( $local_gradients, $global_gradients ) {
		$variables = [];

		foreach ( [ (array) $local_gradients, (array) $global_gradients ] as $gradients ) {
			foreach ( $gradients as $gradient ) {
				if ( ! is_array( $gradient ) || empty( $gradient['config'] ) || ! is_array( $gradient['config'] ) ) {
					continue;
				}

				$index       = count( $variables ) + 1;
				$variables[] = [
					'id'        => ! empty( $gradient['id'] ) ? (string) $gradient['id'] : Utils::generate_uid( 'var' ),
					'name'      => ! empty( $gradient['name'] ) ? (string) $gradient['name'] : 'Gradient ' . $index,
					'type'      => 'gradient',
					'folder_id' => null,
					'config'    => array_values( $gradient['config'] ),
				];
			}
		}

		if ( empty( $variables ) ) {
			return null;
		}

		return [
			'id'        => Utils::generate_uid( 'col' ),
			'name'      => 'Gradients',
			'icon'      => 'gradient',
			'types'     => [ 'gradient' ],
			'modes'     => [],
			'folders'   => [],
			'variables' => $variables,
		];
	}

	/**
	 * Builds the variables data from the legacy local and global colors.
	 *
	 * Local colors become variables in the "Colors" collection, unsorted.
	 * Global colors keep their id and name so existing color references still resolve.
	 *
	 * @param array $local_colors  List of color strings
	 * @param array $global_colors List of arrays with id, name and color
	 *
	 * @return array
	 */
	public static function build_data_from_legacy_colors( $local_colors, $global_colors ) {
		$variables = [];

		foreach ( (array) $local_colors as $color ) {
			if ( ! is_string( $color ) || '' === trim( $color ) ) {
				continue;
			}

			$variables[] = [
				'id'        => Utils::generate_uid( 'var' ),
				'name'      => $color,
				'type'      => 'color',
				'folder_id' => null,
				'value'     => $color,
			];
		}

		foreach ( (array) $global_colors as $color ) {
			if ( ! is_array( $color ) || empty( $color['id'] ) ) {
				continue;
			}

			$variables[] = [
				'id'        => (string) $color['id'],
				'name'      => isset( $color['name'] ) ? (string) $color['name'] : (string) $color['id'],
				'type'      => 'color',
				'folder_id' => null,
				'value'     => isset( $color['color'] ) ? (string) $color['color'] : '',
			];
		}

		$collections = [];

		if ( ! empty( $variables ) ) {
			$collections[] = [
				'id'        => Utils::generate_uid( 'col' ),
				'name'      => 'Colors',
				'icon'      => 'palette',
				'types'     => [ 'color' ],
				'modes'     => [],
				'folders'   => [],
				'variables' => $variables,
			];
		}

		return self::normalize_data(
			[
				'migrated'    => true,
				'collections' => $collections,
			]
		);
	}

	/**
	 * Keeps a built-in icon name, or the known fields of an icon library value
	 *
	 * Mirrors normalizeIcon() in src/common/utils/variables.ts.
	 *
	 * @param mixed $icon
	 *
	 * @return string|array<string, string>
	 */
	private static function normalize_icon( $icon ) {
		if ( ! is_array( $icon ) ) {
			return is_string( $icon ) ? $icon : '';
		}

		if ( empty( $icon['name'] ) || ! is_string( $icon['name'] ) || ( empty( $icon['unicode'] ) && empty( $icon['svg'] ) ) ) {
			return '';
		}

		$value = [ 'name' => $icon['name'] ];

		if ( isset( $icon['type'] ) && 'svg' === $icon['type'] ) {
			$value['type'] = 'svg';
		}

		foreach ( [ 'family', 'unicode', 'svg' ] as $key ) {
			if ( isset( $icon[ $key ] ) && is_string( $icon[ $key ] ) && '' !== $icon[ $key ] ) {
				$value[ $key ] = $icon[ $key ];
			}
		}

		return $value;
	}

	/**
	 * Strips characters that could break out of a css declaration
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	public static function sanitize_css_value( $value ) {
		return trim( str_replace( [ ';', '{', '}', '<', '>' ], '', (string) $value ) );
	}
}
