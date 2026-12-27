<?php
/**
 * Deprecated `aps_*` functions.
 *
 * Self-deprecating facades (functions that emit `_deprecated_function()`)
 * live here until the next minor version: those deprecated in 0.4.0 are removed
 * in 0.5.0. Each keeps the exact behavior it had in the release that deprecated
 * it, so sites still calling it see no change until they migrate.
 *
 * @since 0.4.0
 * @package ArchivedPostStatus
 */

use ArchivedPostStatus\Archive\ReadOnlyPolicy;
use ArchivedPostStatus\Archive\ViewCapability;
use ArchivedPostStatus\Status\ArchiveLabel;
use ArchivedPostStatus\Status\PostStatusValue;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

/**
 * Check if a post type should NOT be using the Archived status.
 *
 * Preserved pre-0.4.0 semantics: membership in the filterable
 * `aps_excluded_post_types` list, whatever the post type's visibility.
 *
 * @param  string $post_type The post type slug to check.
 * @deprecated 0.4.0 Use the `aps_supported_post_types` filter instead.
 * @return bool
 */
function aps_is_excluded_post_type( $post_type ) {

	_deprecated_function( 'aps_is_excluded_post_type', '0.4.0', 'the aps_supported_post_types filter' );

	/**
	 * Prevent the Archived status from being used on these post types.
	 *
	 * @since 0.1.0
	 * @param array $post_types An array of strings, the slugs for post types excluded.
	 * @return array
	 */
	$excluded = (array) apply_filters( 'aps_excluded_post_types', array( 'attachment' ) );

	return in_array( $post_type, $excluded, true );
}

/**
 * The slug used for the Archived post status.
 *
 * @since 0.3.9
 * @deprecated 0.4.0 Use apply_filters( 'aps_post_status_slug', 'archive' ) instead.
 * @return string
 */
function aps_post_status_slug() {

	_deprecated_function( 'aps_post_status_slug', '0.4.0', "apply_filters( 'aps_post_status_slug', 'archive' )" );

	return esc_attr( PostStatusValue::resolved_slug() );
}

/**
 * The label used for the Archived post status.
 *
 * @since 0.3.9
 * @deprecated 0.4.0 Use the `aps_archived_label_string` filter instead.
 * @return string
 */
function aps_archived_label_string() {

	_deprecated_function( 'aps_archived_label_string', '0.4.0', 'the aps_archived_label_string filter' );

	return esc_attr( ArchiveLabel::value() );
}

/**
 * Check if Archived content is read-only.
 *
 * @deprecated 0.4.0 Use the `aps_is_read_only` filter instead.
 * @return bool
 */
function aps_is_read_only() {

	_deprecated_function( 'aps_is_read_only', '0.4.0', 'the aps_is_read_only filter' );

	return ReadOnlyPolicy::enabled();
}

/**
 * Check if the current user can view Archived content.
 *
 * @deprecated 0.4.0 Use the `aps_default_read_capability` filter instead.
 * @return bool
 */
function aps_current_user_can_view() {

	_deprecated_function( 'aps_current_user_can_view', '0.4.0', 'the aps_default_read_capability filter' );

	return ViewCapability::granted();
}
