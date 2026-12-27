<?php
/**
 * Public `aps_*` global functions.
 *
 * Each function below is a one-line delegate to the corresponding class in
 * `src/`. The public signatures are the BC contract and are preserved
 * verbatim; the mechanics live with the classes. Deprecated functions live in
 * the sibling `deprecated.php`.
 *
 * @since 0.3.9
 * @package ArchivedPostStatus
 */

use ArchivedPostStatus\Archive\ArchiveOperation;
use ArchivedPostStatus\Archive\UnarchiveOperation;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

/**
 * Archive a post.
 *
 * Modeled after the core `wp_trash_post()` function.
 *
 * @see https://developer.wordpress.org/reference/functions/wp_trash_post/
 *
 * @since 0.4.0
 * @param int  $post_id
 * @param bool $force   Skip the archivable-status check.
 * @return bool|WP_Post
 *
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") -- `$force` mirrors `wp post archive --force`.
 */
function aps_archive_post( $post_id = 0, $force = false ) {
	return ArchiveOperation::perform( (int) $post_id, (bool) $force );
}

/**
 * Unarchive a post.
 *
 * Modeled after the core `wp_untrash_post()` function.
 *
 * Archive-meta cleanup is best-effort — see {@see UnarchiveOperation} for why.
 *
 * @see https://developer.wordpress.org/reference/functions/wp_untrash_post/
 *
 * @since 0.4.0
 * @param int $post_id
 * @return bool|WP_Post
 */
function aps_unarchive_post( $post_id = 0 ) {
	return UnarchiveOperation::perform( (int) $post_id );
}
