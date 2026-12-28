<?php

namespace ZionBuilder;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Cleans builder data the way WordPress cleans posts: users without the `unfiltered_html` capability can
 * use the HTML allowed in posts, but not scripts.
 *
 * Runs when data is saved. Values already saved in the same place are kept, so a page that contains an
 * administrator's embed or script doesn't lose it when somebody else edits the page.
 */
class SavedContent {
	/**
	 * Tags an "HTML tag" option may not use, because their content or attributes load or run something
	 */
	const BLOCKED_TAGS = [ 'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'link', 'meta', 'base', 'svg', 'math', 'template', 'noscript', 'noembed', 'noframes', 'xmp', 'plaintext', 'textarea', 'title' ];

	/**
	 * Attributes that hold an address
	 */
	const URL_ATTRIBUTES = [ 'href', 'src', 'action', 'formaction', 'data', 'poster' ];

	/**
	 * Options printed as an address
	 */
	const URL_OPTION_PATTERN = '/(^|_)(link|url|href|src|image|mp4)$|URL$/';

	/**
	 * Scripts in links that only do what a browser button does
	 */
	const SAFE_SCRIPT_LINKS = [ 'javascript:', 'javascript:void(0)', 'javascript:void0', 'javascript:history.back()', 'javascript:history.go(-1)', 'javascript:window.history.back()', 'javascript:print()', 'javascript:window.print()' ];

	/**
	 * Marks a value a global element's instance removed (GlobalElementTree::UNSET_VALUE in Pro)
	 */
	const UNSET_VALUE = '__zb_unset__';

	/**
	 * Registers the hooks
	 */
	public function __construct() {
		add_filter( 'zionbuilder/styles/before_save', [ __CLASS__, 'clean' ], 5, 2 );
	}

	/**
	 * Whether the current user may save scripts. Upgrades and scheduled tasks run without a user.
	 *
	 * @return bool
	 */
	public static function can_save_scripts() {
		$can_save = ! is_user_logged_in() || current_user_can( 'unfiltered_html' );

		/**
		 * Filters whether the current user may save scripts in builder content.
		 *
		 * @param bool $can_save By default, users with the `unfiltered_html` capability.
		 */
		return (bool) apply_filters( 'zionbuilder/content/can_save_scripts', $can_save );
	}

	/**
	 * Removes scripts from data the current user saves
	 *
	 * @param mixed $data  Elements or styles.
	 * @param mixed $saved The data saved now. Its values are kept.
	 *
	 * @return mixed
	 */
	public static function clean( $data, $saved = [] ) {
		if ( ! is_array( $data ) || self::can_save_scripts() ) {
			return $data;
		}

		$known = [];
		self::collect_values( $saved, '', $known );

		return self::clean_array( $data, '', $known );
	}

	/**
	 * Makes CSS safe to print inside a <style> element
	 *
	 * @param string $css
	 *
	 * @return string
	 */
	public static function clean_css( $css ) {
		return str_replace( [ '</', '<!--' ], [ '<\\/', '<\\!--' ], $css );
	}

	/**
	 * Whether opening the address runs a script
	 *
	 * @param mixed $url
	 *
	 * @return bool
	 */
	public static function is_script_url( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}

		// Browsers decode entities and ignore control characters and white space in the scheme
		$url = html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$url = strtolower( (string) preg_replace( '/[\x00-\x20]+/', '', $url ) );

		if ( in_array( rtrim( $url, ';' ), self::SAFE_SCRIPT_LINKS, true ) ) {
			return false;
		}

		return 1 === preg_match( '#^(javascript:|vbscript:|data:(?!image/))#', $url );
	}

	/**
	 * Whether the option is printed as an address
	 *
	 * @param int|string $option_id
	 *
	 * @return bool
	 */
	public static function is_url_option( $option_id ) {
		return 1 === preg_match( self::URL_OPTION_PATTERN, (string) $option_id );
	}

	/**
	 * Empties an address that became a script only after a dynamic value was placed in it
	 *
	 * @param int|string $option_id The option that receives the value.
	 * @param mixed      $value     The value, with the dynamic parts filled in.
	 * @param string[]   $parts     The parts typed in the builder. They are checked when saved.
	 *
	 * @return mixed
	 */
	public static function clean_dynamic_url( $option_id, $value, $parts = [] ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $child ) {
				$value[ $key ] = self::clean_dynamic_url( $key, $child, $parts );
			}

