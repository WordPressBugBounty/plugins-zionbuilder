<?php

namespace ZionBuilder\Elements\Concerns;

use ZionBuilder\Plugin;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * EnqueuesAssets trait
 *
 * Enqueues an element's own scripts and styles for the editor and the frontend, and prepares the script
 * data the editor needs.
 *
 * @package ZionBuilder
 */
trait EnqueuesAssets {
	/**
	 * Will enqueue all scripts and styles
	 *
	 * @return void
	 */
	public function enqueue_all_extra_scripts() {
		$this->do_enqueue_scripts();
		$this->do_enqueue_styles();
	}

	/**
	 * Enqueue Scripts
	 *
	 * Loads the scripts necessary for the current element
	 *
	 * @return void
	 */
	public function enqueue_scripts() {}

	/**
	 * Enqueues the element's frontend scripts, plus the animation script when the element has an appear animation.
	 *
	 * @return void
	 */
	public function do_enqueue_scripts() {
		// Check for animation
		$options = $this->options->get_model();
		if ( isset( $options['_advanced_options']['_appear_animation'] ) && ! empty( $options['_advanced_options']['_appear_animation'] ) ) {
			wp_enqueue_script( 'zionbuilder-animatejs' );
		}

		$this->enqueue_scripts();
	}

	/**
	 * Enqueue Styles
	 *
	 * Loads the style files necessary for the current element
	 *
	 * @return void
	 */
	public function enqueue_styles() {}

	/**
	 * Enqueues the element's frontend styles, plus the animation styles when the element has an appear animation.
	 *
	 * @return void
	 */
	public function do_enqueue_styles() {
		// Check for animation
		$options = $this->options->get_model();
		if ( isset( $options['_advanced_options']['_appear_animation'] ) && ! empty( $options['_advanced_options']['_appear_animation'] ) ) {
			wp_enqueue_style( 'zion-frontend-animations' );
		}

		$this->enqueue_styles();
	}

	/**
	 * Adds a script to the list of scripts that will be loaded in edit mode
	 *
	 * @param string $script_url The URL of the scripts. This must be a local url
	 *
	 * @return void
	 */
	public function enqueue_editor_script( $script_url ) {
		if ( ! in_array( $script_url, $this->editor_scripts, true ) ) {
			$this->editor_scripts[] = $script_url;
		}
	}

	/**
	 * Adds a script to the list of scripts that will be loaded in frontend.
	 * All scripts loaded this way will be subject of Plugin cache system.
	 * If you do not want this script to be cached by the plugin, use WP native
	 * enqueue functions
	 *
	 * @param string $script_url The URL of the scripts. This must be a local url
	 *
	 * @return void
	 */
	public function enqueue_element_script( $script_url ) {
		if ( ! in_array( $script_url, $this->element_scripts, true ) ) {
			$this->element_scripts[] = $script_url;
		}
	}

	/**
	 * Adds a style to the list of scripts that will be loaded in edit mode.
	 *
	 * @param string $style_url The URL of the scripts. This must be a local url
	 *
	 * @return void
	 */
	public function enqueue_editor_style( $style_url ) {
		// Dev mode: dist/ has no files (the dev server serves the stylesheet, or the element script injects it)
		$style_url = Plugin::instance()->scripts->get_dev_style_url( $style_url );

		if ( null !== $style_url && ! in_array( $style_url, $this->editor_styles, true ) ) {
			$this->editor_styles[] = $style_url;
		}
	}

	/**
	 * Adds a style URL to the list of styles that will be loaded in frontend.
	 * All styles loaded this way will be subject of Plugin cache system.
	 * If you do not want this style to be cached by the plugin, use WP native
	 * enqueue functions
	 *
	 * @param string $style_url The URL of the style. This must be a local url
	 *
	 * @return void
	 */
	public function enqueue_element_style( $style_url ) {
		// Dev mode: dist/ has no files (the dev server serves the stylesheet, or the element script injects it)
		$style_url = Plugin::instance()->scripts->get_dev_style_url( $style_url );

		if ( null !== $style_url && ! in_array( $style_url, $this->element_styles, true ) ) {
			$this->element_styles[] = $style_url;
		}
	}

	/**
	 * Returns the formatter script url
	 *
	 * @param string $handle      The script id/handle
	 * @param string $src         The script relative URL
	 * @param string $base_url    The script base URL
	 * @param string $content_url The script base URL
	 * @param string $ver         The script version
	 *
	 * @return string
	 */
	private function compile_script_url( $handle, $src, $base_url, $content_url, $ver ) {
		if ( ! preg_match( '|^(https?:)?//|', $src ) && ! ( $content_url && 0 === strpos( $src, $content_url ) ) ) {
			$src = $base_url . $src;
		}

		if ( ! empty( $ver ) ) {
			$src = add_query_arg( 'ver', $ver, $src );
		}

		/* This filter is documented in wp-includes/class.wp-scripts.php */
		return esc_url( apply_filters( 'script_loader_src', $src, $handle ) );
	}

