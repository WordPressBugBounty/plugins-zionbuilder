<?php

namespace ZionBuilder\Elements\Concerns;

use ZionBuilder\Utils;
use ZionBuilder\Plugin;
use ZionBuilder\Options\Options;
use ZionBuilder\RenderAttributes;
use ZionBuilder\SelectorMode;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * RendersElement trait
 *
 * The render pipeline of an element: the render() and server_render() entry points, the before and after
 * render hooks, custom CSS, and the children and provide/inject mechanism.
 *
 * @package ZionBuilder
 */
trait RendersElement {
	/**
	 * Checks if the element can render. It must be implemented in child class
	 *
	 * @return boolean
	 */
	protected function can_render() {
		return true;
	}

	/**
	 * @return string
	 */
	public function css() {
		return '';
	}

	/**
	 * Renders the element. Every element must override this method and output its markup.
	 *
	 * @param Options $options The element options.
	 *
	 * @return void
	 *
	 * @throws \Exception When an element does not implement render().
	 */
	public function render( $options ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Base signature: elements override it and may use the argument
		// Show an error in development mode
		throw new \Exception( 'The Element should implement the render() method and it should return the element unique id.' );
	}

	/**
	 * Renders the element for a REST request: parses the request data into the options, then renders the element.
	 *
	 * @param mixed $request The REST request. The base class does not use it.
	 *
	 * @return void
	 */
	public function server_render( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Base signature: elements override it and may use the argument
		$this->options->parse_data();
		$this->render( $this->options );
	}

	/**
	 * Allows for functionality injection before rendering
	 *
	 * @param Options $options
	 *
	 * @return void
	 */
	public function before_render( $options ) {}

	/**
	 * Allows for functionality injection after rendering
	 *
	 * @param Options $options
	 *
	 * @return void
	 */
	public function after_render( $options ) {}

	/**
	 * Private render function that will be used by us to render the element
	 *
	 * @param array<string, mixed> $extra_render_data Extra data that will be used for element render
	 *
	 * @return void
	 */
	final public function render_element( $extra_render_data ) {
		// We need to parse data only on actual render
		$this->options->parse_data();

		if ( ! $this->element_is_allowed_render() ) {
			return;
		}

		do_action( 'zionbuilder/element/before_custom_render', $this );

		// Check to see if the element is hidden
		if ( ! $this->options->get_value( '_isVisible', true ) ) {
			return;
		}

		/**
		 * Allows you to create a different renderer
		 */
		$custom_renderer = apply_filters( 'zionbuilder/renderer/custom_renderer', null, $this );
		if ( $custom_renderer ) {
			$custom_renderer->render_element( $extra_render_data, $this );
		} else {
			$this->do_element_render( $extra_render_data );
		}

		$this->enqueue_all_extra_scripts();

		do_action( 'zionbuilder/element/after_custom_render', $this );
	}

	/**
	 * Returns the element's custom CSS, with [ELEMENT] replaced by the element's selector.
	 *
	 * @return string
	 */
	public function get_custom_css() {
		$custom_css = $this->options->get_value( '_advanced_options._custom_css' );

		if ( ! empty( $custom_css ) ) {
			return str_replace( '[ELEMENT]', SelectorMode::build_selector( $this->get_element_css_id() ), $custom_css );
		}

		return '';
	}

