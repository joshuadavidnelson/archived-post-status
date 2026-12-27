<?php

namespace ArchivedPostStatus\Admin;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

use ArchivedPostStatus\Contracts\HookableInterface;
use ArchivedPostStatus\Hooks\HookDescriptor;

/**
 * Admin notices functionality for archive operations.
 *
 * Skips are reported as one notice led by the URL's `aps_skipped=N` total,
 * followed by a breakdown of the per-reason buckets.
 *
 * @since 0.4.0
 */
final class Notices implements HookableInterface {

	/**
	 * Screen bases on which archive/unarchive notices are allowed to render.
	 *
	 * Every redirect that should produce a notice lands on edit.php — both
	 * {@see BulkActionHandler::get_redirect_url()} and
	 * {@see PostEditorGuard::redirect_to_list()} — so `edit` is the only base
	 * here. A new redirect surface must either land on one of these screens or
	 * add its base to this list.
	 *
	 * @since 0.4.0
	 * @var string[]
	 */
	private const ALLOWED_SCREEN_BASES = array( 'edit' );

	/**
	 * The reason-skip buckets read by {@see build_notices()}, in the order they
	 * appear in the skip notice's breakdown.
	 *
	 * @since 0.4.0
	 * @var string[]
	 */
	private const BUCKET_NAMES = array(
		NoticeQueryArg::Locked->value,
		NoticeQueryArg::Denied->value,
		NoticeQueryArg::NotFound->value,
		NoticeQueryArg::WrongStatus->value,
	);

	/**
	 * Return an array of HookDescriptor objects.
	 *
	 * @since 0.4.0
	 * @return HookDescriptor[]
	 */
	public function hooks(): array {
		return array(
			HookDescriptor::action( 'admin_notices', array( $this, 'display_notices' ) ),
		);
	}

	/**
	 * Display admin notices for archive/unarchive operations.
	 *
	 * @since 0.4.0
	 * @return void
	 */
	public function display_notices(): void {
		/**
		 * Filters whether the archive/unarchive admin notices should render.
		 *
		 * Return false to suppress the post-action notices entirely, success and
		 * skip-reason alike. Checked before screen detection or any query-var reads.
		 *
		 * @since 0.4.0
		 * @param bool $enabled Whether to render the notices. Default true.
		 * @return bool
		 */
		if ( ! apply_filters( 'aps_enable_notices', true ) ) {
			return;
		}

		if ( ! $this->should_show_notices() ) {
			return;
		}

		$current_post_type = $this->get_current_post_type();
		if ( ! $current_post_type ) {
			return;
		}

		$notices = $this->build_notices( $current_post_type );

		if ( ! empty( $notices ) ) {
			$this->render_notices( $notices );
		}
	}

	/**
	 * Render the notices.
	 *
	 * @since 0.4.0
	 * @param array<int, string> $notices Array of notice messages.
	 * @return void
	 */
	private function render_notices( array $notices ): void {
		$combined_message = implode( ' ', $notices );

		// wp_admin_notice() landed in WordPress 6.4, and this plugin still
		// supports older versions. Plugin Check can't see this guard; see
		// .github/workflows/plugin-check.yml.
		if ( function_exists( 'wp_admin_notice' ) ) {
			wp_admin_notice(
				$combined_message,
				array(
					'id'                 => 'message',
					'additional_classes' => array( 'updated' ),
					'dismissible'        => true,
				)
			);
			return;
		}

		// Fallback for WordPress < 6.4.0 — the same markup wp_admin_notice()
		// produces for these arguments, so older installs see the notice too.
		printf(
			'<div id="message" class="notice notice-success is-dismissible"><p>%s</p></div>',
			wp_kses_post( $combined_message )
		);
	}

	/**
	 * Check if notices should be shown on current screen.
	 *
	 * @since 0.4.0
	 * @return bool
	 */
	private function should_show_notices(): bool {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return false;
		}

