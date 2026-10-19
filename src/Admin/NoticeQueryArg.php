<?php

namespace ArchivedPostStatus\Admin;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

/**
 * The eight query-arg names that carry a bulk archive/unarchive result
 * across the post-list redirect: the two action counters, the id list the
 * Undo link reads, the four per-reason skip buckets, and the skipped total.
 *
 * {@see BulkActionResult} writes them, {@see BulkActionHandler} strips them
 * from the referer before a fresh redirect, and {@see PostList::query_vars()}
 * registers them as query vars and as `removable_query_args`.
 *
 * `aps_locked` and `aps_skipped` are prefixed because core's `edit.php` Bulk
 * Edit writes the bare `locked` and `skipped` names onto its own redirect,
 * and renders its own notice for `locked`.
 *
 * @since 0.4.0
 */
enum NoticeQueryArg: string {

	case Archived    = 'archived';
	case Unarchived  = 'unarchived';
	case Ids         = 'ids';
	case Locked      = 'aps_locked';
	case Denied      = 'denied';
	case NotFound    = 'not_found';
	case WrongStatus = 'wrong_status';
	case Skipped     = 'aps_skipped';

	/**
	 * All eight arg names, in declaration order.
	 *
	 * Derived from {@see self::cases()} rather than listed again, so the
	 * order can never drift from the case declarations above.
	 *
	 * @since 0.4.0
	 * @return string[]
	 */
	public static function values(): array {
		return array_map( static fn ( self $case ) => $case->value, self::cases() );
	}
}
