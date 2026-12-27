<?php

namespace ArchivedPostStatus\Admin;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

use ArchivedPostStatus\Archive\ArchiveMeta;
use ArchivedPostStatus\Contracts\HookableInterface;
use ArchivedPostStatus\Hooks\HookDescriptor;
use ArchivedPostStatus\Hooks\HookLoader;
use ArchivedPostStatus\Status\ArchiveLabel;
use ArchivedPostStatus\Status\PostStatusValue;
use ArchivedPostStatus\Status\SupportedPostTypes;

/**
 * Adds an "Archived" column to the post list table.
 *
 * The column appears only when viewing the archived post status filter,
 * showing archived date, user, and previous status for each row, and supports
 * sorting by archived date.
 *
 * @since 0.4.0
 */
final class ArchiveColumn implements HookableInterface {

	/** The column key used in all column hook names and checks. */
	public const COLUMN_KEY = 'aps_archived';

	/**
	 * @since 0.4.0
	 * @return array<int, HookDescriptor>
	 */
	public function hooks(): array {
		return array(
			HookDescriptor::filter( 'the_posts', array( $this, 'prime_archive_user_cache' ), 10, 2 ),
			HookDescriptor::action( 'wp_loaded', array( $this, 'register_post_type_hooks' ) ),
		);
	}

	/**
	 * Register the per-post-type column hooks once custom post types exist.
	 *
	 * `hooks()` runs on `plugins_loaded`, before custom post types register on
	 * `init`, so enumerating supported post types there would permanently miss
	 * them. `wp_loaded` postdates every `init` priority, not just the
	 * conventional 10.
	 *
	 * @since 0.4.0
	 * @return void
	 */
	public function register_post_type_hooks(): void {
		( new HookLoader() )->register( $this->post_type_hooks() );
	}

	/**
	 * Build the column hook descriptors for each supported post type.
	 *
	 * @since 0.4.0
	 * @return array<int, HookDescriptor>
	 */
	private function post_type_hooks(): array {
		$descriptors = array();

		foreach ( SupportedPostTypes::all() as $post_type ) {
			$descriptors[] = HookDescriptor::filter(
				"manage_{$post_type}_posts_columns",
				array( $this, 'add_column' )
			);
			$descriptors[] = HookDescriptor::action(
				"manage_{$post_type}_posts_custom_column",
				array( $this, 'render_cell' ),
				10,
				2
			);
			$descriptors[] = HookDescriptor::filter(
				"manage_edit-{$post_type}_sortable_columns",
				array( $this, 'register_sortable' )
			);
		}

		return $descriptors;
	}

	// -----------------------------------------------------------------------
	// Column registration
	// -----------------------------------------------------------------------

	/**
	 * Add the Archived column header — only when viewing the archived filter.
	 *
	 * Gating on post_status prevents the column appearing on the 'All' view
	 * or other status filters where the cells would all be empty.
	 *
	 * @param array<string, string> $columns Column header map (column key => label).
	 * @return array<string, string>
	 */
	public function add_column( array $columns ): array {
		if ( ! in_array( PostStatusValue::resolved_slug(), (array) get_query_var( 'post_status' ), true ) ) {
			return $columns;
		}

		// Replaces core's Date column: its "Published"/"Last Modified" labels
		// are misleading for archived rows.
		unset( $columns['date'] );

		// core's print_column_headers() echoes header values as raw HTML.
		$columns[ self::COLUMN_KEY ] = esc_html( ArchiveLabel::value() );

		return $columns;
	}

	/**
	 * Register the column as sortable — only when viewing the archived filter.
	 *
	 * @param array<string, string> $columns Sortable column map (column key => orderby key).
	 * @return array<string, string>
	 */
	public function register_sortable( array $columns ): array {
		if ( ! in_array( PostStatusValue::resolved_slug(), (array) get_query_var( 'post_status' ), true ) ) {
			return $columns;
		}

		$columns[ self::COLUMN_KEY ] = self::COLUMN_KEY;

		return $columns;
	}

