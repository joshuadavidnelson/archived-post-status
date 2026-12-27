<?php

namespace ArchivedPostStatus\Admin;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

use ArchivedPostStatus\Archive\ArchivableStatuses;
use ArchivedPostStatus\Archive\ArchiveAction;
use ArchivedPostStatus\Contracts\HookableInterface;
use ArchivedPostStatus\Hooks\HookDescriptor;
use ArchivedPostStatus\Status\SupportedPostTypes;

/**
 * Enqueues post editor assets and renders the classic editor archive button.
 *
 * Owns only asset loading and the submit-box button — nothing else. Access
 * enforcement for archived posts (redirect after save, block edit access) is
 * handled entirely by PostEditorGuard, which owns load-post.php.
 *
 * @since 0.4.0
 */
final class PostEditor implements HookableInterface {

	/**
	 * @return array<int, HookDescriptor>
	 */
	public function hooks(): array {
		return array(
			HookDescriptor::action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) ),
			HookDescriptor::action( 'post_submitbox_start', array( $this, 'post_submitbox_archive_button' ) ),
		);
	}

	/**
	 * Add the archive button to the classic editor submit box.
	 *
	 * Gates on post type before capability, so the button never renders for an
	 * unsupported post type regardless of the capability result.
	 *
	 * @since 0.4.0
	 */
	public function post_submitbox_archive_button(): void {
		$post_id = get_the_ID();
		if ( ! SupportedPostTypes::includes( (string) get_post_type( $post_id ) )
			|| ! ArchivableStatuses::includes( (string) get_post_status( $post_id ) ) ) {
			return;
		}

		if ( ! current_user_can( ArchiveAction::Archive->capability(), $post_id ) ) {
			return;
		}

		printf(
			'<div id="archive-action" style="margin-right: 10px; float: left; line-height: calc(30/13);"><a class="submitdelete deletion" href="%s">%s</a></div>',
			esc_url( ArchivePostLink::build( $post_id, ArchiveAction::Archive ) ),
			esc_html__( 'Archive', 'archived-post-status' )
		);
	}

	/**
	 * Enqueue block editor script on post editor screens.
	 *
	 * Skipped on the classic editor, where post_submitbox_start renders the
	 * button instead, and on unsupported post types.
	 *
	 * @since 0.4.0
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_scripts( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		if ( $this->is_classic_editor() ) {
			return;
		}

		$post_id = get_the_ID();
		if ( ! SupportedPostTypes::includes( (string) get_post_type( $post_id ) ) ) {
			return;
		}

		// Dependencies match what assets/js/block-editor.js actually calls.
		wp_enqueue_script(
			'aps-block-editor',
			ARCHIVED_POST_STATUS_URL . 'assets/js/block-editor.js',
			array( 'wp-data', 'wp-editor', 'wp-element', 'wp-plugins', 'wp-edit-post', 'wp-i18n' ),
			ARCHIVED_POST_STATUS_VERSION,
			true
		);

		wp_set_script_translations(
			'aps-block-editor',
			'archived-post-status',
			plugin_dir_path( dirname( __DIR__ ) ) . '/languages/'
		);

		$can_archive = current_user_can( ArchiveAction::Archive->capability(), $post_id );

		// ArchivePostLink::build() does not check capability, so gate here: a
		// user who cannot archive must not receive a working, nonce-signed
		// archiveUrl, even though the JS also checks canArchive before rendering.
		wp_localize_script(
			'aps-block-editor',
			'archivedPostStatus',
			array(
				'archivableStatuses' => array_values( ArchivableStatuses::all() ),
				'archiveUrl'         => $can_archive ? ArchivePostLink::build( $post_id, ArchiveAction::Archive ) : false,
				'canArchive'         => $can_archive,
			)
		);
	}

	/**
	 * Whether the current admin context is the classic editor.
	 *
	 * Detection asks core rather than sniffing for the Classic Editor plugin
	 * by name. Naming that plugin missed every other way the block editor gets
	 * turned off — a post type without `editor` support, a
	 * `use_block_editor_for_post_type` filter, a `replace_editor` handler —
	 * and loaded the block-editor bundle onto pages with no block editor.
	 *
	 * `WP_Screen::is_block_editor()` is authoritative when a screen exists:
	 * core sets it in `edit-form-blocks.php`, before `admin-header.php` fires
	 * `admin_enqueue_scripts`. Without a screen, `use_block_editor_for_post()`
	 * answers the same question directly.
	 *
	 * @since 0.4.0
	 *
	 * @return bool True when the current admin context is the classic editor.
	 */
	private function is_classic_editor(): bool {
		/**
		 * Filters whether the current admin context is the classic editor.
		 *
		 * Lets a site force the answer without intercepting
		 * `WP_Screen::is_block_editor()`.
		 *
		 * @since 0.4.0
		 *
		 * @param bool $is_classic Whether the current request is in the classic editor.
		 */
		return (bool) apply_filters( 'aps_is_classic_editor', $this->detect_classic_editor() );
	}

	/**
	 * The unfiltered detection.
	 *
	 * @since 0.4.0
	 * @return bool
	 */
	private function detect_classic_editor(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen instanceof \WP_Screen ) {
			return ! $screen->is_block_editor();
		}

		$post = get_post();

		return $post instanceof \WP_Post && ! use_block_editor_for_post( $post );
	}
}
