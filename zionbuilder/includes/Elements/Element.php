<?php

namespace ZionBuilder\Elements;

use ZionBuilder\Utils;
use ZionBuilder\CSSClasses;
use ZionBuilder\Plugin;
use ZionBuilder\Options\Options;
use ZionBuilder\Icons;
use ZionBuilder\RenderAttributes;
use ZionBuilder\CustomCSS;
use ZionBuilder\SelectorMode;
use ZionBuilder\Elements\Concerns\EditorConfig;
use ZionBuilder\Elements\Concerns\RendersTags;
use ZionBuilder\Elements\Concerns\RendersElement;
use ZionBuilder\Elements\Concerns\EnqueuesAssets;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Element
 *
 * This is the base for each page builder element. All elements should extend this base class
 */
class Element {
	use EditorConfig;
	use RendersTags;
	use RendersElement;
	use EnqueuesAssets;



	/**
	 * Holds a reference to all provided properties
	 *
	 * @var array
	 */
	private static $provides = [];

	/**
	 * Element content
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $content = [];

	/**
	 * True when the element is a copy rendered by a repeater (PRO)
	 *
	 * @var bool
	 */
	public $is_clone = false;

	/**
	 * Inline SVG icons waiting to be printed, keyed by render tag id
	 *
	 * @var array<string, string>
	 */
	private $icon_svg_markup = [];

	/**
	 * Element model
	 *
	 * @var Options
	 */
	public $options = null;

	/**
	 * Element uid
	 *
	 * @var string
	 */
	public $uid = null;

	/**
	 * The element URL
	 *
	 * @var string
	 */
	protected $element_base_url = null;

	/**
	 * The element PATH
	 *
	 * @var string
	 */
	protected $element_base_path = null;

	/**
	 * Holds a reference to the element wrapper tag
	 *
	 * @var string The element wrapper tag
	 */
	protected $wrapper_tag = 'div';

	/**
	 * Holds a reference to the element style options tags
	 *
	 * @var array<string, array<string, mixed>> The element custom style options
	 */
	protected $registered_style_options = [];

	/**
	 * Adds extra data to element on render
	 *
	 * @var array<string, mixed>
	 */
	public $extra_render_data = [];

	/**
	 * Holds the render attributes class object
	 *
	 * @var RenderAttributes
	 */
	public $render_attributes = null;

	/**
	 * Holds the custom css class object
	 *
	 * @var CustomCSS
	 */
	public $custom_css = null;

	/**
	 * Holds a list of editor scripts URLs
	 *
	 * @var array<int, string>
	 */
	protected $editor_scripts = [];

	/**
	 * Holds a list of element scripts URLs
	 *
	 * @var array<int, string>
	 */
	protected $element_scripts = [];

	/**
	 * Holds a list of editor styles URLs
	 *
	 * @var array<int, string>
	 */
	protected $editor_styles = [];

	/**
	 * Holds a list of element styles URLs
	 *
	 * @var array<int, string>
	 */
	protected $element_styles = [];

	/**
	 * Holds a reference to the Element HTML id
	 *
	 * @var string
	 */
	protected $element_html_id = '';

	/**
	 * Holds a reference to all registered hooks
	 *
	 * @var array
	 */
	protected $hooks = [];

	public $data = [];

	// repeater
	public $element_css_selector = null;

	private $current_provides = [];

	/**
	 * Helper flag that is added when the element is rendered in editor mode from the server
	 *
	 * @var boolean
	 */
	public $is_server_render = false;

	/**
	 * Holds the body classes needed for rendering inside the builder
	 *
	 * @var array
	 */
	private $render_body_classes = [];

	/**
	 * Main class constructor
	 *
	 * @param array<string, mixed> $data The saved values for the current element
	 */
	final public function __construct( $data = [] ) {
		// Allow elements creators to hook here without rewriting construct
		$this->on_before_init( $data );

		// Set the element data if provided
		if ( ! empty( $data ) ) {
			$this->data = $data;
			$this->init_options();

			if ( isset( $data['uid'] ) ) {
				$this->uid = $data['uid'];
			}

			if ( isset( $data['content'] ) ) {
				$this->content = $data['content'];
			}

			// Setup helpers
			$model                   = isset( $data['options'] ) ? $data['options'] : [];
			$this->render_attributes = new RenderAttributes();
			$this->custom_css        = new CustomCSS();
			$this->options->set_data( $model, $this->render_attributes, $this->custom_css );

			// Set the custom css selector after we set the element options
			$this->custom_css->set_css_selector( $this->get_css_selector() );
		}

		// Allow elements creators to hook here without rewriting construct
		$this->on_after_init( $data );
	}

