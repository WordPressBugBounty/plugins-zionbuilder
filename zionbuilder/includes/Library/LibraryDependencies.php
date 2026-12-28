<?php

namespace ZionBuilder\Library;

use ZionBuilder\CSSClasses;
use ZionBuilder\Variables;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Dependency manifest for library packages (templates, pages, elements).
 *
 * An element refers to site-level things by id: global classes by uid (`_styles.{id}.classes`) and
 * variables by token (`var(--zb-var-{uid})`). A package carries the full config of every class and
 * variable it uses, so it keeps its look on a site that does not have them.
 *
 * On insert, each dependency is matched to the site: classes by uid, then by name with the same config;
 * a class with the same name and another config is imported as a copy (`card` -> `card-2`). Variables
 * are matched by collection, folder and slug; a missing variable is created in an "Imported" folder
 * (slugs are made unique within that folder).
 *
 * The collect() and resolve() methods are pure (site data in, data out) so they can be tested without WordPress.
 */
class LibraryDependencies {
	const KEY               = 'dependencies';
	const REPORT_KEY        = 'dependencies_report';
	const SITE_KEY          = 'dependencies_site';
	const IMPORTED_FOLDER   = 'Imported';
	const VARIABLE_TOKEN_RE = '/var\(--zb-var-([A-Za-z0-9_-]+)\)/';

	/**
	 * Collects the classes and variables a template tree uses (export).
	 *
	 * @param array $template_data The element tree.
	 * @param array $site_classes  Global classes (CSSClasses::get_classes()).
	 * @param array $site_variables Variables data (Variables::get_data()).
	 *
	 * @return array{classes: array<int, array<string, mixed>>, variables: array<int, array<string, mixed>>}
	 */
	public static function collect( $template_data, $site_classes, $site_variables ) {
		$class_uids    = [];
		$variable_uids = [];

		self::collect_class_uids( $template_data, $class_uids );
		self::collect_variable_uids( $template_data, $variable_uids );

		$classes = [];

		foreach ( $site_classes as $class ) {
			if ( isset( $class['uid'] ) && isset( $class_uids[ $class['uid'] ] ) ) {
				$classes[] = $class;
				// A class value may use a variable token: include those variables too.
				self::collect_variable_uids( $class, $variable_uids );
			}
		}

		$indexed = self::index_variables( $site_variables );

		self::expand_variable_closure( $variable_uids, $indexed );

		$variables = [];

		foreach ( $indexed as $uid => $variable ) {
			if ( ! isset( $variable_uids[ $uid ] ) ) {
				continue;
			}

			$variables[] = [
				'id'              => (string) $uid,
				'collection_name' => $variable['collection_name'],
				'collection_slug' => $variable['collection_slug'],
				'folder'          => $variable['folder'],
				'name'            => $variable['name'],
				'slug'            => $variable['slug'],
				'type'            => $variable['type'],
				'value'           => $variable['value'],
				'config'          => $variable['config'],
				'mode_values'     => $variable['mode_values'],
			];
		}

		return [
			'classes'   => $classes,
			'variables' => $variables,
		];
	}

	/**
	 * Matches a package's dependencies to the site and rewrites the template to the site's uids.
	 *
	 * @param array    $package       The package: template_data and dependencies.
	 * @param array    $site_classes  Global classes of the site.
	 * @param array    $site_variables Variables data of the site.
	 * @param callable $uid_factory   Returns a new unique uid.
	 *
	 * @return array{template_data: mixed, classes: array, variables: array, report: array, changed: bool}
	 */
	public static function resolve( $package, $site_classes, $site_variables, $uid_factory ) {
		$dependencies = isset( $package[ self::KEY ] ) && is_array( $package[ self::KEY ] ) ? $package[ self::KEY ] : [];
		$template     = isset( $package['template_data'] ) ? $package['template_data'] : [];

		$report = [
			'classes'   => [],
			'variables' => [],
		];

		$result = [
			'template_data' => $template,
			'classes'       => $site_classes,
			'variables'     => $site_variables,
			'report'        => $report,
			'changed'       => false,
		];

		if ( empty( $dependencies['classes'] ) && empty( $dependencies['variables'] ) ) {
			return $result;
		}

		// Variables first: a class value may use a variable token
		$variables_result    = self::resolve_variables( $dependencies, $site_variables, $uid_factory );
		$uid_map             = $variables_result['uid_map'];
		$report['variables'] = $variables_result['report'];

		$classes_result    = self::resolve_classes( isset( $dependencies['classes'] ) ? $dependencies['classes'] : [], $site_classes, $variables_result['uid_map'] );
		$uid_map           = array_merge( $uid_map, $classes_result['uid_map'] );
		$report['classes'] = $classes_result['report'];

		$rewritten = self::rewrite_uids( $template, $uid_map );

		$result['template_data'] = $rewritten;
		$result['classes']       = $classes_result['classes'];
		$result['variables']     = $variables_result['variables'];
		$result['report']        = $report;
		$result['changed']       = $classes_result['changed'] || $variables_result['changed'];

		return $result;
	}

