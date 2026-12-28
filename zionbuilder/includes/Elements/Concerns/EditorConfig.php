<?php

namespace ZionBuilder\Elements\Concerns;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * EditorConfig trait
 *
 * Metadata and editor configuration for an element: the name, category, icon and keywords shown in the
 * builder, the options and styles sent to the editor, and the placeholder and admin info text.
 *
 * @package ZionBuilder
 */
trait EditorConfig {
	/**
	 * Get Type
	 *
	 * Will return the element nice name
	 *
	 * @return string
	 */
	public function get_type() {
		$element_class = $this->get_class_name();
		throw new \Exception( 'The Element should implement the get_type() method and it should return the element unique id. Found in ' . esc_html( $element_class ) );
	}

	/**
	 * Is wrapper
	 *
	 * Returns true if the element can contain other elements ( f.e. section, column )
	 *
	 * @return boolean The element icon
	 */
	public function is_wrapper() {
		return false;
	}

	/**
	 * Dynamic options form
	 *
	 * Using this method you can have dynamically created options.
	 * This must be used in conjunction with the wp_widget option type
	 *
	 * @return string The list of options to send to editor
	 */
	public function dynamic_options_form() {
		return 'The dynamic_options_form() method must be implemented in child class';
	}

	/**
	 * Get Category
	 *
	 * Will return the element category
	 *
	 * @return string
	 */
	public function get_category() {
		return 'content';
	}

	/**
	 * Get Name
	 *
	 * Will return the element nice name
	 *
	 * @return string
	 */
	public function get_name() {
		$element_class = $this->get_class_name();
		throw new \Exception( 'The Element should implement the get_name() method and it should return the element name. Found in ' . esc_html( $element_class ) );
	}

	/**
	 * Get icon
	 *
	 * Will return the element icon
	 *
	 * @return string
	 */
	public function get_element_icon() {
		return '';
	}

	/**
	 * Get Keywords
	 *
	 * Will return the list of keywords for the current element
	 *
	 * @return array<string> The keywords list
	 */
	public function get_keywords() {
		return [];
	}

	/**
	 * Get Element Image
	 *
	 * Will return the element Image
	 *
	 * @return string
	 */
	public function get_element_image() {
		$image = '';
		if ( is_file( $this->get_path( 'icon.png' ) ) ) {
			$image = $this->get_url( 'icon.png' );
		} elseif ( is_file( $this->get_path( 'icon.svg' ) ) ) {
			$image = $this->get_url( 'icon.svg' );
		}

		return $image;
	}

	/**
	 * If it returns true, the element will not show in the add elements panel however it will be used in page if it was already present
	 *
	 * @return boolean
	 */
	public function is_deprecated() {
		return false;
	}

	/**
	 * Returns the element config that will be used by editor
	 *
	 * @return array<string, mixed> The element config
	 */
	public function internal_get_config_for_editor() {
		$show_in_ui = $this->is_child() ? false : $this->show_in_ui();

		// Init options
		$this->init_options();

		$config = [
			'element_type'        => $this->get_type(),
			'name'                => $this->get_name(),
			'category'            => $this->get_category(),
			'deprecated'          => $this->is_deprecated(),
			'keywords'            => $this->get_keywords(),
			'options'             => $this->options->get_schema(),
			'wrapper'             => $this->is_wrapper(),
			'content_composition' => $this->content_composition(),
			'style_elements'      => $this->get_style_elements_for_editor(),
			'label'               => $this->get_label(),
			'show_in_ui'          => $show_in_ui,
			'is_child'            => $this->is_child(),
			'scripts'             => $this->get_element_scripts_for_editor(),
			'styles'              => $this->get_element_styles_for_editor(),
			'content_orientation' => $this->get_sortable_content_orientation(),
		];

		// Add extra data
		$extra_data = $this->extra_data();
		if ( ! empty( $extra_data ) ) {
			$config['extra_data'] = $extra_data;
		}

		$icon = $this->get_element_icon();

		if ( ! empty( $icon ) ) {
			$config['icon'] = $icon;
		} else {
			$config['thumb'] = $this->get_element_image();
		}

		return wp_parse_args( $this->get_config_for_editor(), $config );
	}

	/**
	 * Get style elements for editor
	 *
	 * Returns the full list of styled elements/tags
	 * for this element
	 *
	 * @return array<string, array<string, mixed>> The style option config
	 */
	public function get_style_elements_for_editor() {
		$this->register_wrapper_style_options();

		// Register element style options
		$this->on_register_styles();

		return $this->registered_style_options;
	}

	/**
	 * Will register the current element without showing it in editor
	 *
	 * This type of elements cannot be added from add elements popup
	 * and don't have any toolbox or events attached to them
	 * They are mainly used as children for other elements
	 *
	 * @return boolean True if the element will appear in elements list in editor
	 */
	public function show_in_ui() {
		return true;
	}

