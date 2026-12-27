<?php

namespace ArchivedPostStatus\Admin;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

use ArchivedPostStatus\Archive\ArchivableStatuses;
use ArchivedPostStatus\Archive\ArchiveAction;
use ArchivedPostStatus\Archive\ReadOnlyPolicy;
use ArchivedPostStatus\Archive\ViewCapability;
use ArchivedPostStatus\Contracts\HookableInterface;
use ArchivedPostStatus\Hooks\HookDescriptor;
use ArchivedPostStatus\Hooks\HookLoader;
use ArchivedPostStatus\Status\PostStatusValue;
use ArchivedPostStatus\Status\SupportedPostTypes;

/**
 * All behavior related to the WordPress post list table screen (edit.php).
 *
 * PostList owns the WordPress integration — which screen-specific hook names to
 * register — while the injected `BulkActionHandler` owns the per-post
 * capability gates, persist calls, and redirect URL composition.
 *
 * @since 0.4.0
 */
final class PostList implements HookableInterface {

	/**
	 * @since 0.4.0
	 */
	public function __construct(
		private readonly BulkActionHandler $bulk_handler,
	) {}

	/**
	 * Return an array of HookDescriptor objects.
	 *
	 * `post_row_actions` and `page_row_actions` are the only two row-actions
	 * hooks core fires, and it fires them for every post type. A per-type
	 * `"{$post_type}_row_actions"` registration would only ever match the
	 * literal slugs `post`/`page`. Since neither depends on the
	 * supported-post-types list, they need no deferral — the bulk-action hooks
	 * below do.
	 *
	 * @since 0.4.0
	 * @return HookDescriptor[]
	 */
	public function hooks(): array {
		return array(
			HookDescriptor::filter( 'query_vars', array( $this, 'query_vars' ) ),
			HookDescriptor::filter( 'wp_list_table_show_post_checkbox', array( $this, 'show_archived_row_checkbox' ), 10, 2 ),
			HookDescriptor::filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 ),
			HookDescriptor::filter( 'page_row_actions', array( $this, 'row_actions' ), 10, 2 ),
			HookDescriptor::action( 'wp_loaded', array( $this, 'register_post_type_hooks' ) ),
			HookDescriptor::filter( 'removable_query_args', array( $this, 'query_vars' ) ),
		);
	}

	/**
	 * Register the per-post-type bulk-action hooks once custom post types exist.
	 *
	 * `hooks()` runs on `plugins_loaded`. Core's `post`/`page` exist by then but
	 * plugin- and theme-registered types do not, so enumerating supported post
	 * types there would permanently miss them.
	 *
	 * `wp_loaded` rather than a late `init` priority: `init` fires at every
	 * registered priority before `wp_loaded` fires at all, so it is the first
	 * point guaranteed to follow every `init` callback rather than only those
	 * below a priority number we'd have to guess. The hooks built here don't
	 * fire until the list screen renders, so nothing is lost by waiting.
	 *
	 * @since 0.4.0
	 * @return void
	 */
	public function register_post_type_hooks(): void {
		( new HookLoader() )->register( $this->post_type_hooks() );
	}

	/**
	 * Build the bulk-action hook descriptors for each supported post type.
	 *
	 * @since 0.4.0
	 * @return HookDescriptor[]
	 */
	private function post_type_hooks(): array {
		$hooks = array();

		foreach ( SupportedPostTypes::all() as $post_type ) {
			$screen  = 'edit-' . $post_type;
			$hooks[] = HookDescriptor::filter( "bulk_actions-{$screen}", array( $this, 'bulk_actions' ) );
			$hooks[] = HookDescriptor::filter( "handle_bulk_actions-{$screen}", array( $this->bulk_handler, 'handle' ), 10, 3 );
		}

		return $hooks;
	}

	/**
	 * Add custom query vars for archive feedback.
	 *
	 * Also serves as the `removable_query_args` callback (see hooks()):
	 * `query_vars` registers the names so WordPress recognises them;
	 * `removable_query_args` lists the names to strip from the URL once the
	 * notice has rendered. The same eight names satisfy both, which is why
	 * one method covers it.
	 *
	 * @since 0.4.0
	 * @param array<int, string> $vars Current query var names.
	 * @return array<int, string>
	 */
	public function query_vars( array $vars ): array {
		return array_merge( $vars, NoticeQueryArg::values() );
	}

	/**
	 * Keep archived rows selectable for the plugin's own bulk actions.
	 *
	 * Core only renders the bulk checkbox when the user can edit_post,
	 * which PostEditorGuard denies for archived posts in read-only mode.
	 * Users who can unarchive a row still need to select it for bulk
	 * Unarchive, so the checkbox is restored on that capability instead.
	 *
	 * @since 0.4.0
	 * @param bool     $show Whether core would show the checkbox.
	 * @param \WP_Post $post The row's post.
	 * @return bool
	 */
	public function show_archived_row_checkbox( bool $show, \WP_Post $post ): bool {
		if ( $show || PostStatusValue::resolved_slug() !== $post->post_status ) {
			return $show;
		}

		return current_user_can( ArchiveAction::Unarchive->capability(), $post->ID );
	}

	/**
	 * Add the custom bulk actions.
	 *
	 * @since 0.4.0
	 * @param array<string, string> $actions Bulk action map (action key => label).
	 * @return array<string, string>
	 */
	public function bulk_actions( array $actions ): array {
		// Multi-status filters (?post_status[]=publish&post_status[]=archive)
		// arrive as an array; normalize so one check covers both shapes.
		$post_status  = get_query_var( 'post_status', false );
		$statuses     = $post_status ? (array) $post_status : array();
		$archivable   = ArchivableStatuses::all();

		// The "All" view, or any archivable status selected.
		if ( empty( $statuses ) || array_intersect( $statuses, $archivable ) ) {
			$actions[ ArchiveAction::Archive->value ] = __( 'Archive', 'archived-post-status' );
		}

		if ( in_array( PostStatusValue::resolved_slug(), $statuses, true ) ) {
			$actions[ ArchiveAction::Unarchive->value ] = __( 'Unarchive', 'archived-post-status' );
		}

		return $actions;
	}

	/**
	 * Add the Archive or Unarchive row action.
	 *
	 * An archived row offers Unarchive whatever its post type. It loses Edit
	 * and Quick Edit while the post is read-only, and View if the user can't
	 * view it.
	 *
	 * @since 0.4.0
	 * @param array<string, string> $actions Current post row actions (action key => HTML link).
	 * @param \WP_Post              $post    Post object.
	 * @return array<string, string>
	 */
	public function row_actions( array $actions, \WP_Post $post ): array {
		if ( SupportedPostTypes::includes( $post->post_type )
			&& ArchivableStatuses::includes( (string) $post->post_status )
			&& current_user_can( ArchiveAction::Archive->capability(), $post->ID ) ) {

			$actions[ ArchiveAction::Archive->value ] = sprintf(
				'<a href="%s" title="%s">%s</a>',
				ArchivePostLink::build( $post, ArchiveAction::Archive ),
				esc_attr( __( 'Archive this post', 'archived-post-status' ) ),
				__( 'Archive', 'archived-post-status' )
			);

			return $actions;
		}

		if ( PostStatusValue::resolved_slug() === $post->post_status
			&& current_user_can( ArchiveAction::Unarchive->capability(), $post->ID ) ) {

			$removed_actions = ReadOnlyPolicy::applies_to( $post )
				? array( 'inline hide-if-no-js', 'edit' )
				: array();

			if ( ! ViewCapability::granted( $post->ID ) ) {
				$removed_actions[] = 'view';
			}

			foreach ( $removed_actions as $action ) {
				unset( $actions[ $action ] );
			}

			$actions[ ArchiveAction::Unarchive->value ] = sprintf(
				'<a href="%s" title="%s">%s</a>',
				ArchivePostLink::build( $post, ArchiveAction::Unarchive ),
				esc_attr( __( 'Unarchive this post', 'archived-post-status' ) ),
				__( 'Unarchive', 'archived-post-status' )
			);
		}

		return $actions;
	}
}