	/**
	 * Exports the dependencies of a template from the current site.
	 *
	 * @param array $template_data
	 *
	 * @return array
	 */
	public static function export_dependencies( $template_data ) {
		return self::collect( $template_data, CSSClasses::get_classes(), Variables::get_data() );
	}

	/**
	 * Resolves a package against the current site and saves the classes and variables it creates.
	 *
	 * @param array $package
	 *
	 * @return array The package with template_data rewritten, the report under REPORT_KEY and, when
	 *               something was created, the site classes and variables under SITE_KEY.
	 */
	public static function import_dependencies( $package ) {
		$resolved = self::resolve( $package, CSSClasses::get_classes(), Variables::get_data(), [ __CLASS__, 'generate_uid' ] );

		if ( $resolved['changed'] ) {
			if ( $resolved['variables'] !== Variables::get_data() ) {
				Variables::save_data( $resolved['variables'] );
			}

			if ( $resolved['classes'] !== CSSClasses::get_classes() ) {
				CSSClasses::save_classes( $resolved['classes'] );
			}
		}

		$package['template_data']    = $resolved['template_data'];
		$package[ self::REPORT_KEY ] = $resolved['report'];

		// The editor keeps its own copy of the classes and variables (and saves it with the page).
		// When something was created, send the new lists. Otherwise send only the definitions the
		// inserted content uses: another editor may have created them after this editor loaded, and
		// without them the editor would miss them and its next page save could remove them.
		if ( $resolved['changed'] ) {
			$package[ self::SITE_KEY ] = [
				'classes'   => CSSClasses::get_classes(),
				'variables' => Variables::get_data(),
			];
		} else {
			$package[ self::SITE_KEY ] = self::site_subset_for_template(
				$resolved['template_data'],
				$resolved['classes'],
				$resolved['variables']
			);
		}

		return $package;
	}

	/**
	 * @return string
	 */
	public static function generate_uid() {
		return 'zl' . substr( md5( uniqid( '', true ) ), 0, 10 );
	}

	/**
	 * An empty collection named like the one a variable came from
	 *
	 * @param array    $dependency A variable dependency.
	 * @param callable $uid_factory
	 *
	 * @return array<string, mixed>
	 */
	private static function create_collection( $dependency, $uid_factory ) {
		$name = ! empty( $dependency['collection_name'] ) ? $dependency['collection_name'] : self::IMPORTED_FOLDER;

		return [
			'id'        => call_user_func( $uid_factory ),
			'name'      => $name,
			'slug'      => ! empty( $dependency['collection_slug'] ) ? $dependency['collection_slug'] : strtolower( $name ),
			'types'     => [],
			'modes'     => [],
			'folders'   => [],
			'variables' => [],
		];
	}