	// -----------------------------------------------------------------------
	// User-cache priming
	// -----------------------------------------------------------------------

	/**
	 * Prime the user cache for the whole page of rows in one query.
	 *
	 * Core primes the author cache but not this plugin's separate archive-user
	 * meta, so without this {@see self::archiver_name()}'s
	 * `get_userdata()` runs one uncached lookup per row. Scoped to the admin
	 * archived-list main query — the only place the archived-by cell renders —
	 * so no other request pays for a cache_users() call with no reader.
	 *
	 * @since 0.4.0
	 * @param array<int, \WP_Post> $posts The posts about to be rendered.
	 * @param \WP_Query            $query The query that produced them.
	 * @return array<int, \WP_Post>
	 */
	public function prime_archive_user_cache( array $posts, \WP_Query $query ): array {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return $posts;
		}

		if ( ! in_array( PostStatusValue::resolved_slug(), (array) $query->get( 'post_status' ), true ) ) {
			return $posts;
		}

		$user_ids = array();
		foreach ( $posts as $post ) {
			$archive_user = (int) get_post_meta( $post->ID, ArchiveMeta::META_ARCHIVE_USER, true );
			if ( $archive_user ) {
				$user_ids[] = $archive_user;
			}
		}

		if ( $user_ids ) {
			cache_users( array_unique( $user_ids ) );
		}

		return $posts;
	}

	// -----------------------------------------------------------------------
	// Cell rendering
	// -----------------------------------------------------------------------

	/**
	 * Render the cell content for each row — WP filter callback.
	 *
	 * @param string $column_name The current column key.
	 * @param int    $post_id     The current post ID.
	 */
	public function render_cell( string $column_name, int $post_id ): void {
		if ( self::COLUMN_KEY !== $column_name ) {
			return;
		}

		$meta = ArchiveMeta::for_post( $post_id );

		if ( null === $meta ) {
			// A multi-status view lists posts that are not archived.
			if ( PostStatusValue::resolved_slug() !== get_post_status( $post_id ) ) {
				return;
			}

			// Archived without metadata: on 0.3.x, or by a direct status write.
			$meta = new ArchiveMeta( '', 0, 0, 'closed', 'closed' );
		}

		echo $this->cell_html( $meta ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in cell_html().
	}

	/**
	 * Build the escaped cell HTML for an archived post's metadata.
	 *
	 * A post with no archive date shows a bare "Archived": it was archived
	 * before 0.4.0 or by a direct status write.
	 *
	 * @since 0.4.0
	 * @param ArchiveMeta $meta The archive metadata for the post.
	 * @return string Escaped HTML, ready to echo as-is.
	 */
	private function cell_html( ArchiveMeta $meta ): string {
		if ( ! $meta->archive_date ) {
			return '<span>' . esc_html( ArchiveLabel::value() ) . '</span>';
		}

		// Matches the format of core's Date column.
		$date_format = get_option( 'date_format' ) . ' \a\t ' . get_option( 'time_format' );
		$date_time   = wp_date( $date_format, $meta->archive_date );

		/* translators: %1$s: user display name */
		$template = __( 'Archived by %1$s', 'archived-post-status' );

		return sprintf(
			'<span>' . esc_html( $template ) . '</span>'
			. '<br><span class="aps-archive-datetime">'
			. '%2$s'
			. '</span>',
			esc_html( $this->archiver_name( $meta->archive_user ) ),
			esc_html( $date_time )
		);
	}

	/**
	 * Display name of the user who archived a post.
	 *
	 * @since 0.4.0
	 * @param int $archive_user User ID, or 0 when archived with no user context.
	 * @return string
	 */
	private function archiver_name( int $archive_user ): string {
		if ( ! $archive_user ) {
			/* translators: attribution shown when a post was archived with no user context (anonymous WP-CLI, cron). */
			return _x( 'system', 'archive agent', 'archived-post-status' );
		}

		$user = get_userdata( $archive_user );

		/* translators: attribution shown when the archiving user's account no longer exists. */
		return $user ? $user->display_name : __( 'Unknown', 'archived-post-status' );
	}
}
