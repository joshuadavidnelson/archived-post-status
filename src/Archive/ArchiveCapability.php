<?php

namespace ArchivedPostStatus\Archive;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

use ArchivedPostStatus\Contracts\HookableInterface;
use ArchivedPostStatus\Hooks\HookDescriptor;

/**
 * Maps the `aps_archive_post` and `aps_unarchive_post` meta capabilities.
 *
 * Both resolve to capabilities that roles already hold, as core's `edit_post`
 * does, so no role needs a new capability.
 *
 * @since 0.4.0
 */
final class ArchiveCapability implements HookableInterface {

	/** Statuses core guards with `edit_published_posts`. */
	private const PUBLISHED_STATUSES = array( 'publish', 'future' );

	/** Statuses core guards with `publish_posts`. */
	private const PUBLISHING_STATUSES = array( 'publish', 'future', 'private' );

	/**
	 * @return array<int, HookDescriptor>
	 */
	public function hooks(): array {
		return array(
			HookDescriptor::filter( 'map_meta_cap', array( $this, 'map' ), 10, 4 ),
		);
	}

	/**
	 * Map the plugin's meta capabilities to the ones the user needs.
	 *
	 * @since 0.4.0
	 * @param array<int, string> $caps    Primitive capabilities required.
	 * @param string             $cap     The capability being mapped.
	 * @param int                $user_id The user ID being checked.
	 * @param array<int, mixed>  $args    Optional post ID or object. Without one, the check is for others' posts.
	 * @return array<int, string>
	 */
	public function map( array $caps, string $cap, int $user_id, array $args ): array {
		// Runs on every capability check.
		$action = $this->action_for( $cap );
		if ( ! $action ) {
			return $caps;
		}

		$context = $args[0] ?? 0;
		$post_id = $context instanceof \WP_Post ? $context->ID : (int) $context;
		$post    = $post_id > 0 ? get_post( $post_id ) : null;

		$live_primitive = $post ? $this->live_primitive( $action, $post ) : null;
		$default        = $this->default_capability( $post, $user_id, $live_primitive );
		$capability     = $this->filtered_capability( $action, $default, $post_id );

		// A site can return the plugin's own capability after granting it to a role.
		$required = $this->action_for( $capability )
			? array( $capability )
			: map_meta_cap( $capability, $user_id, $post_id );

		if ( $post && $live_primitive && $capability === $default ) {
			$required[] = PostTypeCapabilityPrimitive::resolve( $post->post_type, $live_primitive );
		}

		return array_values( array_unique( $required ) );
	}

	/**
	 * The action one of the plugin's meta capabilities belongs to.
	 *
	 * @since 0.4.0
	 * @param string $capability The capability being mapped.
	 * @return ArchiveAction|null Null for any other capability.
	 */
	private function action_for( string $capability ): ?ArchiveAction {
		return match ( $capability ) {
			ArchiveAction::Archive->capability()   => ArchiveAction::Archive,
			ArchiveAction::Unarchive->capability() => ArchiveAction::Unarchive,
			default                                => null,
		};
	}

	/**
	 * The primitive needed to change what is published, if the action does.
	 *
	 * @since 0.4.0
	 * @param ArchiveAction $action The action being checked.
	 * @param \WP_Post      $post   The post being checked.
	 * @return string|null
	 */
	private function live_primitive( ArchiveAction $action, \WP_Post $post ): ?string {
		if ( ArchiveAction::Archive === $action ) {
			return in_array( $post->post_status, self::PUBLISHED_STATUSES, true ) ? 'edit_published_posts' : null;
		}

		$restored_status = UnarchiveOperation::restored_status( $post->ID );

		return in_array( $restored_status, self::PUBLISHING_STATUSES, true ) ? 'publish_posts' : null;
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
	 * @param int           $user_id        The user being checked.
	 * @param string|null   $live_primitive Primitive needed to change what is published, if it changes.
	 * @return string
	 */
	private function default_capability( ?\WP_Post $post, int $user_id, ?string $live_primitive ): string {
		if ( ! $post ) {
			return 'edit_others_posts';
		}

		if ( $user_id && (int) $post->post_author === $user_id ) {
			return PostTypeCapabilityPrimitive::resolve( $post->post_type, $live_primitive ?? 'edit_posts' );
		}

		return PostTypeCapabilityPrimitive::resolve( $post->post_type, 'edit_others_posts' );
	}

	/**
	 * Let a site replace the default capability.
	 *
	 * @since 0.4.0
	 * @param ArchiveAction $action  The action being checked.
	 * @param string        $default The default capability.
	 * @param int           $post_id The post ID, or 0.
	 * @return string
	 */
	private function filtered_capability( ArchiveAction $action, string $default, int $post_id ): string {
		if ( ArchiveAction::Archive === $action ) {
			/**
			 * Default capability to grant ability to archive content.
			 *
			 * With post context the default is ownership-aware: the post's own
			 * author needs `edit_posts`, anyone else `edit_others_posts`. A
			 * published or scheduled post also needs `edit_published_posts`.
			 * Returning another capability replaces all of these checks.
			 *
			 * @since 0.4.0
			 * @param string $capability The user capability to archive content.
			 * @param int    $post_id    Optional. The post ID to check against.
			 * @return string
			 */
			return (string) apply_filters( 'aps_default_archive_capability', $default, $post_id );
		}

		/**
		 * Default capability to grant ability to unarchive content.
		 *
		 * Ownership-aware like `aps_default_archive_capability`: the post's
		 * own author needs `edit_posts`, anyone else `edit_others_posts`.
		 * Restoring to a published, scheduled or private status also needs
		 * `publish_posts`. Returning another capability replaces all of
		 * these checks.
		 *
		 * @since 0.4.0
		 * @param string $capability The user capability to unarchive content.
		 * @param int    $post_id    Optional. The post ID to check against.
		 * @return string
		 */
		return (string) apply_filters( 'aps_default_unarchive_capability', $default, $post_id );
	}
}
