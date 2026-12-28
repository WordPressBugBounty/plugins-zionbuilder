<?php

namespace ZionBuilder\Elements\Concerns;

use ZionBuilder\CSSClasses;
use ZionBuilder\Icons;
use ZionBuilder\Options\Options;
use ZionBuilder\SelectorMode;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * RendersTags trait
 *
 * HTML tag, attribute, icon and link helpers used while an element renders its markup, plus the
 * video background helpers and the custom classes and attributes applied to render tags.
 *
 * @package ZionBuilder
 */
trait RendersTags {
	/**
	 * Adds render classes to body
	 *
	 * @internal Do not use
	 * @since 3.5.0
	 *
	 * @param string $css_class
	 * @return void
	 */
	public function add_render_body_class( $css_class ) {
		$this->render_body_classes[] = $css_class;
	}

	/**
	 * Returns the list of body classes needed for rendering
	 *
	 * @internal
	 * @since 3.5.0
	 *
	 * @return string[]
	 */
	public function get_render_body_classes() {
		return $this->render_body_classes;
	}

	/**
	 * Attaches all custom css classes to render attributes
	 *
	 * @return void
	 */
	public function apply_custom_classes_to_render_tags() {
		// Set the custom css classes for element
		$element_saved_styles = $this->options->get_value( '_styles', [] );
		$styles_config        = $this->get_style_elements_for_editor();

		foreach ( $element_saved_styles as $style_config_id => $style_value ) {
			if ( isset( $styles_config[$style_config_id] ) ) {
				$style_config = $styles_config[$style_config_id];
				$render_tag   = isset( $style_config['render_tag'] ) ? $style_config['render_tag'] : $style_config_id;

				if ( isset( $style_value['classes'] ) && is_array( $style_value['classes'] ) ) {
					foreach ( $style_value['classes'] as $css_class_uid_or_selector ) {
						$this->render_attributes->add( $render_tag, 'class', CSSClasses::get_css_class_by_uid( $css_class_uid_or_selector ) );
					}
				}

				// Assign static classes
				if ( isset( $style_value['static_classes'] ) && is_array( $style_value['static_classes'] ) ) {
					foreach ( $style_value['static_classes'] as $css_class ) {
						$this->render_attributes->add( $render_tag, 'class', $css_class );
					}
				}
			}
		}
	}

	/**
	 * Attaches all custom render attributes
	 *
	 * @return void
	 */
	public function apply_custom_attributes_to_render_tags() {
		$styles_attrs = $this->options->get_value( '_styles', [] );

		foreach ( $styles_attrs as $id => $style_values ) {
			if ( isset( $style_values['attributes'] ) && is_array( $style_values['attributes'] ) ) {
				foreach ( $style_values['attributes'] as $attributes ) {
					if ( ! empty( $attributes['attribute_name'] ) ) {
						$attribute_value = isset( $attributes['attribute_value'] ) ? $attributes['attribute_value'] : '';
						$this->render_attributes->add( $id, $attributes['attribute_name'], esc_attr( $attribute_value ) );
					}
				}
			}
		}
	}

	/**
	 * Returns the css selector for this element
	 *
	 * Uses the centralized SelectorMode helper to generate selectors
	 * based on the current site's selector mode setting (ID or class).
	 *
	 * @return string
	 */
	public function get_css_selector() {
		return ! empty( $this->element_css_selector ) ? $this->element_css_selector : SelectorMode::build_selector( $this->get_element_css_id() );
	}

	/**
	 * Returns the background video options of a style model: the first visible video layer of
	 * `background-layers`, or the legacy `background-video` value when there is no video layer.
	 *
	 * @param mixed $style_options The style options of the wrapper for the default device and state
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_background_video_options( $style_options ) {
		if ( ! is_array( $style_options ) ) {
			return null;
		}

		$has_video_layer = false;

		if ( isset( $style_options['background-layers'] ) && is_array( $style_options['background-layers'] ) ) {
			foreach ( $style_options['background-layers'] as $layer ) {
				if ( ! is_array( $layer ) || ! isset( $layer['type'] ) || $layer['type'] !== 'video' ) {
					continue;
				}

				$has_video_layer = true;

				if ( ! empty( $layer['hidden'] ) ) {
					continue;
				}

				if ( isset( $layer['background-video'] ) && is_array( $layer['background-video'] ) && ! empty( $layer['background-video'] ) ) {
					return $layer['background-video'];
				}
			}
		}

		if ( $has_video_layer ) {
			return null;
		}

		if ( isset( $style_options['background-video'] ) && is_array( $style_options['background-video'] ) ) {
			return $style_options['background-video'];
		}

		return null;
	}

	/**
	 * Will render the video wrapper
	 *
	 * @param mixed $options The video options
	 *
	 * @return void
	 */
	public static function render_video_background( $options ) {
		if ( self::has_video_background( $options ) ) {
			$video_options = array_merge(
				$options,
				[
					'isBackgroundVideo' => true,
				]
			);
			printf( '<div class="zb__videoBackground-wrapper zbjs_video_background" data-zion-video="%s"></div>', esc_attr( (string) wp_json_encode( $video_options ) ) );
		}
	}