	/**
	 * Creates the element's options object from its registered schema.
	 * Registers the options schema the first time the element type is used, then sets $this->options.
	 *
	 * @return void
	 */
	public function init_options() {
		$element_type         = $this->get_type();
		$options_schema_id    = sprintf( 'zionbuilder\element\%s\options', $element_type );
		$is_schema_registered = Options::is_schema_registered( $options_schema_id );
		$this->options        = new Options( $options_schema_id );

		if ( ! $is_schema_registered ) {
			// Register element options. We only need them on class init with data
			$this->options( $this->options );

			// Trigger internal action
			$this->trigger( 'options/schema/set' );
		}
	}

	/**
	 * Register an action
	 *
	 * @param string                         $action_name The action name
	 * @param callable                       $callback    The callback to call when the action triggers
	 *
	 * @return void
	 */
	public function on( $action_name, $callback ) {
		if ( ! isset( $this->hooks[$action_name] ) ) {
			$this->hooks[$action_name] = [];
		}

		$this->hooks[$action_name][] = $callback;
	}

	/**
	 * Returns a new instance of this element, with its data merged with the given data.
	 *
	 * @param array $data Data merged over the current element data.
	 *
	 * @return Element
	 */
	public function get_clone( $data ) {
		$element_data = array_merge( $this->data, $data );
		return Plugin::instance()->elements_manager->get_element_instance_with_data( $element_data );
	}

	/**
	 * Calls all registered callbacks for the given action name
	 *
	 * @param string $action_name
	 *
	 * @return void
	 */
	public function trigger( $action_name ) {
		if ( isset( $this->hooks[$action_name] ) ) {
			foreach ( $this->hooks[$action_name] as $callback ) {
				call_user_func( $callback );
			}
		}
	}

	/**
	 * Registers the element options
	 *
	 * @param Options $options The Options instance
	 *
	 * @return void
	 */
	public function options( $options ) {}



	/**
	 * On init
	 *
	 * Allow the users to add their own initialization process without extending __construct
	 *
	 * @param array<string, mixed> $data The data for the element instance
	 *
	 * @return void
	 */
	public function on_after_init( $data = [] ) {}

	/**
	 * On before init
	 *
	 * Allow the users to add their own initialization process without extending __construct
	 *
	 * @param array<string, mixed> $data The data for the element instance
	 *
	 * @return void
	 */
	public function on_before_init( $data = [] ) {}







	/**
	 * Get Element Url
	 *
	 * Returns the url for the current element and the provide path
	 *
	 * @param string $path The path that will be appended to the element URL
	 *
	 * @return string
	 */
	final public function get_url( $path = '' ) {
		if ( null === $this->element_base_url ) {
			// set the base url
			$this->element_base_url = trailingslashit( Utils::get_file_url_from_path( $this->get_path() ) );
		}

		return esc_url( $this->element_base_url . wp_normalize_path( $path ) );
	}

	/**
	 * Get Element Path
	 *
	 * Returns the path for the current element and the provide path
	 *
	 * @param string $path The path that will be appended to the element base path
	 *
	 * @return string
	 */
	final public function get_path( $path = '' ) {
		if ( null === $this->element_base_path ) {
			$reflection_class = new \ReflectionClass( get_class( $this ) );
			// Set the base path
			$filename = $reflection_class->getFileName();
			if ( $filename ) {
				$this->element_base_path = trailingslashit( dirname( $filename ) );
			}
		}

		return $this->element_base_path . wp_normalize_path( $path );
	}

	/**
	 * Main render function that will be overridden by elements classes
	 *
	 * @param Options $options The element options instance
	 *
	 * @return void The method should print the element
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Child classes use the options
	/**
	 * Will render the element without the wrappers
	 *
	 * @return void
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Child classes can use the request

	/**
	 * @param mixed $options
	 *
	 * @return string
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Child classes use the options




	/**
	 * Get class name.
	 *
	 * Return the name of the current class.
	 * Used to instantiate elements with data.
	 *
	 * @return string The current class name
	 */
	final public function get_class_name() {
		return get_called_class();
	}
}
