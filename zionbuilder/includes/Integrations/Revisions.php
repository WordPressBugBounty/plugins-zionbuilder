<?php

namespace ZionBuilder\Integrations;

use ZionBuilder\Plugin;
use ZionBuilder\Post\BasePostType;
use ZionBuilder\Permissions;
// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Class Revisions
 *
 * @package ZionBuilder\Integrations
 */
class Revisions implements IBaseIntegration {
	/**
	 * retrieve the name of the integration
	 *
	 * @return string
	 */
	public static function get_name() {
		return 'revisions';
	}

	/**
	 * Check if we can load this integration or not
	 *
	 * @return boolean If true, the integration will be loaded
	 */
	public static function can_load() {
		return true;
	}


	/**
	 * Main class constructor
	 */
	public function __construct() {
		add_action( '_wp_put_post_revision', [ $this, 'add_post_revision_data' ] );
		add_filter( 'wp_creating_autosave', [ $this, 'update_autosave' ] );
		add_filter( '_wp_post_revision_fields', [ $this, 'add_pb_data_to_revision_page' ], 10, 2 );
		add_action( 'wp_restore_post_revision', [ $this, 'restore_post_revision' ], 10, 2 );
		add_filter( 'wp_redirect', [ $this, 'redirect_restored_revision_to_builder' ], 10, 2 );
		add_action( 'load-post.php', [ $this, 'redirect_revision_view_to_builder' ] );
	}

	public function update_autosave( $autosave_id ) {
		$this->add_post_revision_data( $autosave_id );
	}

	public function add_post_revision_data( $revision_id ) {
		$parent_revision_id = wp_is_post_revision( $revision_id );
		$revision_instance  = Plugin::$instance->post_manager->get_post_instance( $parent_revision_id );

		if ( $parent_revision_id && $revision_instance ) {
			$revision_instance->copy_meta_fields( $revision_id );
		}
	}

	/**
	 * Restore the PB data as a post revision
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id
	 * @param int $revision_id
	 *
	 * @return void
	 */
	public function restore_post_revision( $post_id, $revision_id ) {
		$revision_post_instance = Plugin::$instance->post_manager->get_post_instance( $revision_id );
		$parent_post_instance   = Plugin::$instance->post_manager->get_post_instance( $post_id );

		if ( ! $revision_post_instance || ! $parent_post_instance ) {
			return;
		}

		if ( ! post_type_supports( $parent_post_instance->get_post_value( 'post_type' ), Permissions::POST_TYPE_EDIT_PERMISSION ) ) {
			return;
		}

		$pb_data = $revision_post_instance->get_template_data();

		// A revision can hold data the current user may not save (for example custom PHP)
		if ( is_wp_error( BasePostType::validate_template_data( $pb_data, $post_id ) ) ) {
			return;
		}

		$parent_post_instance->save_template_data( $pb_data );
	}

	/**
	 * After a restore, WordPress opens its block editor revision view, which shows nothing of a builder page.
	 * Builder pages go back to the builder instead.
	 *
	 * @param string $location The redirect URL.
	 * @param int    $status   The redirect status code.
	 *
	 * @return string
	 */
	public function redirect_restored_revision_to_builder( $location, $status ) {
		if ( ! is_string( $location ) ) {
			return $location;
		}

		$parts = wp_parse_url( $location );
		if ( empty( $parts['path'] ) || empty( $parts['query'] ) || 'post.php' !== basename( $parts['path'] ) ) {
			return $location;
		}

		parse_str( $parts['query'], $query );
		if ( empty( $query['post'] ) || empty( $query['revision'] ) || 'edit' !== ( $query['action'] ?? '' ) ) {
			return $location;
		}

		$post_id = absint( $query['post'] );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return $location;
		}

		$post_instance = Plugin::$instance->post_manager->get_post_instance( $post_id );
		if ( ! $post_instance || ! $post_instance->is_built_with_zion() ) {
			return $location;
		}

		return $post_instance->get_edit_url();
	}

	/**
	 * WordPress' block editor revision view (post.php?action=edit&revision=ID) shows nothing of a builder page.
	 * Builder pages open the builder instead. Other posts keep WordPress' view.
	 *
	 * @return void
	 */
	public function redirect_revision_view_to_builder() {
		// Read only: the request only decides where to redirect
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$post_id     = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$revision_id = isset( $_GET['revision'] ) ? absint( $_GET['revision'] ) : 0;
		$action      = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! $post_id || ! $revision_id || 'edit' !== $action || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$post_instance = Plugin::$instance->post_manager->get_post_instance( $post_id );
		if ( ! $post_instance || ! $post_instance->is_built_with_zion() ) {
			return;
		}

		wp_safe_redirect( $post_instance->get_edit_url() );
		exit;
	}

	public function add_pb_data_to_revision_page( $fields, $post ) {
		if ( post_type_supports( $post['post_type'], Permissions::POST_TYPE_EDIT_PERMISSION ) ) {
			$fields[BasePostType::PAGE_TEMPLATE_META_KEY] = sprintf( '%s Data', Plugin::PLUGIN_NAME );
		}

		return $fields;
	}
}