	/**
	 * Will register the current element as a child of another
	 *
	 * Child elements are not visible in add elements popup and cannot be
	 * interacted with them directly
	 *
	 * @return boolean True in case this element is a child of another element
	 */
	public function is_child() {
		return false;
	}

	/**
	 * Will register the style options for the wrapper
	 *
	 * @return void
	 */
	private function register_wrapper_style_options() {
		$this->register_style_options_element(
			'wrapper',
			[
				'title'      => esc_html__( 'Wrapper', 'zionbuilder' ),
				'selector'   => '{{ELEMENT}}',
				'config'     => [
					'show_background_video' => true,
				],
				'render_tag' => 'wrapper',
			]
		);
	}

	/**
	 * Returns the label configuration that will appear in element list
	 *
	 * @return string
	 */
	public function get_label() {
		return '';
	}

	/**
	 * Get style elements
	 *
	 * Returns a list of elements/tags that for which you
	 * want to show style options
	 *
	 * @return void
	 */
	public function on_register_styles() {}

	/**
	 * Register style options
	 *
	 * @param string               $id
	 * @param array<string, mixed> $config
	 *
	 * @return void
	 */
	protected function register_style_options_element( $id, $config ) {
		$this->registered_style_options[$id] = $config;
	}

	/**
	 * Get config for editor
	 *
	 * Allow elements to add extra data to the page builder elements
	 * in edit mode
	 *
	 * @return array<string, mixed> Extra element configuration that will be added to the element in edit mode
	 */
	public function get_config_for_editor() {
		return [];
	}

	/**
	 * Using this method you can add extra data to your elements
	 * It is mainly used for WP widgets, however, it can be used by
	 * other elements as well.
	 *
	 * @return array<string, mixed>
	 */
	public function extra_data() {
		return [];
	}

	/**
	 * Allows to create elements that contains other elements
	 *
	 * @return array<string, mixed>
	 */
	public function content_composition() {
		return [];
	}

	/**
	 * Returns the element unique id
	 *
	 * @return string
	 */
	public function get_uid() {
		return $this->uid;
	}

	/**
	 * Will return the default orientation for the element orientation
	 *
	 * @return string
	 */
	public function get_sortable_content_orientation() {
		return 'horizontal';
	}