	/**
	 * Checks to see if the element has video background
	 *
	 * @param mixed $options The element options instance
	 *
	 * @return boolean
	 */
	public static function has_video_background( $options ) {
		if ( ! is_array( $options ) ) {
			return false;
		}

		$video_source = ! empty( $options['videoSource'] ) ? $options['videoSource'] : 'local';
		if ( $video_source === 'local' && ! empty( $options['mp4'] ) ) {
			return true;
		} elseif ( $video_source === 'youtube' && ! empty( $options['youtubeURL'] ) ) {
			return true;
		} elseif ( $video_source === 'vimeo' && ! empty( $options['vimeoURL'] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Will render a html tag based on options and render attributes previously registered
	 *
	 * @param string                    $html_tag_type HTML tag type (f.e. div, span )
	 * @param string|array              $tag_id        The tag is for which we have registered attributes
	 * @param string|array<int, string> $content       HTML tag content
	 * @param array<string, mixed>      $attributes
	 *
	 * @return void
	 */
	public function render_tag( $html_tag_type, $tag_id, $content = '', $attributes = [] ) {
		// Attributes are already escaped, the content must be escaped by the element creator
		echo $this->get_render_tag( $html_tag_type, $tag_id, $content, $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * Will return a html tag based on options and render attributes previously registered
	 *
	 * @param string                    $html_tag_type HTML tag type (f.e. div, span )
	 * @param string                    $tag_id        The tag is for which we have registered attributes
	 * @param string|array<int, string> $content       HTML tag content
	 * @param array<string, string>     $attributes    A list of extra attributes to add to the returned tag
	 *
	 * @return string The HTML tag
	 */
	public function get_render_tag( $html_tag_type, $tag_id, $content = '', $attributes = [] ) {
		$attributes = $this->render_attributes->get_attributes_as_string( $tag_id, $attributes );
		$content    = is_array( $content ) ? implode( '', $content ) : $content;

		// Consumed here so a tag id reused in a loop never prints the previous item's icon
		foreach ( (array) $tag_id as $id ) {
			if ( isset( $this->icon_svg_markup[$id] ) ) {
				$content = $this->icon_svg_markup[$id] . $content;
				unset( $this->icon_svg_markup[$id] );
			}
		}

		return sprintf( '<%s %s>%s</%1$s>', esc_attr( $html_tag_type ), $attributes, $content );
	}

	/**
	 * Render Tag List
	 *
	 * Will render a list of html tags based on options and callback
	 *
	 * @param string               $html_tag_type HTML tag type (f.e. div, span )
	 * @param string               $option_id
	 * @param string               $tag_id        The tag is for which we have registered attributes
	 * @param array<string, mixed> $tag_config
	 *
	 * @return void
	 */
	final public function render_tag_group( $html_tag_type, $option_id, $tag_id, $tag_config ) {
		$tag_list = $this->options->get_value( $option_id, [] );

		foreach ( $tag_list as $index => $value ) {
			// Check if the render has extra tags
			if ( is_array( $tag_config['attributes'] ) ) {
				foreach ( $tag_config['attributes'] as $attribute_type => $attribute_value ) {
					$compiled_value          = str_replace( '{{INDEX}}', $index, $attribute_value );
					$compiled_attribute_type = str_replace( '{{INDEX}}', $index, $attribute_type );
					$this->render_attributes->add( $tag_id . $index, $compiled_attribute_type, $compiled_value );
				}
			}

			$content = isset( $tag_config['render_callback'] ) ? call_user_func( $tag_config['render_callback'], $value, $index ) : '';
			$this->render_tag( $html_tag_type, [ $tag_id, $tag_id . $index ], $content );
		}
	}

	/**
	 * Returns the Icon HTML markup from an icon option
	 *
	 * @param array $icon
	 * @since 3.5.0
	 *
	 * @return string
	 */
	public static function get_icon_markup( $icon, $content = '', $attributes = [] ) {
		$icon_svg        = Icons::get_icon_svg( $icon );
		$icon_attributes = $icon_svg ? [] : Icons::get_icon_attributes( $icon );
		$attributes      = array_merge( [ 'aria-hidden' => 'true' ], $attributes, $icon_attributes );

		$attribute_list = [];
		foreach ( $attributes as $attribute_name => $attribute_value ) {

			$attribute_value  = is_array( $attribute_value ) ? implode( ' ', $attribute_value ) : $attribute_value;
			$attribute_list[] = sprintf( "%s='%s'", $attribute_name, esc_attr( $attribute_value ) );
		}

		$attributes_as_string = join( ' ', $attribute_list );
		return "<span {$attributes_as_string}>{$icon_svg}{$content}</span>";
	}

	/**
	 * Attach icon attributes
	 *
	 * Will add the icon attributes to a registered tag
	 *
	 * @param string               $tag_id     The tag id to which we will register the icon attributes
	 * @param array<string, mixed> $icon       The icon config
	 * @param bool                 $decorative Whether the icon is decorative and should be hidden from assistive tech
	 *
	 * @return void
	 */
	public function attach_icon_attributes( $tag_id, $icon, $decorative = true ) {
		$icon_svg = Icons::get_icon_svg( $icon );

		if ( $icon_svg ) {
			$this->icon_svg_markup[$tag_id] = $icon_svg;
			if ( $decorative ) {
				$this->render_attributes->add( $tag_id, 'aria-hidden', 'true', true );
			}
			return;
		}

		unset( $this->icon_svg_markup[$tag_id] );

		$icon_attributes = Icons::get_icon_attributes( $icon );

		if ( ! $decorative ) {
			unset( $icon_attributes['aria-hidden'] );
		}

		// Attach icon attributes
		if ( $icon_attributes ) {
			foreach ( $icon_attributes as $attribute_key => $attribute_value ) {
				$this->render_attributes->add( $tag_id, $attribute_key, $attribute_value, true );
			}
		}
	}

	/**
	 * Attach link attributes
	 *
	 * Will add the link attributes to a registered tag
	 *
	 * @param string                $tag_id The tag id to which we will register the link attributes
	 * @param array<string, mixed> $link   The link config
	 *
	 * @return void
	 */
	public function attach_link_attributes( $tag_id, $link ) {
		$target = isset( $link['target'] ) ? $link['target'] : '';

		if ( isset( $link['link'] ) ) {
			$this->render_attributes->add( $tag_id, 'href', $link['link'] );
		}

		if ( isset( $link['target'] ) ) {
			$this->render_attributes->add( $tag_id, 'target', $link['target'] );
		}

		if ( isset( $link['title'] ) ) {
			$this->render_attributes->add( $tag_id, 'title', $link['title'] );
		}

		if ( isset( $link['attributes'] ) && is_array( $link['attributes'] ) ) {
			foreach ( $link['attributes'] as $attribute_config ) {
				if ( ! empty( $attribute_config['key'] ) ) {
					$attribute_value = isset( $attribute_config['value'] ) ? $attribute_config['value'] : null;
					if ( 'target' === $attribute_config['key'] ) {
						$target = $attribute_value;
					}
					$this->render_attributes->add( $tag_id, $attribute_config['key'], $attribute_value );
				}
			}
		}

		if ( '_blank' === $target ) {
			$rel_tokens = [];

			foreach ( (array) $this->render_attributes->get_attributes( $tag_id, 'rel' ) as $rel_value ) {
				foreach ( preg_split( '/\s+/', (string) $rel_value ) as $rel_token ) {
					if ( '' !== $rel_token && ! in_array( $rel_token, $rel_tokens, true ) ) {
						$rel_tokens[] = $rel_token;
					}
				}
			}

			foreach ( [ 'noopener', 'noreferrer' ] as $required_token ) {
				if ( ! in_array( $required_token, $rel_tokens, true ) ) {
					$rel_tokens[] = $required_token;
				}
			}

			$this->render_attributes->add( $tag_id, 'rel', implode( ' ', $rel_tokens ), true );
		}
	}

	/**
	 * Returns the HTML tag used for the element's wrapper.
	 *
	 * @param Options $options The element options. The base class does not use them; elements may override this to use them.
	 *
	 * @return string
	 */
	public function get_wrapper_tag( $options ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Base signature: elements override it and may use the argument
		return $this->wrapper_tag;
	}

	/**
	 * Undocumented function
	 *
	 * @param string $tag The HTML tag type
	 *
	 * @return void
	 */
	public function set_wrapper_tag( $tag ) {
		$this->wrapper_tag = $tag;
	}

	/**
	 * Undocumented function
	 *
	 * @param string             $style_id
	 * @param array<int, string> $extra_classes
	 *
	 * @return string
	 */
	final public function get_style_classes_as_string( $style_id, $extra_classes = [] ) {
		$option_path = sprintf( '_styles.%s.classes', $style_id );
		$css_classes = $this->options->get_value( $option_path, [] );
		$css_classes = array_merge( $css_classes, $extra_classes );

		return implode( ' ', $css_classes );
	}

	/**
	 * Returns the element css id
	 *
	 * @return string
	 */
	public function get_element_css_id() {
		$custom_id = $this->get_custom_element_id();
		return null !== $custom_id ? $custom_id : $this->get_uid();
	}

	/**
	 * Returns the user-supplied custom element ID, if one is set
	 *
	 * @return string|null
	 */
	public function get_custom_element_id() {
		$options = $this->options->get_model();
		$raw     = isset( $options['_advanced_options']['_element_id'] ) ? $options['_advanced_options']['_element_id'] : null;

		return SelectorMode::normalize_custom_id( $raw, $this->get_uid() );
	}

	/**
	 * Returns the HTML id attribute value for the element wrapper, or null to omit it
	 *
	 * @return string|null
	 */
	public function get_wrapper_html_id() {
		return SelectorMode::resolve_wrapper_html_id( $this->get_uid(), $this->get_custom_element_id() );
	}
}
