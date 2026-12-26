<?php

namespace ArchivedPostStatus\Archive;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

use ArchivedPostStatus\Status\PostStatusValue;

/**
 * Resolves whether archived content is treated as read-only.
 *
 * The map_meta_cap deny, the editor guard, and the row actions all ask
 * {@see self::applies_to()} rather than combining the mode and the status
 * themselves.
 *
 * @since 0.4.0
 */
final class ReadOnlyPolicy {

	/**
	 * Whether read-only mode is enabled for archived content.
	 *
	 * @since 0.4.0
	 * @return bool
	 */
	public static function enabled(): bool {

		/**
		 * Archived content is read-only by default.
		 *
		 * @since 0.3.5
		 * @param bool $is_read_only True by default.
		 * @return bool
		 */
		return (bool) apply_filters( 'aps_is_read_only', true );
	}

	/**
	 * Whether a post is read-only right now: read-only mode is enabled, the
	 * post's status is the resolved archived slug, and its type can be
	 * archived.
	 *
	 * An archived post of an unsupported type, such as a non-public one
	 * archived on 0.3.x, stays editable: the site has said the plugin does not
	 * manage that type.
	 *
	 * @since 0.4.0
	 * @param \WP_Post $post The post to test.
	 * @return bool
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- canonical filterable slug accessor.
	 */
	public static function applies_to( \WP_Post $post ): bool {
		return self::enabled()
			&& PostStatusValue::resolved_slug() === $post->post_status
			&& aps_is_supported_post_type( $post->post_type );
	}
}