	/**
	 * @param array $dependencies Package dependencies: classes and variables.
	 * @param array $site_variables Variables data.
	 * @param callable $uid_factory
	 *
	 * @return array{variables: array, uid_map: array<string, string>, report: array, changed: bool}
	 */
	private static function resolve_variables( $dependencies, $site_variables, $uid_factory ) {
		$variables         = $site_variables;
		$uid_map           = [];
		$report            = [];
		$changed           = false;
		$created_positions = [];
		$wanted            = isset( $dependencies['variables'] ) && is_array( $dependencies['variables'] ) ? $dependencies['variables'] : [];

		foreach ( $wanted as $dependency ) {
			if ( ! is_array( $dependency ) || empty( $dependency['id'] ) || empty( $dependency['slug'] ) ) {
				continue;
			}

			$collection_index = self::find_collection_index( $variables, isset( $dependency['collection_slug'] ) ? $dependency['collection_slug'] : '' );
			$created_action   = 'created';
			$match_existing   = true;

			if ( null === $collection_index && ! empty( $variables['collections'] ) ) {
				// No collection with that name on this site: create the variable in the first
				// collection without reusing an unrelated same-slug variable from it.
				$collection_index = 0;
				$created_action   = 'created_in_other_collection';
				$match_existing   = false;
			} elseif ( null === $collection_index ) {
				// A site without collections gets the item's collection
				$variables['collections'][] = self::create_collection( $dependency, $uid_factory );
				$collection_index           = count( $variables['collections'] ) - 1;
				$match_existing             = false;
			}

			$collection = $variables['collections'][ $collection_index ];

			// The same slug may exist in several folders: only a variable in the same source
			// folder is the same variable. Packages without a folder key keep slug-only matching.
			$match_folder = array_key_exists( 'folder', $dependency );
			$existing     = $match_existing ? self::find_variable_in_collection( $collection, $dependency['slug'], $match_folder ? $dependency['folder'] : null, $match_folder ) : null;

			if ( null !== $existing ) {
				$uid_map[ $dependency['id'] ] = $existing['id'];
				$report[]                     = [
					'name'   => $dependency['name'],
					'action' => 'matched',
				];
				continue;
			}

			$folder_id = self::ensure_imported_folder( $variables, $collection_index, $uid_factory );
			$new_id    = call_user_func( $uid_factory );

			$variables['collections'][ $collection_index ]['variables'][] = [
				'id'          => $new_id,
				'name'        => $dependency['name'],
				'slug'        => self::unique_variable_slug( $variables['collections'][ $collection_index ], $folder_id, $dependency['slug'] ),
				'type'        => isset( $dependency['type'] ) ? $dependency['type'] : 'color',
				'folder_id'   => $folder_id,
				'value'       => isset( $dependency['value'] ) ? $dependency['value'] : null,
				'config'      => isset( $dependency['config'] ) ? $dependency['config'] : [],
				'mode_values' => isset( $dependency['mode_values'] ) ? $dependency['mode_values'] : [],
			];

			$created_positions[]          = [ $collection_index, count( $variables['collections'][ $collection_index ]['variables'] ) - 1 ];
			$uid_map[ $dependency['id'] ] = $new_id;
			$changed                      = true;
			$report[]                     = [
				'name'   => $dependency['name'],
				'action' => $created_action,
			];
		}

		// A created definition may reference another imported variable (v1 -> v2): remap those
		// tokens now that the map is complete.
		foreach ( $created_positions as $position ) {
			$entry = $variables['collections'][ $position[0] ]['variables'][ $position[1] ];
			$variables['collections'][ $position[0] ]['variables'][ $position[1] ] = self::rewrite_variable_tokens( $entry, $uid_map );
		}

		return [
			'variables' => $variables,
			'uid_map'   => $uid_map,
			'report'    => $report,
			'changed'   => $changed,
		];
	}

	/**
	 * @param array $wanted_classes Classes of the package.
	 * @param array $site_classes
	 * @param array<string, string> $variable_uid_map Package variable uid => site variable uid.
	 *
	 * @return array{classes: array, uid_map: array<string, string>, report: array, changed: bool}
	 */
	private static function resolve_classes( $wanted_classes, $site_classes, $variable_uid_map = [] ) {
		$classes         = array_values( $site_classes );
		$uid_map         = [];
		$report          = [];
		$changed         = false;
		$added_positions = [];

		$site_uids = array_column( $classes, 'uid' );
		$site_ids  = array_column( $classes, 'id' );

		foreach ( $wanted_classes as $wanted ) {
			if ( ! is_array( $wanted ) || empty( $wanted['uid'] ) || empty( $wanted['id'] ) ) {
				continue;
			}

			$name = $wanted['id'];

			// Same uid: it is the same class
			if ( in_array( $wanted['uid'], $site_uids, true ) ) {
				$report[] = [
					'name'   => $name,
					'uid'    => $wanted['uid'],
					'action' => 'reused',
				];
				continue;
			}

			$same_name = self::find_class_by_id( $classes, $name );

			if ( null !== $same_name && self::canonical( $same_name ) === self::canonical( $wanted ) ) {
				$uid_map[ $wanted['uid'] ] = $same_name['uid'];
				$report[]                  = [
					'name'   => $name,
					'uid'    => $same_name['uid'],
					'action' => 'matched',
				];
				continue;
			}

			// The uid is free here (the uid check above). Elements keep pointing at it, so a copy keeps the uid.
			$copy = $wanted;

			if ( null !== $same_name ) {
				// Different config under the same name: import as a copy (card -> card-2)
				$copy['id'] = self::unique_class_name( $name, $site_ids );
				$action     = 'copied';

				// The Class manager lists classes by name: a copy named like the site class would show twice
				if ( ! isset( $copy['name'] ) || $copy['name'] === $name ) {
					$copy['name'] = $copy['id'];
				}
			} else {
				$action = 'created';
			}

			$classes[]         = $copy;
			$added_positions[] = count( $classes ) - 1;
			$site_uids[]       = $copy['uid'];
			$site_ids[]        = $copy['id'];
			$changed           = true;
			$entry             = [
				'name'   => $name,
				'as'     => $copy['id'],
				'uid'    => $copy['uid'],
				'action' => $action,
			];

			// Lets the editor offer "use mine" / "replace" for a copy
			if ( null !== $same_name ) {
				$entry['existing_uid'] = $same_name['uid'];
			}

			$report[] = $entry;
		}

		// A copied class may reference an imported variable (v1 -> v2): remap those tokens now
		// that the variable map is complete. Class uids are left alone on purpose: a copy keeps
		// the uid the inserted elements use.
		foreach ( $added_positions as $position ) {
			$classes[ $position ] = self::rewrite_variable_tokens( $classes[ $position ], $variable_uid_map );
		}

		return [
			'classes' => $classes,
			'uid_map' => $uid_map,
			'report'  => $report,
			'changed' => $changed,
		];
	}