	/**
	 * Prints a placeholder with information for the user (server render only)
	 *
	 * @param array<string, mixed> $config
	 *
	 * @return void
	 */
	public function render_placeholder_info( $config ) {
		// Only render the placeholder in server render
		// phpcs:ignore WordPress.WP.Capabilities.RoleFound -- Only shown to the administrator role on purpose
		if ( ! current_user_can( 'administrator' ) ) {
			return;
		}

		$config = wp_parse_args(
			$config,
			[
				'title'       => esc_html__( 'Heads up!', 'zionbuilder' ),
				'description' => '',
			]
		);

		?>
		<div class="znpb-el-notice">
			<span class="znpb-editor-icon-wrapper">
				<svg class="zion-svg-inline znpb-editor-icon zion-icon zion-desktop" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" viewBox="0 0 50 50">
					<path d="M25.0001 0C31.6306 0 37.9892 2.63403 42.6777 7.32234C47.3664 12.0106 50 18.37 50 24.9999V50H25C18.3698 50 12.0108 47.366 7.32234 42.6777C2.63404 37.9894 1.50167e-06 31.63 1.50167e-06 25C1.50167e-06 18.3701 2.63404 12.0109 7.32234 7.32243C12.011 2.63413 18.37 9.9152e-05 25 9.9152e-05L25.0001 0ZM22.6474 39.1479C22.6474 39.2959 22.7063 39.4382 22.8109 39.5428C22.9155 39.6474 23.0578 39.7063 23.2058 39.7063H26.7951C27.1036 39.7063 27.3535 39.4564 27.3535 39.1479V21.4336C27.3535 21.1255 27.1036 20.8755 26.7951 20.8755H23.2058C23.0578 20.8755 22.9155 20.9344 22.8109 21.0391C22.7063 21.1437 22.6474 21.2855 22.6474 21.4336V39.1479ZM22.6474 15.3344C22.6474 15.4824 22.7063 15.6242 22.8109 15.7292C22.9155 15.8339 23.0578 15.8924 23.2058 15.8924H26.7951C27.1036 15.8924 27.3535 15.6428 27.3535 15.3344V10.8518C27.3535 10.5437 27.1036 10.2938 26.7951 10.2938H23.2058C23.0578 10.2938 22.9155 10.3523 22.8109 10.4573C22.7063 10.5619 22.6474 10.7038 22.6474 10.8518V15.3344Z" />
				</svg>
			</span>
			<h3>
			<?php
			echo $config['title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
			?>
				</h3>
			<p>
				<?php
				echo $config['description']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
				?>
			</p>

			<style>
				.znpb-el-notice {
					color: #fff;
					font-size: 13px;
					position: relative;
					background-color: rgba(40, 40, 44, 0.6);
					border-radius: 4px;
					padding: 20px 20px 20px 56px;
					width: 100%;
					margin: 20px;
				}

				.znpb-el-notice h3 {
					font-size: 15px !important;
					margin: 0 0 5px !important;
				}

				.znpb-el-notice a {
					font-weight: 700;
				}

				.znpb-el-notice .znpb-editor-icon-wrapper {
					color: rgba(255, 255, 255, 0.4);
					position: absolute;
					font-size: 26px;
					margin-left: -36px;
				}

				.znpb-el-notice .znpb-editor-icon-wrapper svg {
					fill: currentColor;
					width: 1em;
					height: 1em;
					display: block;
				}
			</style>
		</div>
		<?php
	}

	/**
	 * Outputs an info box for administrators only, used inside the element's server render.
	 *
	 * @param array $config Box config: title, description and type. Missing values use defaults.
	 *
	 * @return void
	 */
	public function render_admin_info_text( $config ) {
		// Only render the placeholder in server render
		// phpcs:ignore WordPress.WP.Capabilities.RoleFound -- Only shown to the administrator role on purpose
		if ( ! current_user_can( 'administrator' ) ) {
			return;
		}

		$config = wp_parse_args(
			$config,
			[
				'title'       => esc_html__( 'Heads up!', 'zionbuilder' ),
				'description' => '',
				'type'        => 'info',
			]
		);

		?>
		<div class="znpb-el-notice znpb-el-notice--
		<?php
		echo $config['type']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
		?>
													">
			<span class="znpb-editor-icon-wrapper">
				<svg class="zion-svg-inline znpb-editor-icon zion-icon zion-desktop" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" viewBox="0 0 50 50">
					<path d="M25.0001 0C31.6306 0 37.9892 2.63403 42.6777 7.32234C47.3664 12.0106 50 18.37 50 24.9999V50H25C18.3698 50 12.0108 47.366 7.32234 42.6777C2.63404 37.9894 1.50167e-06 31.63 1.50167e-06 25C1.50167e-06 18.3701 2.63404 12.0109 7.32234 7.32243C12.011 2.63413 18.37 9.9152e-05 25 9.9152e-05L25.0001 0ZM22.6474 39.1479C22.6474 39.2959 22.7063 39.4382 22.8109 39.5428C22.9155 39.6474 23.0578 39.7063 23.2058 39.7063H26.7951C27.1036 39.7063 27.3535 39.4564 27.3535 39.1479V21.4336C27.3535 21.1255 27.1036 20.8755 26.7951 20.8755H23.2058C23.0578 20.8755 22.9155 20.9344 22.8109 21.0391C22.7063 21.1437 22.6474 21.2855 22.6474 21.4336V39.1479ZM22.6474 15.3344C22.6474 15.4824 22.7063 15.6242 22.8109 15.7292C22.9155 15.8339 23.0578 15.8924 23.2058 15.8924H26.7951C27.1036 15.8924 27.3535 15.6428 27.3535 15.3344V10.8518C27.3535 10.5437 27.1036 10.2938 26.7951 10.2938H23.2058C23.0578 10.2938 22.9155 10.3523 22.8109 10.4573C22.7063 10.5619 22.6474 10.7038 22.6474 10.8518V15.3344Z" />
				</svg>
			</span>
			<h3>
			<?php
			echo $config['title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
			?>
				</h3>
			<p>
				<?php
				echo $config['description']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
				?>
			</p>
		</div>

		<style>
			.znpb-el-notice {
				color: #fff;
				font-size: 13px;
				position: relative;
				background-color: rgba(40, 40, 44, 0.6);
				border-radius: 4px;
				padding: 20px 20px 20px 56px;
				width: 100%;
				margin: 20px;
			}

			.znpb-el-notice--error {
				background-color: #e84655;
			}

			.znpb-el-notice h3 {
				font-size: 15px !important;
				margin: 0 0 5px !important;
			}

			.znpb-el-notice a {
				font-weight: 700;
			}

			.znpb-el-notice .znpb-editor-icon-wrapper {
				color: rgba(255, 255, 255, 0.4);
				position: absolute;
				font-size: 26px;
				margin-left: -36px;
			}

			.znpb-el-notice .znpb-editor-icon-wrapper svg {
				fill: currentColor;
				width: 1em;
				height: 1em;
				display: block;
			}
		</style>
		<?php
	}
}
