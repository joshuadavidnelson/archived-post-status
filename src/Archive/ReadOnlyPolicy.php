<?php

namespace ArchivedPostStatus\Archive;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

use ArchivedPostStatus\Status\PostStatusValue;

/**
 * Resolves whether archived content is treated as read-only.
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
	 * Whether a post is read-only.
	 *
	 * An archived post of an unsupported type, such as a non-public one
	 * archived on 0.3.x, stays editable.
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
