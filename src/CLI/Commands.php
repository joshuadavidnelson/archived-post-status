<?php

namespace ArchivedPostStatus\CLI;

use ArchivedPostStatus\Archive\ArchivableStatuses;
use ArchivedPostStatus\Archive\ArchiveAction;
use ArchivedPostStatus\Contracts\HookableInterface;
use ArchivedPostStatus\Hooks\HookDescriptor;
use ArchivedPostStatus\Status\PostStatusValue;
use ArchivedPostStatus\Status\SupportedPostTypes;
use WP_CLI;
use WP_CLI\Utils;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

/**
 * The `wp post archive` and `wp post unarchive` commands.
 *
 * @since 0.4.0
 */
final class Commands implements HookableInterface {

	/** Batches larger than this show a progress bar instead of a line per post. */
	private const PROGRESS_BAR_THRESHOLD = 20;

	/**
	 * @return HookDescriptor[]
	 */
	public function hooks(): array {
		return array( HookDescriptor::action( 'cli_init', array( $this, 'register_commands' ) ) );
	}

	/**
	 * Register the commands with WP-CLI.
	 *
	 * @since 0.4.0
	 */
	public function register_commands(): void {
		WP_CLI::add_command( 'post archive', array( $this, 'archive' ) );
		WP_CLI::add_command( 'post unarchive', array( $this, 'unarchive' ) );
	}

	/**
	 * Archive a post.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more IDs of posts to archive.
	 *
	 * [--force]
	 * : Only supported public post types with core non-trashed statuses can be archived. Use this flag to skip current status check.
	 *
	 * [--defer-term-counting]
	 * : Recalculate term count in batch, for a performance boost.
	 *
	 * ## EXAMPLES
	 *
	 *     # Archive a post
	 *     wp post archive 123
	 *
	 *     # Archive multiple posts
	 *     wp post archive 123 456 789
	 *
	 *     # Archive a post without checking the current status
	 *     wp post archive 123 --force
	 *
	 * @since 0.4.0
	 * @param array<int, string|int> $args       Positional post IDs passed to the command.
	 * @param array<string, mixed>   $assoc_args Associative flags (e.g. --force, --defer-term-counting).
	 */
	public function archive( array $args, array $assoc_args ): void {
		$this->run( ArchiveAction::Archive, $args, $assoc_args );
	}

	/**
	 * Unarchive a post.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more IDs of posts to unarchive.
	 *
	 * [--status=<status>]
	 * : Override the new status of the post(s).
	 *
	 * [--defer-term-counting]
	 * : Recalculate term count in batch, for a performance boost.
	 *
	 * ## EXAMPLES
	 *
	 *     wp post unarchive 123
	 *
	 * @since 0.4.0
	 * @param array<int, string|int> $args       Positional post IDs passed to the command.
	 * @param array<string, mixed>   $assoc_args Associative flags (e.g. --status, --defer-term-counting).
	 */
	public function unarchive( array $args, array $assoc_args ): void {
		$new_status = Utils\get_flag_value( $assoc_args, 'status', false );

		if ( ! $new_status ) {
			$this->run( ArchiveAction::Unarchive, $args, $assoc_args );
			return;
		}

		// PHP_INT_MAX is reserved for the plugin's own overrides, so
		// remove_filter() never touches a site's callback.
		$status_filter = static fn() => $new_status;

		add_filter( 'aps_unarchive_post_status', $status_filter, PHP_INT_MAX );
		try {
			$this->run( ArchiveAction::Unarchive, $args, $assoc_args );
		} finally {
			remove_filter( 'aps_unarchive_post_status', $status_filter, PHP_INT_MAX );
		}
	}