		return in_array( $screen->base, self::ALLOWED_SCREEN_BASES, true );
	}

	/**
	 * Get the current post type.
	 *
	 * @since 0.4.0
	 * @return string|null
	 */
	private function get_current_post_type(): ?string {
		global $post_type;

		if ( $post_type ) {
			return $post_type;
		}

		// Read-only: this only picks which post type's list URL a notice links
		// back to. The action that produced the notice verified its own nonce
		// before redirecting here, and nothing below changes state.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['post_type'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return sanitize_key( wp_unslash( $_GET['post_type'] ) );
		}

		return get_post_type() ?: null;
	}

	/**
	 * Build notices from query variables.
	 *
	 * @since 0.4.0
	 * @param string $post_type The current post type.
	 * @return array<int, string> List of formatted notice message strings.
	 */
	private function build_notices( string $post_type ): array {
		$notices = array();
		$ids     = get_query_var( NoticeQueryArg::Ids->value, false );

		$archived = get_query_var( NoticeQueryArg::Archived->value, false );
		if ( $archived ) {
			$notices[] = $this->build_archive_notice( absint( $archived ), $this->parse_ids( $ids ), $post_type );
		}

		$unarchived = get_query_var( NoticeQueryArg::Unarchived->value, false );
		if ( $unarchived ) {
			$notices[] = $this->build_unarchive_notice( absint( $unarchived ), $this->parse_ids( $ids ) );
		}

		$buckets = array();
		foreach ( self::BUCKET_NAMES as $bucket ) {
			$count = (int) get_query_var( $bucket, false );
			if ( $count > 0 ) {
				$buckets[ $bucket ] = $count;
			}
		}

		$total = (int) get_query_var( NoticeQueryArg::Skipped->value, false );
		if ( $total <= 0 ) {
			$total = array_sum( $buckets );
		}

		if ( $total > 0 ) {
			$notices[] = $this->build_skipped_notice( $total, $buckets );
		}

		return $notices;
	}

	/**
	 * Build the skip notice.
	 *
	 * @since 0.4.0
	 *
	 * @param int                $total   Number of skipped posts.
	 * @param array<string, int> $buckets Non-zero post count per reason, in display order.
	 * @return string The translation-ready notice.
	 */
	private function build_skipped_notice( int $total, array $buckets ): string {
		$reasons = array();
		foreach ( $buckets as $bucket => $count ) {
			$reasons[] = $this->format_reason( (string) $bucket, $count );
		}
		$reasons = array_filter( $reasons );

		if ( ! $reasons ) {
			return sprintf(
				/* translators: %s: Number of posts skipped */
				_n( '%s post skipped.', '%s posts skipped.', $total, 'archived-post-status' ),
				number_format_i18n( $total )
			);
		}

		return sprintf(
			/* translators: 1: Number of posts skipped, 2: List of the reasons, each with its own count (e.g. "1 is locked by another user and 2 you are not allowed to change") */
			_n( '%1$s post skipped: %2$s.', '%1$s posts skipped: %2$s.', $total, 'archived-post-status' ),
			number_format_i18n( $total ),
			wp_sprintf( '%l', $reasons )
		);
	}

	/**
	 * Format one reason's count.
	 *
	 * The strings stay inline in each `match` arm because i18n scanners require
	 * literal arguments to `_n()`.
	 *
	 * @param string $bucket Bucket name (one of {@see self::BUCKET_NAMES}).
	 * @param int    $count  Non-zero post count for this bucket.
	 * @return string The fragment, or '' for an unknown bucket.
	 */
	private function format_reason( string $bucket, int $count ): string {
		$message = match ( $bucket ) {
			NoticeQueryArg::Locked->value =>
				/* translators: %s: Number of posts skipped because another user is editing them */
				_n( '%s is locked by another user', '%s are locked by another user', $count, 'archived-post-status' ),
			NoticeQueryArg::Denied->value =>
				/* translators: %s: Number of posts skipped because the user lacks the capability */
				_n( '%s you are not allowed to change', '%s you are not allowed to change', $count, 'archived-post-status' ),
			NoticeQueryArg::NotFound->value =>
				/* translators: %s: Number of posts skipped because they could not be located */
				_n( '%s no longer exists or is unsupported', '%s no longer exist or are unsupported', $count, 'archived-post-status' ),
			NoticeQueryArg::WrongStatus->value =>
				/* translators: %s: Number of posts skipped because their status disqualifies them */
				_n( '%s has an ineligible status', '%s have an ineligible status', $count, 'archived-post-status' ),
			default => '',
		};

		return '' === $message ? '' : sprintf( $message, number_format_i18n( $count ) );
	}

	/**
	 * Build archive success notice.
	 *
	 * @since 0.4.0
	 * @param int             $count     The number of posts archived.
	 * @param array<int, int> $ids       Array of post IDs archived.
	 * @param string          $post_type The post type.
	 * @return string
	 */
	private function build_archive_notice( int $count, array $ids, string $post_type ): string {
		$message = sprintf(
			/* translators: %s: Number of posts archived */
			_n(
				'%s post moved to the Archive.',
				'%s posts moved to the Archive.',
				$count,
				'archived-post-status'
			),
			number_format_i18n( $count )
		);

		if ( ! empty( $ids ) ) {
			$ids_string = implode( ',', array_map( 'absint', $ids ) );
			$undo_url   = wp_nonce_url(
				admin_url( "edit.php?post_type={$post_type}&doaction=undo&action=unarchive&ids={$ids_string}" ),
				'bulk-posts'
			);
			$message   .= sprintf(
				' <a href="%s">%s</a>',
				esc_url( $undo_url ),
				/* translators: label for the undo link appended to the archive success notice. */
				__( 'Undo', 'archived-post-status' )
			);
		}

		return $message;
	}

	/**
	 * Build unarchive success notice.
	 *
	 * @since 0.4.0
	 * @param int             $count The number of posts unarchived.
	 * @param array<int, int> $ids   Array of post IDs unarchived.
	 * @return string
	 */
	private function build_unarchive_notice( int $count, array $ids ): string {
		$message = sprintf(
			/* translators: %s: Number of posts unarchived */
			_n(
				'%s post restored from the Archive.',
				'%s posts restored from the Archive.',
				$count,
				'archived-post-status'
			),
			number_format_i18n( $count )
		);

		if ( 1 === count( $ids ) ) {
			$post_id = absint( $ids[0] );

			/**
			 * Default capability to grant ability to edit a post.
			 *
			 * @since 0.4.0
			 * @param string $capability The user capability to edit content.
			 * @param int    $post_id    Optional. The post ID to check against.
			 * @return string
			 */
			$capability = (string) apply_filters( 'aps_default_edit_capability', 'edit_post', $post_id );

			if ( current_user_can( $capability, $post_id ) ) {
				$post_type_object = get_post_type_object( get_post_type( $post_id ) );
				if ( $post_type_object ) {
					$edit_link = sprintf(
						' <a href="%s">%s</a>',
						esc_url( get_edit_post_link( $post_id ) ),
						esc_html( $post_type_object->labels->edit_item )
					);
					$message  .= $edit_link;
				}
			}
		}

		return $message;
	}

	/**
	 * Parse IDs from query variable.
	 *
	 * WordPress may hand this a CSV string, a real int array, or an array whose
	 * first element is itself a CSV string; all three normalize to int[].
	 *
	 * @since 0.4.0
	 * @param mixed $ids The IDs from query variable.
	 * @return array<int, int> Sanitized post IDs (absint-filtered, non-zero).
	 */
	private function parse_ids( $ids ): array {
		if ( ! $ids ) {
			return array();
		}

		if ( is_string( $ids ) ) {
			$ids = preg_replace( '/[^0-9,]/', '', $ids );
			$ids = explode( ',', $ids );
		}

		// An array whose first element is itself a CSV string.
		if ( is_array( $ids ) && isset( $ids[0] ) && is_string( $ids[0] ) && str_contains( $ids[0], ',' ) ) {
			$ids_string = preg_replace( '/[^0-9,]/', '', $ids[0] );
			$ids        = explode( ',', $ids_string );
		}

		$ids = (array) $ids;
		return array_filter( array_map( 'absint', $ids ) );
	}
}
