<?php

namespace ZionBuilder;

use ZionBuilder\Elements\Style;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Theme Styles: base styles for plain HTML elements (body, headings, links, lists, buttons, forms…)
 *
 * They apply to themes made for Zion Builder (the Zion theme, Pro's themeless mode), which declare
 * `add_theme_support( 'zionbuilder-theme-styles' )`. There every selector is wrapped in `:where()`,
 * so element styles, classes and element type styles always win over them.
 *
 * Saved data: `{ version: 1, default_set: 'default', sets: [ { id: 'default', label, elements: { <target>: { styles } }, css } ] }`.
 * `default_set` is the id of the set that applies everywhere (always first in `sets`). Free has one set and
 * never changes it; Pro adds sets applied by conditions and can mark any of them as the default.
 *
 * @package ZionBuilder
 */
class ThemeStyles {
	const OPTION_KEY  = 'zionbuilder_theme_styles';
	const DEFAULT_SET = 'default';

	/**
	 * Remembers whether the global CSS was compiled with Theme Styles on or off
	 */
	const COMPILED_STATE_OPTION = 'zionbuilder_theme_styles_compiled';

	/**
	 * Holds a cached version of the saved data
	 *
	 * @var array<string, mixed>|null
	 */
	private static $cached_data = null;

	public function __construct() {
		add_action( 'wp_loaded', [ $this, 'maybe_recompile' ] );
		add_action( 'zionbuilder/site_mode/changed', [ $this, 'on_site_mode_changed' ] );

		// WordPress' own element styles would beat the zero specificity Theme Styles
		add_action( 'wp_enqueue_scripts', [ $this, 'dequeue_core_element_styles' ], 20 );
		add_filter( 'wp_theme_json_data_default', [ $this, 'remove_core_element_styles' ] );
	}

	/**
	 * Gives a site starter Theme Styles the first time it switches to the Zion theme or Themeless mode
	 *
	 * @param string $mode
	 *
	 * @return void
	 */
	public function on_site_mode_changed( $mode ) {
		if ( SiteSetup\SiteMode::MODE_THEME === $mode || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$default_set = self::get_default_set();

		// Never replace styles the user made
		if ( $default_set['elements'] || $default_set['css'] ) {
			return;
		}

		// Seed the default set in place: saving a default-only payload would delete the other sets
		$data = self::get_data();

		foreach ( $data['sets'] as $index => $set ) {
			if ( $data['default_set'] === $set['id'] ) {
				$data['sets'][ $index ]['elements'] = self::get_starter_elements();
			}
		}

		self::save( $data );
	}

	/**
	 * Returns true when Theme Styles are printed without a prefix, for a theme made for Zion Builder
	 *
	 * @return bool
	 */
	public static function is_unscoped() {
		return self::is_enabled() && '' === self::get_scope();
	}

	/**
	 * Returns the base resets Zion Builder applies to HTML elements inside `.zb` (images, media, headings, …)
	 *
	 * Printed before frontend.css. With other themes they keep their `.zb` prefix (0,1,1) so they beat the
	 * theme, as they always did. When Theme Styles are unprefixed they are wrapped in `:where()` (0,0,0),
	 * so the Theme Styles printed after them win. The last paragraph reset keeps its weight in both cases:
	 * the last paragraph of a text block never adds a bottom gap.
	 *
	 * @return string
	 */
	public static function get_base_css() {
		$rules    = [
			'img'               => 'display:inline-block;max-width:100%;height:auto;vertical-align:top',
			'iframe'            => 'max-width:100%;border:none',
			'video'             => 'width:100%;height:auto',
			'*'                 => 'box-sizing:border-box',
			'h1,h2,h3,h4,h5,h6' => 'padding-top:0;margin-top:0',
			'b,strong'          => 'font-weight:bold',
		];
		$unscoped = self::is_unscoped();
		$css      = '';

		foreach ( $rules as $selector => $declarations ) {
			$parts = array_map(
				function ( $part ) {
					return '.zb ' . $part;
				},
				explode( ',', $selector )
			);

			$css .= ( $unscoped ? ':where(' . implode( ',', $parts ) . ')' : implode( ',', $parts ) ) . '{' . $declarations . '}';
		}

		return $css . '.zb p:last-child{margin-bottom:0}';
	}

	/**
	 * Removes the button styles WordPress adds for classic themes (`.wp-block-button__link`, 0,1,0)
	 *
	 * @return void
	 */
	public function dequeue_core_element_styles() {
		if ( self::is_unscoped() ) {
			wp_dequeue_style( 'classic-theme-styles' );
		}
	}

	/**
	 * Removes the default element styles of WordPress' theme.json (`:root :where(.wp-element-button, …)`, 0,1,0),
	 * so the Theme Styles button applies to core buttons too
	 *
	 * @param \WP_Theme_JSON_Data $theme_json
	 *
	 * @return \WP_Theme_JSON_Data
	 */
	public function remove_core_element_styles( $theme_json ) {
		if ( ! self::is_unscoped() || ! class_exists( '\WP_Theme_JSON_Data' ) ) {
			return $theme_json;
		}

		$data = $theme_json->get_data();

		if ( ! isset( $data['styles']['elements'] ) || ! is_array( $data['styles']['elements'] ) ) {
			return $theme_json;
		}

		unset( $data['styles']['elements']['button'], $data['styles']['elements']['link'], $data['styles']['elements']['heading'] );

		return new \WP_Theme_JSON_Data( $data, 'default' );
	}

	/**
	 * Rebuilds the global CSS when Theme Styles were switched on or off since it was compiled:
	 * the active theme changed, or Pro's themeless mode was turned on or off
	 *
	 * @return void
	 */
	public function maybe_recompile() {
		$state = self::get_compiled_state();

		if ( get_option( self::COMPILED_STATE_OPTION, '0' ) === $state ) {
			return;
		}

		// Nothing to add or remove
		if ( ! self::get_default_set()['elements'] && ! self::get_default_set()['css'] ) {
			update_option( self::COMPILED_STATE_OPTION, $state );
			return;
		}

		Assets::compile_global_css();
	}

	/**
	 * Returns what the global CSS depends on: Theme Styles on or off, and their scope
	 *
	 * @return string
	 */
	private static function get_compiled_state() {
		return self::is_enabled() ? '1' . self::get_scope() : '0';
	}

	/**
	 * Returns true when the active theme is made for Zion Builder and uses Theme Styles as its base styles
	 *
	 * @return bool
	 */
	public static function theme_supports() {
		return current_theme_supports( 'zionbuilder-theme-styles' );
	}

	/**
	 * Returns true when Theme Styles are output on the site
	 *
	 * Pro turns them on for other themes through the `zionbuilder/theme_styles/enabled` filter.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) apply_filters( 'zionbuilder/theme_styles/enabled', self::theme_supports() );
	}

	/**
	 * Returns the prefix added before each target selector. Empty for themes made for Zion Builder.
	 *
	 * Pro sets `.zb ` when it enables Theme Styles for other themes.
	 *
	 * @return string
	 */
	public static function get_scope() {
		return (string) apply_filters( 'zionbuilder/theme_styles/scope', '' );
	}

	/**
	 * Returns the HTML elements Theme Styles can style, in the order the editor lists them
	 *
	 * @return array<int, array{id: string, label: string, group: string, selector: string}>
	 */
	public static function get_targets() {
		$targets = [
			// Typography
			[ 'body', esc_html__( 'Body', 'zionbuilder' ), 'typography', 'body' ],
			[ 'headings', esc_html__( 'All headings', 'zionbuilder' ), 'typography', 'h1, h2, h3, h4, h5, h6' ],
			[ 'h1', esc_html__( 'Heading 1', 'zionbuilder' ), 'typography', 'h1' ],
			[ 'h2', esc_html__( 'Heading 2', 'zionbuilder' ), 'typography', 'h2' ],
			[ 'h3', esc_html__( 'Heading 3', 'zionbuilder' ), 'typography', 'h3' ],
			[ 'h4', esc_html__( 'Heading 4', 'zionbuilder' ), 'typography', 'h4' ],
			[ 'h5', esc_html__( 'Heading 5', 'zionbuilder' ), 'typography', 'h5' ],
			[ 'h6', esc_html__( 'Heading 6', 'zionbuilder' ), 'typography', 'h6' ],
			[ 'p', esc_html__( 'Paragraph', 'zionbuilder' ), 'typography', 'p' ],
			[ 'a', esc_html__( 'Link', 'zionbuilder' ), 'typography', 'a:not(.zb-el-button)' ],
			[ 'strong', esc_html__( 'Bold text', 'zionbuilder' ), 'typography', 'strong, b' ],
			// Content
			[ 'lists', esc_html__( 'Lists', 'zionbuilder' ), 'content', 'ul, ol' ],
			[ 'li', esc_html__( 'List item', 'zionbuilder' ), 'content', 'li' ],
			[ 'blockquote', esc_html__( 'Quote', 'zionbuilder' ), 'content', 'blockquote' ],
			[ 'code', esc_html__( 'Inline code', 'zionbuilder' ), 'content', 'code, kbd' ],
			[ 'pre', esc_html__( 'Code block', 'zionbuilder' ), 'content', 'pre' ],
			[ 'hr', esc_html__( 'Separator', 'zionbuilder' ), 'content', 'hr' ],
			[ 'img', esc_html__( 'Image', 'zionbuilder' ), 'content', 'img' ],
			[ 'figcaption', esc_html__( 'Caption', 'zionbuilder' ), 'content', 'figcaption, .wp-caption-text' ],
			[ 'table', esc_html__( 'Table', 'zionbuilder' ), 'content', 'table' ],
			[ 'th', esc_html__( 'Table header cell', 'zionbuilder' ), 'content', 'th' ],
			[ 'td', esc_html__( 'Table cell', 'zionbuilder' ), 'content', 'td' ],
			// Interactive
			[ 'button', esc_html__( 'Button', 'zionbuilder' ), 'interactive', 'button, input[type="button"], input[type="submit"], input[type="reset"], .wp-element-button, .wp-block-button__link' ],
			[ 'input', esc_html__( 'Form field', 'zionbuilder' ), 'interactive', 'input:not([type="button"], [type="submit"], [type="reset"], [type="checkbox"], [type="radio"]), textarea, select' ],
			[ 'label', esc_html__( 'Form label', 'zionbuilder' ), 'interactive', 'label' ],
		];

		$targets = array_map(
			function ( $target ) {
				return [
					'id'       => $target[0],
					'label'    => $target[1],
					'group'    => $target[2],
					'selector' => $target[3],
				];
			},
			$targets
		);

		return apply_filters( 'zionbuilder/theme_styles/targets', $targets );
	}

	/**
	 * Returns the CSS selector of a target, wrapped in `:where()` and scoped
	 *
	 * @param string $selector The target's selector list
	 *
	 * @return string
	 */
	public static function get_target_selector( $selector ) {
		// The scope prefixes the content of the page (`.zb `), and the body is the element that contains it.
		// With a scope, body needs its own weight (0,0,2) to beat the theme's body rule
		if ( 'body' === $selector ) {
			return '' === self::get_scope() ? ':where(body)' : 'html body';
		}

		return self::get_scope() . ':where(' . $selector . ')';
	}

	/**
	 * Returns the saved data
	 *
	 * @return array<string, mixed>
	 */
	public static function get_data() {
		if ( null === self::$cached_data ) {
			self::$cached_data = self::normalize( get_option( self::OPTION_KEY, [] ) );
		}

		return self::$cached_data;
	}

	/**
	 * Returns the default set: the one that applies everywhere
	 *
	 * @return array{id: string, label: string, elements: array<string, mixed>, css: string, modes?: array<string, string>}
	 */
	public static function get_default_set() {
		$data = self::get_data();

		foreach ( $data['sets'] as $set ) {
			if ( $data['default_set'] === $set['id'] ) {
				return $set;
			}
		}

		return self::get_empty_set();
	}

	/**
	 * Saves the data and rebuilds the global CSS
	 *
	 * @param mixed $data Data sent by the editor, checked before it is saved
	 *
	 * @return bool
	 */
	public static function save( $data ) {
		// Documented in CSSClasses::save_classes()
		$data = apply_filters( 'zionbuilder/styles/before_save', self::normalize( $data ), self::get_data() );

		// Raw CSS needs the unfiltered_html capability. Without it the saved CSS of each set is kept.
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$saved_css = wp_list_pluck( self::get_data()['sets'], 'css', 'id' );

			foreach ( $data['sets'] as $index => $set ) {
				$data['sets'][ $index ]['css'] = isset( $saved_css[ $set['id'] ] ) ? $saved_css[ $set['id'] ] : '';
			}
		}

		$json = wp_json_encode( $data );

		// Autosaves send the whole data every time. Skip the rebuild when nothing changed.
		if ( $json === wp_json_encode( self::get_data() ) && false !== get_option( self::OPTION_KEY ) ) {
			return true;
		}

		$saved = update_option( self::OPTION_KEY, $data );

		if ( ! $saved ) {
			// The option still holds the previous data: forget the unpersisted payload
			// instead of caching it, and don't compile CSS from it.
			self::$cached_data = null;

			return false;
		}

		self::$cached_data = $data;

		Assets::compile_global_css();

		return true;
	}

	/**
	 * Returns the CSS of the default set, or an empty string when Theme Styles are off
	 *
	 * @return string
	 */
	public static function get_css() {
		$enabled = self::is_enabled();

		update_option( self::COMPILED_STATE_OPTION, self::get_compiled_state() );

		/**
		 * Fires when the global CSS is compiled, e.g. for Pro to compile its other style sets
		 *
		 * @param bool $enabled Whether Theme Styles are output
		 */
		do_action( 'zionbuilder/theme_styles/compile', $enabled );

		if ( ! $enabled ) {
			return '';
		}

		return self::get_set_css( self::get_default_set() );
	}

	/**
	 * Returns the CSS of one set
	 *
	 * @param array<string, mixed> $set
	 *
	 * @return string
	 */
	public static function get_set_css( $set ) {
		$css      = '';
		$elements = isset( $set['elements'] ) && is_array( $set['elements'] ) ? $set['elements'] : [];

		foreach ( self::get_targets() as $target ) {
			$config = isset( $elements[ $target['id'] ] ) ? $elements[ $target['id'] ] : null;

			if ( ! is_array( $config ) || empty( $config['styles'] ) || ! is_array( $config['styles'] ) ) {
				continue;
			}

			// Resolves dynamic data (e.g. global colors)
			$model = apply_filters( 'zionbuilder/options/model_parse', $config );

			$css .= Style::get_css_from_selector( [ self::get_target_selector( $target['selector'] ) ], $model );
		}

		if ( ! empty( $set['css'] ) && is_string( $set['css'] ) ) {
			$css .= $set['css'];
		}

		return $css;
	}

	/**
	 * Returns the styles of every set, for collecting Google Fonts
	 *
	 * @return array<int, mixed>
	 */
	public static function get_all_styles() {
		if ( ! self::is_enabled() ) {
			return [];
		}

		$data   = self::get_data();
		$styles = [];

		foreach ( $data['sets'] as $set ) {
			if ( is_array( $set ) && ! empty( $set['elements'] ) && is_array( $set['elements'] ) ) {
				$styles[] = $set['elements'];
			}
		}

		return $styles;
	}

	/**
	 * Starter element styles: readable defaults for the views the Theme Builder and the Zion theme render
	 *
	 * @return array<string, array{styles: array<string, mixed>}>
	 */
	public static function get_starter_elements() {
		$radius = [
			'border-top-left-radius'     => '6px',
			'border-top-right-radius'    => '6px',
			'border-bottom-right-radius' => '6px',
			'border-bottom-left-radius'  => '6px',
		];

		$elements = [
			'body'       => [
				'font-family' => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
				'font-size'   => '16px',
				'line-height' => '1.6',
				'color'       => '#1f1f1f',
			],
			'headings'   => [
				'font-weight'   => '700',
				'line-height'   => '1.2',
				'margin-top'    => '0',
				'margin-bottom' => '0.5em',
			],
			'h1'         => [ 'font-size' => '2.5rem' ],
			'h2'         => [ 'font-size' => '2rem' ],
			'h3'         => [ 'font-size' => '1.5rem' ],
			'h4'         => [ 'font-size' => '1.25rem' ],
			'h5'         => [ 'font-size' => '1.125rem' ],
			'h6'         => [ 'font-size' => '1rem' ],
			'p'          => [
				'margin-top'    => '0',
				'margin-bottom' => '1.25em',
			],
			'a'          => [
				'color' => '#2563eb',
			],
			'lists'      => [
				'margin-top'    => '0',
				'margin-bottom' => '1.25em',
				'padding-left'  => '1.5em',
			],
			'blockquote' => [
				'margin-left'  => '0',
				'margin-right' => '0',
				'padding-left' => '1.25em',
				'font-size'    => '1.125em',
				'border'       => [
					'left' => [
						'width' => '3px',
						'style' => 'solid',
						'color' => '#d4d4d4',
					],
				],
			],
			'code'       => [
				'font-family' => 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
				'font-size'   => '0.9em',
			],
			'pre'        => [
				'font-family'      => 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
				'background-color' => '#f5f5f5',
				'padding-top'      => '16px',
				'padding-right'    => '16px',
				'padding-bottom'   => '16px',
				'padding-left'     => '16px',
				'overflow'         => 'auto',
				'border-radius'    => $radius,
			],
			'table'      => [
				'width'           => '100%',
				'border-collapse' => 'collapse',
				'margin-bottom'   => '1.25em',
			],
			'th'         => [
				'text-align'     => 'left',
				'padding-top'    => '8px',
				'padding-right'  => '12px',
				'padding-bottom' => '8px',
				'padding-left'   => '12px',
				'border'         => [
					'bottom' => [
						'width' => '2px',
						'style' => 'solid',
						'color' => '#d4d4d4',
					],
				],
			],
			'td'         => [
				'padding-top'    => '8px',
				'padding-right'  => '12px',
				'padding-bottom' => '8px',
				'padding-left'   => '12px',
				'border'         => [
					'bottom' => [
						'width' => '1px',
						'style' => 'solid',
						'color' => '#e5e5e5',
					],
				],
			],
			'button'     => [
				'display'          => 'inline-block',
				'background-color' => '#111111',
				'color'            => '#ffffff',
				'font-weight'      => '600',
				'line-height'      => '1.2',
				'padding-top'      => '12px',
				'padding-right'    => '20px',
				'padding-bottom'   => '12px',
				'padding-left'     => '20px',
				'border-width'     => '0',
				'border-radius'    => $radius,
				'cursor'           => 'pointer',
			],
			'input'      => [
				'max-width'      => '100%',
				'padding-top'    => '10px',
				'padding-right'  => '12px',
				'padding-bottom' => '10px',
				'padding-left'   => '12px',
				'border'         => [
					'all' => [
						'width' => '1px',
						'style' => 'solid',
						'color' => '#d4d4d4',
					],
				],
				'border-radius'  => $radius,
			],
			'label'      => [
				'font-weight' => '500',
			],
		];

		$starter = [];

		foreach ( $elements as $target_id => $styles ) {
			$starter[ $target_id ] = [
				'styles' => [
					'default' => [
						'default' => array_filter(
							$styles,
							function ( $value ) {
								return [] !== $value;
							}
						),
					],
				],
			];
		}

		// Hover states
		$starter['a']['styles']['default'][':hover']      = [ 'color' => '#1d4ed8' ];
		$starter['button']['styles']['default'][':hover'] = [ 'background-color' => '#333333' ];

		return apply_filters( 'zionbuilder/theme_styles/starter_elements', $starter );
	}

	/**
	 * @return array{id: string, label: string, elements: array<string, mixed>, css: string}
	 */
	private static function get_empty_set() {
		return [
			'id'       => self::DEFAULT_SET,
			'label'    => esc_html__( 'Site default', 'zionbuilder' ),
			'elements' => [],
			'css'      => '',
		];
	}

	/**
	 * Brings saved or sent data to the current shape. The default set is always first.
	 *
	 * Free outputs only the default set. Other sets (Pro, applied by conditions) are kept as they are,
	 * so saving without Pro doesn't lose them.
	 *
	 * @param mixed $data
	 *
	 * @return array<string, mixed>
	 */
	private static function normalize( $data ) {
		$raw_sets = is_array( $data ) && isset( $data['sets'] ) && is_array( $data['sets'] ) ? $data['sets'] : [];
		$sets     = [];

		foreach ( $raw_sets as $set ) {
			if ( ! is_array( $set ) || ! isset( $set['id'] ) || ! is_string( $set['id'] ) ) {
				continue;
			}

			$id = sanitize_key( $set['id'] );

			if ( '' !== $id && ! isset( $sets[ $id ] ) ) {
				$sets[ $id ] = self::normalize_set( $set, $id );
			}
		}

		if ( empty( $sets ) ) {
			$sets[ self::DEFAULT_SET ] = self::get_empty_set();
		}

		// The set that applies everywhere: the marked one, else the original default set, else the first set
		$default_id = is_array( $data ) && isset( $data['default_set'] ) && is_string( $data['default_set'] ) ? sanitize_key( $data['default_set'] ) : '';

		if ( ! isset( $sets[ $default_id ] ) ) {
			$default_id = isset( $sets[ self::DEFAULT_SET ] ) ? self::DEFAULT_SET : (string) array_keys( $sets )[0];
		}

		$default = $sets[ $default_id ];
		unset( $sets[ $default_id ] );

		$normalized = [
			'version'     => 1,
			'default_set' => $default_id,
			'sets'        => array_merge( [ $default ], array_values( $sets ) ),
		];

		return apply_filters( 'zionbuilder/theme_styles/normalize', $normalized, $data );
	}

	/**
	 * Cleans a set. Conditions, priority and modes are Pro's; they're ignored while the set is the default one
	 *
	 * @param array<string, mixed> $set
	 * @param string               $id
	 *
	 * @return array{id: string, label: string, elements: array<string, mixed>, css: string, conditions: array<string, mixed>, priority: int|null, modes: array<string, string>}
	 */
	private static function normalize_set( $set, $id ) {
		$label      = isset( $set['label'] ) && is_string( $set['label'] ) ? sanitize_text_field( $set['label'] ) : '';
		$conditions = [];
		$modes      = [];

		// Variable modes the set uses: collection id => mode id (Pro)
		if ( ! empty( $set['modes'] ) && is_array( $set['modes'] ) ) {
			foreach ( $set['modes'] as $collection_id => $mode_id ) {
				if ( is_string( $collection_id ) && is_string( $mode_id ) && '' !== sanitize_key( $mode_id ) ) {
					$modes[ sanitize_text_field( $collection_id ) ] = sanitize_key( $mode_id );
				}
			}
		}

		foreach ( [ 'show_on', 'hide_on' ] as $key ) {
			if ( ! empty( $set['conditions'][ $key ] ) && is_array( $set['conditions'][ $key ] ) ) {
				$conditions[ $key ] = $set['conditions'][ $key ];
			}
		}

		return [
			'id'         => $id,
			'label'      => '' !== $label ? $label : ( self::DEFAULT_SET === $id ? esc_html__( 'Site default', 'zionbuilder' ) : $id ),
			'elements'   => isset( $set['elements'] ) && is_array( $set['elements'] ) ? self::clean_elements( $set['elements'] ) : [],
			'css'        => isset( $set['css'] ) && is_string( $set['css'] ) ? $set['css'] : '',
			'conditions' => $conditions,
			'priority'   => isset( $set['priority'] ) && is_numeric( $set['priority'] ) ? (int) $set['priority'] : null,
			'modes'      => $modes,
		];
	}

	/**
	 * Keeps only targets that have styles
	 *
	 * @param array<string, mixed> $elements
	 *
	 * @return array<string, array{styles: array<string, mixed>}>
	 */
	public static function clean_elements( $elements ) {
		$clean = [];

		foreach ( $elements as $target_id => $config ) {
			if ( is_string( $target_id ) && is_array( $config ) && ! empty( $config['styles'] ) && is_array( $config['styles'] ) ) {
				$clean[ $target_id ] = $config;
			}
		}

		return $clean;
	}
}
