<?php

namespace ArchivedPostStatus\Admin;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

/**
 * The eight query-arg names that carry a bulk archive/unarchive result
 * across the post-list redirect.
 *
 * `aps_locked` and `aps_skipped` are prefixed because core's Bulk Edit uses
 * the bare names on its own redirect.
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