	/**
	 * Renders the element with its render tags, custom classes and attributes set up, and runs the before and after render hooks.
	 *
	 * @param array $extra_render_data Extra data passed by the caller to the render hooks.
	 *
	 * @return void
	 */
	final public function do_element_render( $extra_render_data ) {
		// Setup render tags custom css classes
		$this->apply_custom_classes_to_render_tags();

		// Setup render tags custom attributes
		$this->apply_custom_attributes_to_render_tags();

		$this->extra_render_data = $extra_render_data;

		$this->before_render( $this->options );
		do_action( 'zionbuilder/element/before_render', $this, $extra_render_data );

		$element_type_css_class = Utils::camel_case( $this->get_type() );

		// Add default class for element
		$this->render_attributes->add( 'wrapper', 'class', sprintf( 'zb-element zb-el-%s', $element_type_css_class ) );

		// Always add the uid as a class so frontend JS can find the node without an HTML id
		$this->render_attributes->add( 'wrapper', 'class', SelectorMode::get_element_class( $this->get_uid() ) );

		// If a custom ID is set, also add that class so CSS generated against it still matches
		$element_css_id = $this->get_element_css_id();
		if ( $element_css_id !== $this->get_uid() ) {
			$this->render_attributes->add( 'wrapper', 'class', SelectorMode::get_element_class( $element_css_id ) );
		}

		// Add animation attributes
		$appear_animation = $this->options->get_value( '_advanced_options._appear_animation', false );

		if ( ! empty( $appear_animation ) ) {
			$this->render_attributes->add( 'wrapper', 'class', 'ajs__element' );
			$this->render_attributes->add( 'wrapper', 'data-ajs-animation', $appear_animation );
		}

		// Add video BG (legacy background-video value or a video background layer)
		$wrapper_style_options    = $this->options->get_value( '_styles.wrapper.styles.default.default', [] );
		$background_video_options = self::get_background_video_options( $wrapper_style_options );

		if ( self::has_video_background( $background_video_options ) ) {
			wp_enqueue_script( 'zb-video' );
		}

		// Make sure the wrapper tag is actually a tag and not exploitable with xss attacks
		$wrapper_tag = wp_kses_post( $this->get_wrapper_tag( $this->options ) );
		$wrapper_tag = preg_replace( '/[^a-zA-Z0-9]/', '', $wrapper_tag );

		if ( ! $this->render_attributes->has_attribute( 'wrapper', 'id' ) ) {
			$wrapper_id = $this->get_wrapper_html_id();
			if ( ! empty( $wrapper_id ) ) {
				$this->render_attributes->add( 'wrapper', 'id', $wrapper_id, true );
			}
		}

		// Add wrapper attributes
		$attributes = $this->render_attributes->get_attributes_as_string( 'wrapper' );

		// Render element
		// The attributes are already escaped in RenderAttributes::get_attributes_as_string()
		printf( '<%s %s>', $wrapper_tag, $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput

		// Render video background
		self::render_video_background( $background_video_options );

		// Render element
		$this->render( $this->options );
		printf( '</%s>', $wrapper_tag ); // phpcs:ignore WordPress.Security.EscapeOutput -- Reduced to letters and digits above

		$this->after_render( $this->options );

		// Reset provides
		$this->reset_provides();
		do_action( 'zionbuilder/element/after_render', $this, $extra_render_data );
	}

	/**
	 * @return bool
	 */
	private function element_is_allowed_render() {
		// Check user generated render allowed
		if ( ! $this->can_render() ) {
			return false;
		}

		// Check element permissions settings
		$element_visibility = $this->options->get_value( '_advanced_options._element_visibility', 'all' );
		if ( 'logged_in' === $element_visibility && ! is_user_logged_in() ) {
			return false;
		} elseif ( 'logged_out' === $element_visibility && is_user_logged_in() ) {
			return false;
		}

		return apply_filters( 'zionbuilder/element/can_render', true, $this );
	}

	/**
	 * Render all children elements of the current element
	 *
	 * @return void
	 */
	public function render_children() {
		Plugin::$instance->renderer->render_children( $this->get_children() );
	}

	/**
	 * Returns the children HTML content
	 *
	 * @return string|false
	 */
	public function get_children_for_render() {
		ob_start();
		Plugin::$instance->renderer->render_children( $this->get_children() );
		return ob_get_clean();
	}

	/**
	 * Allows elements to pass data to nested children
	 *
	 * @param string $key The key used in provide/inject
	 * @param mixed $value The value provided
	 * @return void
	 */
	public function provide( $key, $value ) {
		if ( ! isset( self::$provides[$key] ) || ! is_array( self::$provides[$key] ) ) {
			self::$provides[$key] = [];
		}

		$this->current_provides[] = $key;
		self::$provides[$key][]   = $value;
	}

	/**
	 * Will return an injected value if it is set
	 *
	 * @param string $key
	 * @param mixed  $default_value Returned when nothing was provided for the key
	 * @return null|mixed
	 */
	public function inject( $key, $default_value = null ) {
		if ( isset( self::$provides[$key] ) && is_array( self::$provides[$key] ) && count( self::$provides[$key] ) > 0 ) {
			return end( self::$provides[$key] );
		}

		return $default_value;
	}

	/**
	 * Removes the values this element provided to its children during rendering.
	 *
	 * @return void
	 */
	public function reset_provides() {
		foreach ( $this->current_provides as $provide_key ) {
			array_pop( self::$provides[$provide_key] );
		}
	}

	/**
	 * Get Children
	 *
	 * Returns an array containing all children of this element.
	 * If the element can have multiple content areas ( for example tabs or accordions ) it will loop trough all areas
	 * and returns all it's children
	 *
	 * @return array<int, mixed>
	 */
	public function get_children() {
		$child_elements_data = [];

		if ( is_array( $this->content ) ) {
			foreach ( $this->content as $child_content_data ) {
				$child_elements_data[] = $child_content_data;
			}
		}

		return $child_elements_data;
	}
}