	/**
	 * Replaces class uids and variable uids in the template tree. Matches whole values only.
	 *
	 * @param mixed                   $template_data
	 * @param array<string, string>   $uid_map Package uid => site uid
	 *
	 * @return mixed
	 */
	private static function rewrite_uids( $template_data, $uid_map ) {
		if ( empty( $uid_map ) ) {
			return $template_data;
		}

		$json = self::wp_json_encode_compat( $template_data );

		// One pass: sequential replacements would also rewrite values produced by earlier
		// mappings, so a swap (a -> b, b -> a) would end with both tokens pointing at one id.
		$replacements = [];

		foreach ( $uid_map as $from => $to ) {
			if ( (string) $from === (string) $to ) {
				continue;
			}

			// Class uids are whole JSON strings; variable uids are inside var(--zb-var-{uid})
			$replacements[ '"' . $from . '"' ]         = '"' . $to . '"';
			$replacements[ '--zb-var-' . $from . ')' ] = '--zb-var-' . $to . ')';
		}

		if ( ! empty( $replacements ) ) {
			$json = strtr( $json, $replacements );
		}

		return json_decode( $json, true );
	}

	/**
	 * Replaces variable tokens (var(--zb-var-{uid})) in one pass.
	 *
	 * @param mixed $data
	 * @param array<string, string> $variable_map Package variable uid => site variable uid.
	 *
	 * @return mixed
	 */
	private static function rewrite_variable_tokens( $data, $variable_map ) {
		$replacements = [];

		foreach ( $variable_map as $from => $to ) {
			if ( (string) $from === (string) $to ) {
				continue;
			}

			$replacements[ '--zb-var-' . $from . ')' ] = '--zb-var-' . $to . ')';
		}

		if ( empty( $replacements ) ) {
			return $data;
		}

		return json_decode( strtr( self::wp_json_encode_compat( $data ), $replacements ), true );
	}

	/**
	 * Adds the variables referenced by the given variable definitions (value, config, mode
	 * values) to the uid set, following the chain until nothing new is found. Visited ids keep
	 * alias cycles from looping forever.
	 *
	 * @param array $variable_uids Uid set, changed in place.
	 * @param array $indexed Variables by uid (index_variables()).
	 *
	 * @return void
	 */
	private static function expand_variable_closure( &$variable_uids, $indexed ) {
		$visited = [];

		do {
			$progress = false;

			foreach ( $variable_uids as $uid => $used ) {
				if ( isset( $visited[ $uid ] ) ) {
					continue;
				}

				$visited[ $uid ] = true;

				if ( ! isset( $indexed[ $uid ] ) ) {
					continue;
				}

				$before = count( $variable_uids );

				self::collect_variable_uids(
					[
						$indexed[ $uid ]['value'],
						$indexed[ $uid ]['config'],
						$indexed[ $uid ]['mode_values'],
					],
					$variable_uids
				);

				if ( count( $variable_uids ) > $before ) {
					$progress = true;
				}
			}
		} while ( $progress );
	}

