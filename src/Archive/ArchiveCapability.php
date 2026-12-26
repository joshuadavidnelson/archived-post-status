<?php

namespace ArchivedPostStatus\Archive;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

/**
 * Resolves whether the current user is permitted to archive / unarchive a post.
 *
 * @since 0.4.0
 */
final class ArchiveCapability {

	/**
	 * Statuses that take a post offline when it is archived, for which core
	 * asks for `edit_published_posts`.
	 *
	 * @var string[]
	 */
	private const PUBLISHED_STATUSES = array( 'publish', 'future' );

	/**
	 * Statuses that core asks for `publish_posts` to set.
	 *
	 * @var string[]
	 */
	private const PUBLISHING_STATUSES = array( 'publish', 'future', 'private' );

	/**
	 * Whether the current user can archive content.
	 *
	 * @since 0.4.0
	 * @param int $post_id Optional. The post ID to check against. Default 0.
	 * @return bool
	 */
	public static function can_archive( int $post_id = 0 ): bool {

		$post           = $post_id > 0 ? get_post( $post_id ) : null;
		$live_primitive = $post && in_array( $post->post_status, self::PUBLISHED_STATUSES, true )
			? 'edit_published_posts'
			: null;
		$default        = self::default_capability( $post, $live_primitive );

		/**
		 * Default capability to grant ability to archive content.
		 *
		 * With post context the default is ownership-aware: the post's own
		 * author needs the post type's `edit_posts` primitive, or its
		 * `edit_published_posts` when the post is published or scheduled;
		 * anyone else needs its `edit_others_posts`, plus
		 * `edit_published_posts` for a published or scheduled post. Without
		 * post context the stricter `edit_others_posts` is the default. A
		 * capability returned here in place of the default replaces all of
		 * these checks.
		 *
		 * @since 0.4.0
		 * @param string $capability The user capability to archive content.
		 * @param int    $post_id    Optional. The post ID to check against.
		 * @return string
		 */
		$capability = (string) apply_filters( 'aps_default_archive_capability', $default, $post_id );

		return current_user_can( $capability, $post_id )
			&& ( $capability !== $default || self::can_change_live_post( $post, $live_primitive ) );
	}

	/**
	 * Whether the current user can unarchive content.
	 *
	 * @since 0.4.0
	 * @param int $post_id Optional. The post ID to check against. Default 0.
	 * @return bool
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- the operation owns the restore status.
	 */
	public static function can_unarchive( int $post_id = 0 ): bool {

		$post           = $post_id > 0 ? get_post( $post_id ) : null;
		$live_primitive = $post && in_array( UnarchiveOperation::restored_status( $post_id ), self::PUBLISHING_STATUSES, true )
			? 'publish_posts'
			: null;
		$default        = self::default_capability( $post, $live_primitive );

		/**
		 * Default capability to grant ability to unarchive content.
		 *
		 * Ownership-aware like `aps_default_archive_capability`: the post's
		 * own author needs the post type's `edit_posts` primitive, or its
		 * `publish_posts` when unarchiving would publish, schedule or
		 * privately publish the post; anyone else needs its
		 * `edit_others_posts`, plus `publish_posts` in the same case. A
		 * capability returned here in place of the default replaces all of
		 * these checks.
		 *
		 * @since 0.4.0
		 * @param string $capability The user capability to unarchive content.
		 * @param int    $post_id    Optional. The post ID to check against.
		 * @return string
		 */
		$capability = (string) apply_filters( 'aps_default_unarchive_capability', $default, $post_id );

		return current_user_can( $capability, $post_id )
			&& ( $capability !== $default || self::can_change_live_post( $post, $live_primitive ) );
	}

	/**
	 * Resolve the ownership-aware default capability for a post context.
	 *
	 * Deliberately resolves to post type primitives rather than the
	 * `edit_post` meta cap: PostEditorGuard denies `edit_post` on archived
	 * posts while read-only mode is active, and routing these checks
	 * through primitives keeps archiving, unarchiving, and author view
	 * access independent of that editing deny.
	 *
	 * @since 0.4.0
	 * @param \WP_Post|null $post           The post to check against; null for screen-level checks.
	 * @param string|null   $live_primitive Primitive needed because the action changes what is
	 *                                      published, or null when it does not.
	 * @return string
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- shared post-type-primitive lookup.
	 */
	private static function default_capability( ?\WP_Post $post, ?string $live_primitive ): string {
		if ( ! $post ) {
			return 'edit_others_posts';
		}

		$user_id = get_current_user_id();

		if ( $user_id && (int) $post->post_author === $user_id ) {
			return PostTypeCapabilityPrimitive::resolve( $post->post_type, $live_primitive ?? 'edit_posts' );
		}

		return PostTypeCapabilityPrimitive::resolve( $post->post_type, 'edit_others_posts' );
	}

	/**
	 * Whether the current user may make the change to what is published, on top
	 * of the ownership-aware default.
	 *
	 * A role can edit others' drafts without being trusted to publish them or
	 * take them down, and one ownership primitive cannot express both.
	 *
	 * @since 0.4.0
	 * @param \WP_Post|null $post           The post to check against; null for screen-level checks.
	 * @param string|null   $live_primitive Primitive needed because the action changes what is
	 *                                      published, or null when it does not.
	 * @return bool
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- shared post-type-primitive lookup.
	 */
	private static function can_change_live_post( ?\WP_Post $post, ?string $live_primitive ): bool {
		return ! $post
			|| null === $live_primitive
			|| current_user_can( PostTypeCapabilityPrimitive::resolve( $post->post_type, $live_primitive ) );
	}
}