	/**
	 * Run an action on every post, then exit non-zero if any of them failed.
	 *
	 * @param ArchiveAction          $action     The action to perform.
	 * @param array<int, string|int> $args       Post IDs.
	 * @param array<string, mixed>   $assoc_args Associative flags.
	 */
	private function run( ArchiveAction $action, array $args, array $assoc_args ): void {
		$post_ids = array_map( 'intval', $args );
		$force    = (bool) Utils\get_flag_value( $assoc_args, 'force', false );
		$defer    = (bool) Utils\get_flag_value( $assoc_args, 'defer-term-counting', false );

		if ( $post_ids ) {
			_prime_post_caches( $post_ids );
		}

		if ( $defer ) {
			wp_defer_term_counting( true );
		}

		try {
			$failed = $this->process( $action, $post_ids, $force );
		} finally {
			if ( $defer ) {
				wp_defer_term_counting( false );
			}
		}

		if ( $failed ) {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Perform an action on each post and report the results.
	 *
	 * Failures are warnings, because WP_CLI::error() would stop the batch.
	 *
	 * @param ArchiveAction   $action   The action to perform.
	 * @param array<int, int> $post_ids Post IDs.
	 * @param bool            $force    Whether to skip the archivable-status check.
	 * @return bool Whether any post failed.
	 */
	private function process( ArchiveAction $action, array $post_ids, bool $force ): bool {
		$failed   = false;
		$progress = count( $post_ids ) > self::PROGRESS_BAR_THRESHOLD
			? Utils\make_progress_bar( $this->progress_label( $action ), count( $post_ids ) )
			: null;

		foreach ( $post_ids as $post_id ) {
			$error  = $this->perform( $action, $post_id, $force );
			$failed = $failed || null !== $error;

			if ( $progress ) {
				$progress->tick();
				continue;
			}

			if ( null === $error ) {
				WP_CLI::success( "{$action->past_tense()} post {$post_id}." );
				continue;
			}

			WP_CLI::warning( $error );
		}

		$progress?->finish();

		return $failed;
	}

	/**
	 * Check and perform an action on one post.
	 *
	 * @param ArchiveAction $action  The action to perform.
	 * @param int           $post_id The post ID.
	 * @param bool          $force   Whether to skip the archivable-status check.
	 * @return string|null Error message, or null on success.
	 */
	private function perform( ArchiveAction $action, int $post_id, bool $force ): ?string {
		$error = match ( $action ) {
			ArchiveAction::Archive   => $this->archive_error( $post_id, $force ),
			ArchiveAction::Unarchive => $this->unarchive_error( $post_id ),
		};

		if ( null !== $error ) {
			return $error;
		}

		return $action->perform( $post_id, $force ) ? null : "Failed to {$action->value} post {$post_id}.";
	}

	/**
	 * Why a post can't be archived, most specific reason first.
	 *
	 * @param int  $post_id The post ID.
	 * @param bool $force   Whether to skip the archivable-status check.
	 * @return string|null
	 */
	private function archive_error( int $post_id, bool $force ): ?string {
		$status = (string) get_post_status( $post_id );

		if ( ! SupportedPostTypes::includes( (string) get_post_type( $post_id ) ) ) {
			return "Post {$post_id} is not a supported post type.";
		}

		if ( PostStatusValue::resolved_slug() === $status ) {
			return "Post {$post_id} is already archived.";
		}

		$error = $this->access_error( ArchiveAction::Archive, $post_id );
		if ( null !== $error || $force || ArchivableStatuses::includes( $status ) ) {
			return $error;
		}

		return "Post {$post_id} cannot be archived, '{$status}' is not an archivable status.";
	}

	/**
	 * Why a post can't be unarchived.
	 *
	 * An archived post of an unsupported type can still be unarchived.
	 *
	 * @param int $post_id The post ID.
	 * @return string|null
	 */
	private function unarchive_error( int $post_id ): ?string {
		$is_archived = PostStatusValue::resolved_slug() === get_post_status( $post_id );

		if ( ! $is_archived && ! SupportedPostTypes::includes( (string) get_post_type( $post_id ) ) ) {
			return "Post {$post_id} is not a supported post type.";
		}

		$error = $this->access_error( ArchiveAction::Unarchive, $post_id );
		if ( null !== $error || $is_archived ) {
			return $error;
		}

		return "Post {$post_id} cannot be unarchived because it is not in the archive.";
	}

	/**
	 * Why the current user can't act on a post.
	 *
	 * The capability check is skipped when no `--user` is given, as in core's
	 * `wp post` commands. Locked posts are refused, as in the bulk actions.
	 *
	 * @param ArchiveAction $action  The action to perform.
	 * @param int           $post_id The post ID.
	 * @return string|null
	 */
	private function access_error( ArchiveAction $action, int $post_id ): ?string {
		if ( is_user_logged_in() && ! current_user_can( $action->capability(), $post_id ) ) {
			return "User does not have capability to {$action->value} post {$post_id}.";
		}

		return wp_check_post_lock( $post_id ) ? "Post {$post_id} is locked for editing." : null;
	}

	/**
	 * Label shown beside the progress bar.
	 *
	 * @param ArchiveAction $action The action being performed.
	 * @return string
	 */
	private function progress_label( ArchiveAction $action ): string {
		return match ( $action ) {
			// translators: progress message for the WP-CLI archive command.
			ArchiveAction::Archive   => __( 'Archiving', 'archived-post-status' ),
			// translators: progress message for the WP-CLI unarchive command.
			ArchiveAction::Unarchive => __( 'Unarchiving', 'archived-post-status' ),
		};
	}
}
