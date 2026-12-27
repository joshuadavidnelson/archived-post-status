<?php

namespace ArchivedPostStatus\Archive;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

/**
 * Resolves whether the current user is permitted to view archived content.
 *
 * @since 0.4.0
 */
final class ViewCapability {

	/**
	 * Whether the current user can view archived content.
	 *
	 * @since 0.4.0
	 * @param int    $post_id   Optional. The post ID to check against. Default 0.
	 * @param string $post_type Optional. The post type to check when there is no post.
	 * @return bool
	 */
	public static function granted( int $post_id = 0, string $post_type = '' ): bool {
		$post     = $post_id > 0 ? get_post( $post_id ) : null;
		$user_id  = get_current_user_id();
		$required = $post
			? self::required_for( $post, $user_id )
			: self::capability( $post_id, $post_type, $user_id );

		return current_user_can( $required, $post_id );
	}

	/**
	 * The post types whose archived content the current user can view.
	 *
	 * @since 0.4.0
	 * @return array<int, string>
	 */
	public static function granted_post_types(): array {
		return array_values(
			array_filter( get_post_types(), static fn( string $post_type ) => self::granted( 0, $post_type ) )
		);
	}

	/**
	 * The capability a given user needs to view an archived post.
	 *
	 * As in core, a post's own author needs only `read`, whatever
	 * `aps_default_read_capability` returns.
	 *
	 * @since 0.4.0
	 * @param \WP_Post $post    The archived post.
	 * @param int      $user_id The user being checked.
	 * @return string
	 */
	public static function required_for( \WP_Post $post, int $user_id ): string {
		if ( $user_id && (int) $post->post_author === $user_id ) {
			$own_primitive = PostTypeCapabilityPrimitive::resolve( $post->post_type, 'read' );
			if ( user_can( $user_id, $own_primitive ) ) {
				return $own_primitive;
			}
		}

		return self::capability( $post->ID, $post->post_type, $user_id );
	}

	/**
	 * The filterable capability needed to view others' archived content.
	 *
	 * @since 0.4.0
	 * @param int    $post_id   The post ID, or 0.
	 * @param string $post_type The post type, or an empty string.
	 * @param int    $user_id   The user being checked.
	 * @return string
	 */
	private static function capability( int $post_id, string $post_type, int $user_id ): string {
		$capability     = 'read_private_posts';
		$type_primitive = PostTypeCapabilityPrimitive::resolve( $post_type, $capability );

		// Either one shows archived content of a type with its own capabilities.
		if ( $type_primitive !== $capability && user_can( $user_id, $type_primitive ) ) {
			$capability = $type_primitive;
		}

		/**
		 * Default capability to grant ability to view Archived content.
		 *
		 * @since 0.3.0
		 * @param string $capability The user capability to view archived content.
		 * @param int    $post_id    Optional. The post ID to check against.
		 * @return string
		 */
		return (string) apply_filters( 'aps_default_read_capability', $capability, $post_id );
	}
}
