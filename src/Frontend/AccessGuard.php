<?php

namespace ArchivedPostStatus\Frontend;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

use ArchivedPostStatus\Archive\PostTypeCapabilityPrimitive;
use ArchivedPostStatus\Archive\ViewCapability;
use ArchivedPostStatus\Contracts\HookableInterface;
use ArchivedPostStatus\Hooks\HookDescriptor;
use ArchivedPostStatus\Status\PostStatusValue;

/**
 * Enforces view-capability access for archived content.
 *
 * 404s single archived posts and limits post lists for users who lack the
 * capability from `aps_default_read_capability`. REST and other `read_post`
 * checks go through {@see self::require_view_capability()}.
 *
 * @since 0.4.0
 */
final class AccessGuard implements HookableInterface {

	/**
	 * @return array<int, HookDescriptor>
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- HookDescriptor named constructors.
	 */
	public function hooks(): array {
		return array(
			HookDescriptor::action( 'template_redirect', array( $this, 'enforce_access' ) ),
			HookDescriptor::filter( 'posts_where', array( $this, 'limit_lists_to_own' ), 10, 2 ),
			HookDescriptor::filter( 'wp_count_posts', array( $this, 'count_own_archived' ), 10, 3 ),
			HookDescriptor::filter( 'map_meta_cap', array( $this, 'require_view_capability' ), 10, 4 ),
		);
	}

	/**
	 * Redirect or 404 if the current visitor cannot view the archived post.
	 *
	 * Only acts on singular archived posts. Archive list pages and all other
	 * query types are left unchanged.
	 *
	 * @since 0.4.0
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- canonical filterable slug accessor.
	 */
	public function enforce_access(): void {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || PostStatusValue::resolved_slug() !== $post->post_status ) {
			return;
		}

		// A site that registers the status as public has explicitly decided
		// archived posts are world-readable, so stand down: the check below
		// would 404 visitors holding no capabilities, which no filter can
		// satisfy. The registered status object is the source of truth because
		// it is what the filters actually produced.
		$status = get_post_status_object( PostStatusValue::resolved_slug() );
		if ( $status && ! empty( $status->public ) ) {
			return;
		}

		if ( ! aps_current_user_can_view( $post->ID ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	/**
	 * Limit archived posts in lists to the user's own, unless they can view all.
	 *
	 * Core includes private statuses for anyone with `read_private_posts`,
	 * whatever the plugin's read capability is. A front-end query that names
	 * its own post_status is left alone. The admin list also keeps every post
	 * for users who can unarchive them.
	 *
	 * @since 0.4.0
	 * @param string    $where The WHERE clause.
	 * @param \WP_Query $query The query being filtered.
	 * @return string
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- canonical filterable slug accessor.
	 */
	public function limit_lists_to_own( string $where, \WP_Query $query ): string {
		$is_admin_list = is_admin() && $query->is_main_query();
		if ( $query->get( 'post_status' ) && ! $is_admin_list ) {
			return $where;
		}

		$slug = PostStatusValue::resolved_slug();
		if ( ! is_user_logged_in() || is_post_status_viewable( $slug ) || aps_current_user_can_view() ) {
			return $where;
		}

		if ( $is_admin_list && aps_current_user_can_unarchive() ) {
			return $where;
		}

		global $wpdb;

		return $where . $wpdb->prepare(
			" AND ( {$wpdb->posts}.post_status <> %s OR {$wpdb->posts}.post_author = %d )",
			$slug,
			get_current_user_id()
		);
	}

	/**
	 * Count only the user's own archived posts, unless they can view or
	 * unarchive all.
	 *
	 * Matches the rows {@see self::limit_lists_to_own()} leaves in the list, as
	 * core does for private posts.
	 *
	 * @since 0.4.0
	 * @param \stdClass $counts Post counts keyed by status.
	 * @param string    $type   Post type.
	 * @param string    $perm   'readable' when the count is limited to the current user.
	 * @return \stdClass
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- canonical filterable slug accessor.
	 */
	public function count_own_archived( \stdClass $counts, string $type, string $perm ): \stdClass {
		$slug = PostStatusValue::resolved_slug();
		if ( 'readable' !== $perm || empty( $counts->$slug ) || is_post_status_viewable( $slug ) ) {
			return $counts;
		}

		if ( aps_current_user_can_view() || aps_current_user_can_unarchive() ) {
			return $counts;
		}

		global $wpdb;

		$counts->$slug = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s AND post_author = %d",
				$type,
				$slug,
				get_current_user_id()
			)
		);

		return $counts;
	}

	/**
	 * Add the view capability to `read_post` checks on archived posts.
	 *
	 * Core's own `read_post` rules apply too. A status that is public for the
	 * current user needs nothing more.
	 *
	 * @since 0.4.0
	 * @param array<int, string> $caps    Primitive capabilities required.
	 * @param string             $cap     The capability being mapped.
	 * @param int                $user_id The user ID being checked.
	 * @param array<int, mixed>  $args    Context arguments.
	 * @return array<int, string>
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- view policy and primitive lookups.
	 */
	public function require_view_capability( array $caps, string $cap, int $user_id, array $args ): array {
		// Runs on most capability checks, so bail before get_post().
		if ( empty( $args[0] ) || ! str_starts_with( $cap, 'read_' ) ) {
			return $caps;
		}

		$post = get_post( $args[0] );
		$slug = PostStatusValue::resolved_slug();
		if ( ! $post || $slug !== $post->post_status || is_post_status_viewable( $slug ) ) {
			return $caps;
		}

		// A type with `map_meta_cap => false` arrives as its own primitive.
		if ( 'read_post' !== $cap && PostTypeCapabilityPrimitive::resolve( $post->post_type, 'read_post' ) !== $cap ) {
			return $caps;
		}

		$required = ViewCapability::required_for( $post, $user_id );
		if ( $required === $cap ) {
			return $caps;
		}

		return array_merge( $caps, map_meta_cap( $required, $user_id, $post->ID ) );
	}
}