	/**
	 * The classes and variables the given template uses, for editors that already have the
	 * rest (nothing was created, but the editor may still miss these).
	 *
	 * @param mixed $template_data
	 * @param array $classes
	 * @param array $variables
	 *
	 * @return array{classes: array, variables: array}
	 */
	private static function site_subset_for_template( $template_data, $classes, $variables ) {
		$class_uids    = [];
		$variable_uids = [];

		self::collect_class_uids( $template_data, $class_uids );
		self::collect_variable_uids( $template_data, $variable_uids );

		$subset_classes = [];

		foreach ( $classes as $class ) {
			if ( isset( $class['uid'] ) && isset( $class_uids[ $class['uid'] ] ) ) {
				$subset_classes[] = $class;
				self::collect_variable_uids( $class, $variable_uids );
			}
		}

		self::expand_variable_closure( $variable_uids, self::index_variables( $variables ) );

		$subset = [ 'collections' => [] ];

		foreach ( isset( $variables['collections'] ) ? $variables['collections'] : [] as $collection ) {
			$needed = [];

			foreach ( isset( $collection['variables'] ) ? $collection['variables'] : [] as $variable ) {
				if ( isset( $variable['id'] ) && isset( $variable_uids[ $variable['id'] ] ) ) {
					$needed[] = $variable;
				}
			}

			if ( empty( $needed ) ) {
				continue;
			}

			$copy              = $collection;
			$copy['variables'] = $needed;

			$subset['collections'][] = $copy;
		}

		return [
			'classes'   => $subset_classes,
			'variables' => $subset,
		];
	}

	/**
	 * @param mixed $node
	 * @param array $uids Set of class uids (keys)
	 *
	 * @return void
	 */
	private static function collect_class_uids( $node, &$uids ) {
		if ( ! is_array( $node ) ) {
			return;
		}

		foreach ( $node as $key => $child ) {
			if ( '_styles' === $key && is_array( $child ) ) {
				foreach ( $child as $style ) {
					if ( is_array( $style ) && isset( $style['classes'] ) && is_array( $style['classes'] ) ) {
						foreach ( $style['classes'] as $uid ) {
							if ( is_string( $uid ) ) {
								$uids[ $uid ] = true;
							}
						}
					}
				}
			}

			self::collect_class_uids( $child, $uids );
		}
	}

	/**
	 * @param mixed $node
	 * @param array $uids Set of variable uids (keys)
	 *
	 * @return void
	 */
	private static function collect_variable_uids( $node, &$uids ) {
		if ( is_string( $node ) ) {
			if ( preg_match_all( self::VARIABLE_TOKEN_RE, $node, $matches ) ) {
				foreach ( $matches[1] as $uid ) {
					$uids[ $uid ] = true;
				}
			}

			return;
		}

		if ( is_array( $node ) ) {
			foreach ( $node as $child ) {
				self::collect_variable_uids( $child, $uids );
			}
		}
	}

	/**
	 * Flattens the site variables by uid, with the collection and folder names.
	 *
	 * @param array $variables
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function index_variables( $variables ) {
		$index = [];

		foreach ( isset( $variables['collections'] ) ? $variables['collections'] : [] as $collection ) {
			$folders = [];

			foreach ( isset( $collection['folders'] ) ? $collection['folders'] : [] as $folder ) {
				$folders[ $folder['id'] ] = $folder['name'];
			}

			foreach ( isset( $collection['variables'] ) ? $collection['variables'] : [] as $variable ) {
				$index[ $variable['id'] ] = [
					'collection_name' => $collection['name'],
					'collection_slug' => $collection['slug'],
					'folder'          => isset( $variable['folder_id'] ) && isset( $folders[ $variable['folder_id'] ] ) ? $folders[ $variable['folder_id'] ] : null,
					'name'            => $variable['name'],
					'slug'            => $variable['slug'],
					'type'            => isset( $variable['type'] ) ? $variable['type'] : 'color',
					'value'           => isset( $variable['value'] ) ? $variable['value'] : null,
					'config'          => isset( $variable['config'] ) ? $variable['config'] : [],
					'mode_values'     => isset( $variable['mode_values'] ) ? $variable['mode_values'] : [],
				];
			}
		}

		return $index;
	}

	/**
	 * @param array  $variables
	 * @param string $slug
	 *
	 * @return int|null
	 */
	private static function find_collection_index( $variables, $slug ) {
		foreach ( isset( $variables['collections'] ) ? $variables['collections'] : [] as $index => $collection ) {
			if ( isset( $collection['slug'] ) && $collection['slug'] === $slug ) {
				return $index;
			}
		}

		return null;
	}