	/**
	 * Returns the script dependency configuration
	 *
	 * @param \WP_Scripts $manager
	 *
	 * @return array<string, mixed>
	 */
	private function get_dependency_config( $manager ) {
		$scripts = [];

		// Set all scripts
		$manager->all_deps( $manager->queue );
		foreach ( $manager->to_do as $handle ) {
			// Don't proceed if the script was not registered
			if ( ! isset( $manager->registered[$handle] ) ) {
				continue;
			}

			$obj = $manager->registered[$handle];
			$src = $obj->src;

			if ( $src ) {
				$scripts[$handle] = $this->prepare_script_data( $handle, $obj, $manager );
			}
		}

		return $scripts;
	}

	/**
	 * Returns the element style urls
	 *
	 * @return array<string, array<string, string>>
	 */
	private function get_element_styles_for_editor() {
		global $wp_styles;

		// Preserve a copy of styles queue
		$old_queue  = $wp_styles->queue;
		$old_todo   = $wp_styles->to_do;
		$old_done   = $wp_styles->done;
		$old_groups = $wp_styles->groups;

		$wp_styles->queue  = [];
		$wp_styles->to_do  = [];
		$wp_styles->done   = [];
		$wp_styles->groups = [];

		$this->enqueue_styles();

		$scripts = $this->get_dependency_config( $wp_styles );

		$wp_styles->queue  = $old_queue;
		$wp_styles->to_do  = $old_todo;
		$wp_styles->done   = $old_done;
		$wp_styles->groups = $old_groups;

		// Add editor script
		foreach ( $this->editor_styles as $key => $element_style_url ) {
			$scripts[$this->get_type() . '-editor-style-' . $key] = [
				'src' => $element_style_url,
			];
		}

		foreach ( $this->element_styles as $key => $element_style_url ) {
			$scripts[$this->get_type() . '-element-style-' . $key] = [
				'src' => $element_style_url,
			];
		}

		return $scripts;
	}

	/**
	 * Get Editor Scripts
	 *
	 * Loads the scripts necessary for the current element in editor mode
	 *
	 * @return array<string, array<string, string>>
	 */
	public function get_element_scripts_for_editor() {
		global $wp_scripts;

		// Preserve a copy of wp scripts info
		$old_queue  = $wp_scripts->queue;
		$old_todo   = $wp_scripts->to_do;
		$old_done   = $wp_scripts->done;
		$old_groups = $wp_scripts->groups;

		// Reset scripts
		$wp_scripts->queue  = [];
		$wp_scripts->to_do  = [];
		$wp_scripts->done   = [];
		$wp_scripts->groups = [];
		$this->enqueue_scripts();
		$scripts = $this->get_dependency_config( $wp_scripts );

		// Put back script info
		$wp_scripts->queue  = $old_queue;
		$wp_scripts->to_do  = $old_todo;
		$wp_scripts->done   = $old_done;
		$wp_scripts->groups = $old_groups;

		// Add editor script
		foreach ( $this->editor_scripts as $key => $editor_script_url ) {
			$scripts[$this->get_type() . '-editor-script-' . $key] = [
				'src' => $editor_script_url,
			];
		}

		foreach ( $this->element_scripts as $key => $element_script_url ) {
			$scripts[$this->get_type() . '-element-script-' . $key] = [
				'src' => $element_script_url,
			];
		}

		return $scripts;
	}

	/**
	 * Returns the list of element scripts that are used in both editor and frontend
	 *
	 * @return array<int, string> The element scripts
	 */
	public function get_element_scripts() {
		return $this->element_scripts;
	}

	/**
	 * Returns the list of element styles that are used in both editor and frontend
	 *
	 * @return array<int, string> The element scripts
	 */
	public function get_element_styles() {
		return $this->element_styles;
	}

	/**
	 * Returns the scripts data
	 *
	 * @param string          $handle  The script id
	 * @param \_WP_Dependency $obj
	 * @param \WP_Scripts     $manager
	 *
	 * @return array<string, mixed>
	 */
	private function prepare_script_data( $handle, $obj, $manager ) {
		if ( null === $obj->ver ) {
			$ver = '';
		} else {
			$ver = $obj->ver ? $obj->ver : get_bloginfo( 'version' );
		}

		if ( isset( $manager->args[$handle] ) ) {
			$ver = $ver ? $ver . '&amp;' . $manager->args[$handle] : $manager->args[$handle];
		}

		return [
			'handle' => $handle,
			'src'    => $this->compile_script_url(
				$handle,
				$manager->registered[$handle]->src,
				$manager->base_url,
				$manager->content_url,
				$ver
			),

			'data'   => $manager->get_data( $handle, 'data' ),
			'before' => $manager->get_data( $handle, 'before' ),
			'after'  => $manager->get_data( $handle, 'after' ),
		];
	}
}