			return $value;
		}

		if ( ! self::is_url_option( $option_id ) || ! self::is_script_url( $value ) ) {
			return $value;
		}

		return array_filter( $parts, [ __CLASS__, 'is_script_url' ] ) ? $value : '';
	}

	/**
	 * Identifies a value together with the option it belongs to, so text can't be reused as a link
	 *
	 * @param int|string $option_id
	 * @param mixed      $value
	 *
	 * @return string
	 */
	private static function get_signature( $option_id, $value ) {
		return $option_id . '|' . ( is_string( $value ) ? $value : wp_json_encode( $value ) );
	}

	/**
	 * @param mixed               $data
	 * @param int|string          $option_id The option that holds the data.
	 * @param array<string, bool> $known     Receives the signatures.
	 *
	 * @return void
	 */
	private static function collect_values( $data, $option_id, &$known ) {
		if ( is_string( $data ) ) {
			$known[ self::get_signature( $option_id, $data ) ] = true;
			return;
		}

		if ( ! is_array( $data ) ) {
			return;
		}

		if ( self::is_attribute( $data, $option_id ) ) {
			$known[ self::get_signature( 'attribute', $data ) ] = true;
		}

		foreach ( $data as $key => $value ) {
			if ( '__dynamic_content__' === $key && is_array( $value ) ) {
				foreach ( $value as $dynamic_option => $config ) {
					$known[ self::get_signature( 'dynamic|' . $dynamic_option, $config ) ] = true;
				}
			}

			self::collect_values( $value, self::get_child_option( $key, $option_id ), $known );
		}
	}

	/**
	 * Items of a list, and the texts around a dynamic value, belong to the option that holds them
	 *
	 * @param int|string $key
	 * @param int|string $option_id The option that holds the key.
	 *
	 * @return int|string
	 */
	private static function get_child_option( $key, $option_id ) {
		return is_int( $key ) || in_array( $key, [ 'options', '_before', '_after', '_fallback' ], true ) ? $option_id : $key;
	}

	/**
	 * @param array               $data
	 * @param int|string          $option_id The option that holds the data.
	 * @param array<string, bool> $known     Signatures of the saved values.
	 *
	 * @return array
	 */
	private static function clean_array( $data, $option_id, $known ) {
		$cleaned = [];

		foreach ( $data as $key => $value ) {
			$child_option = self::get_child_option( $key, $option_id );

			// Style keys become selectors and properties in the CSS
			if ( is_string( $key ) && self::has_markup( $key ) ) {
				continue;
			}

			if ( is_string( $value ) ) {
				$value = isset( $known[ self::get_signature( $child_option, $value ) ] ) ? $value : self::clean_string( $value, $child_option );

				if ( null !== $value ) {
					$cleaned[ $key ] = $value;
				}

				continue;
			}

			if ( is_array( $value ) ) {
				if ( '__dynamic_content__' === $key ) {
					$value = self::remove_dynamic_names( $value, $option_id, $known );
				} elseif ( self::is_attribute( $value, $child_option ) && ! isset( $known[ self::get_signature( 'attribute', $value ) ] ) ) {
					$value = self::clean_attribute( $value );

					if ( null === $value ) {
						continue;
					}
				}

				$value = self::clean_array( $value, $child_option, $known );
			}

			$cleaned[ $key ] = $value;
		}

		// Removing an item from a list must not turn it into an object when it is saved as JSON
		return array_keys( $data ) === range( 0, count( $data ) - 1 ) ? array_values( $cleaned ) : $cleaned;
	}

	/**
	 * @param string     $value
	 * @param int|string $option_id
	 *
	 * @return string|null Null when the option must be removed, so its default is used
	 */
	private static function clean_string( $value, $option_id ) {
		// Who may save PHP is decided by the element that runs it
		if ( 'php' === $option_id || self::UNSET_VALUE === $value ) {
			return $value;
		}

		if ( 'svg' === $option_id ) {
			return Icons::sanitize_svg( $value );
		}

		if ( preg_match( '/(^|_)css$/', (string) $option_id ) ) {
			return self::clean_css( $value );
		}

		if ( preg_match( '/(^|_)tag$/', (string) $option_id ) ) {
			return self::is_safe_tag( $value ) ? $value : null;
		}

		if ( self::is_url_option( $option_id ) && self::is_script_url( $value ) ) {
			return '';
		}

		// Cleaning also encodes "&", so text without HTML is left as it is
		if ( ! self::has_markup( $value ) ) {
			return $value;
		}

		// WordPress removes these tags but keeps the code inside them as text
		return wp_kses_post( (string) preg_replace( '#<(script|style)\b.*?</\1\s*>#is', '', $value ) );
	}

	/**
	 * Whether a browser could read a part of the text as HTML. "5 < 6" isn't HTML.
	 *
	 * @param string $value
	 *
	 * @return bool
	 */
	private static function has_markup( $value ) {
		return 1 === preg_match( '#<([a-z/!?]|$)#i', $value );
	}

	/**
	 * @param string $tag
	 *
	 * @return bool
	 */
	private static function is_safe_tag( $tag ) {
		if ( '' === $tag ) {
			return true;
		}

		if ( ! preg_match( '/^[a-z][a-z0-9-]*$/iD', $tag ) ) {
			return false;
		}

		// The element wrapper removes dashes from its tag
		return ! in_array( strtolower( str_replace( '-', '', $tag ) ), self::BLOCKED_TAGS, true );
	}

	/**
	 * Whether the data is a custom attribute: `attribute_name` and `attribute_value` on elements, `key` and `value` on links
	 *
	 * @param array      $data
	 * @param int|string $option_id The option that holds the data.
	 *
	 * @return bool
	 */
	private static function is_attribute( $data, $option_id ) {
		return isset( $data['attribute_name'] ) || isset( $data['attribute_value'] ) || ( 'attributes' === $option_id && ( isset( $data['key'] ) || isset( $data['value'] ) ) );
	}

	/**
	 * @param array $attribute
	 *
	 * @return array|null Null when the attribute isn't allowed
	 */
	private static function clean_attribute( $attribute ) {
		$is_link   = ! isset( $attribute['attribute_name'] ) && ! isset( $attribute['attribute_value'] );
		$name_key  = $is_link ? 'key' : 'attribute_name';
		$value_key = $is_link ? 'value' : 'attribute_value';
		$name      = isset( $attribute[ $name_key ] ) ? $attribute[ $name_key ] : '';

		if ( ! is_string( $name ) ) {
			return null;
		}

		$name = strtolower( trim( $name ) );

		if ( '' !== $name ) {
			// "on…" runs scripts in the browser, the "x-", "v-", "hx-" and "ng-" prefixes in common JavaScript libraries
			if ( ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $name ) || preg_match( '/^(on|x-|v-|hx-|ng-)/', $name ) || 'srcdoc' === $name ) {
				return null;
			}

			$attribute[ $name_key ] = trim( $attribute[ $name_key ] );
		}

		// A change made on a global element's instance can hold the value without the name
		if ( '' === $name || in_array( $name, self::URL_ATTRIBUTES, true ) ) {
			if ( isset( $attribute[ $value_key ] ) && self::is_script_url( $attribute[ $value_key ] ) ) {
				$attribute[ $value_key ] = '';
			}

			unset( $attribute['__dynamic_content__'][ $value_key ] );
		}

		return $attribute;
	}

	/**
	 * Tag and attribute names can't come from dynamic data, because their value isn't known when the page is saved
	 *
	 * @param array               $dynamic_content
	 * @param int|string          $option_id       The option that holds the dynamic data.
	 * @param array<string, bool> $known           Signatures of the saved values.
	 *
	 * @return array
	 */
	private static function remove_dynamic_names( $dynamic_content, $option_id, $known ) {
		// "key" is the attribute name on links, but other options use it too
		$pattern = 'attributes' === $option_id ? '/(^|_)tag$|^(attribute_name|attributes|key)$/' : '/(^|_)tag$|^(attribute_name|attributes)$/';

		foreach ( $dynamic_content as $name => $config ) {
			if ( preg_match( $pattern, (string) $name ) && ! isset( $known[ self::get_signature( 'dynamic|' . $name, $config ) ] ) ) {
				unset( $dynamic_content[ $name ] );
			}
		}

		return $dynamic_content;
	}
}