	/**
	 * @param array       $collection
	 * @param string      $slug
	 * @param string|null $folder Source folder name. Null matches variables without a folder.
	 * @param bool        $match_folder False keeps the previous slug-only matching (old packages).
	 *
	 * @return array|null
	 */
	private static function find_variable_in_collection( $collection, $slug, $folder = null, $match_folder = true ) {
		$folders = [];

		foreach ( isset( $collection['folders'] ) ? $collection['folders'] : [] as $folder_entry ) {
			if ( isset( $folder_entry['id'] ) ) {
				$folders[ $folder_entry['id'] ] = isset( $folder_entry['name'] ) ? $folder_entry['name'] : null;
			}
		}

		foreach ( isset( $collection['variables'] ) ? $collection['variables'] : [] as $variable ) {
			if ( ! isset( $variable['slug'] ) || $variable['slug'] !== $slug ) {
				continue;
			}

			if ( ! $match_folder ) {
				return $variable;
			}

			$variable_folder = isset( $variable['folder_id'] ) && isset( $folders[ $variable['folder_id'] ] ) ? $folders[ $variable['folder_id'] ] : null;

			if ( $variable_folder === $folder ) {
				return $variable;
			}
		}

		return null;
	}

	/**
	 * Next free slug within a folder: primary -> primary-2 -> primary-3
	 *
	 * @param array  $collection
	 * @param string $folder_id
	 * @param string $slug
	 *
	 * @return string
	 */
	private static function unique_variable_slug( $collection, $folder_id, $slug ) {
		$taken = [];

		foreach ( isset( $collection['variables'] ) ? $collection['variables'] : [] as $variable ) {
			if ( ! isset( $variable['slug'] ) ) {
				continue;
			}

			$variable_folder = isset( $variable['folder_id'] ) ? $variable['folder_id'] : null;

			if ( $variable_folder === $folder_id ) {
				$taken[] = $variable['slug'];
			}
		}

		if ( ! in_array( $slug, $taken, true ) ) {
			return $slug;
		}

		$n = 2;

		while ( in_array( $slug . '-' . $n, $taken, true ) ) {
			++$n;
		}

		return $slug . '-' . $n;
	}

	/**
	 * Returns the id of the "Imported" folder in a collection, creating it when missing
	 *
	 * @param array    $variables Changed in place.
	 * @param int      $collection_index
	 * @param callable $uid_factory
	 *
	 * @return string
	 */
	private static function ensure_imported_folder( &$variables, $collection_index, $uid_factory ) {
		foreach ( $variables['collections'][ $collection_index ]['folders'] as $folder ) {
			if ( self::IMPORTED_FOLDER === $folder['name'] ) {
				return $folder['id'];
			}
		}

		$id = call_user_func( $uid_factory );

		$variables['collections'][ $collection_index ]['folders'][] = [
			'id'   => $id,
			'name' => self::IMPORTED_FOLDER,
		];

		return $id;
	}

	/**
	 * @param array $classes
	 * @param string $id
	 *
	 * @return array|null
	 */
	private static function find_class_by_id( $classes, $id ) {
		foreach ( $classes as $class ) {
			if ( isset( $class['id'] ) && $class['id'] === $id ) {
				return $class;
			}
		}

		return null;
	}

	/**
	 * Next free name: card -> card-2 -> card-3
	 *
	 * @param string $name
	 * @param array  $taken
	 *
	 * @return string
	 */
	private static function unique_class_name( $name, $taken ) {
		$n = 2;

		while ( in_array( $name . '-' . $n, $taken, true ) ) {
			++$n;
		}

		return $name . '-' . $n;
	}

	/**
	 * Canonical JSON of a class without its identity keys (uid, id), for comparing configs.
	 *
	 * @param array $config
	 *
	 * @return string
	 */
	private static function canonical( $config ) {
		unset( $config['uid'], $config['id'] );

		return self::wp_json_encode_compat( self::sort_recursive( $config ) );
	}

	/**
	 * @param mixed $value
	 *
	 * @return mixed
	 */
	private static function sort_recursive( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $value as $key => $child ) {
			$value[ $key ] = self::sort_recursive( $child );
		}

		ksort( $value );

		return $value;
	}

	/**
	 * @param mixed $value
	 *
	 * @return string
	 */
	private static function wp_json_encode_compat( $value ) {
		return function_exists( 'wp_json_encode' ) ? wp_json_encode( $value ) : json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- fallback outside WordPress (tests)
	}
}
