<?php

namespace ArchivedPostStatus\Admin;

// Exit if accessed directly, prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) { die; } // phpcs:ignore

use ArchivedPostStatus\Archive\PostTypeCapabilityPrimitive;
use ArchivedPostStatus\Archive\ReadOnlyPolicy;
use ArchivedPostStatus\Contracts\HookableInterface;
use ArchivedPostStatus\Hooks\HookDescriptor;

/**
 * Controls access to the post editor for archived posts.
 *
 * `load-post.php` fires for EVERY wp-admin/post.php request, before post.php's
 * own `switch ( $action )` runs, so this handler sees trash, untrash, delete,
 * unarchive and everything else — not just the actions that render the editor.
 * For a read-only post the user can view, it handles three requests:
 *
 * 1. `action=edit&message=1`, core's post-save redirect — sent to the list
 *    table rather than back into the editor.
 * 2. `action=edit` without `message=1`, which core answers with the editor —
 *    stopped with wp_die().
 * 3. An empty action, which core redirects to the list table — also stopped
 *    with wp_die().
 *
 * A user who cannot view the post gets core's response for every request, the
 * same one core gives for a post they cannot edit, so the plugin's message
 * never reveals the post's status.
 * Every other action proceeds to core. That is safe on its own:
 * `deny_editing_archived()`'s map_meta_cap deny blocks a real save inside
 * core's `edit_post()`, and destructive actions gate on `delete_post`, which
 * this plugin never touches.
 *
 * @since 0.4.0
 */
final class PostEditorGuard implements HookableInterface {

	/**
	 * @return array<int, HookDescriptor>
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- HookDescriptor named constructors.
	 */
	public function hooks(): array {
		return array(
			HookDescriptor::action( 'load-post.php', array( $this, 'enforce_read_only' ) ),
			HookDescriptor::filter( 'map_meta_cap', array( $this, 'deny_editing_archived' ), 10, 4 ),
		);
	}

	/**
	 * Deny the edit_post meta cap for archived posts while read-only mode
	 * is active, so core drops its own edit affordances (row title link,
	 * Edit and Quick Edit actions, editor screens) server-side.
	 *
	 * Whenever a post type sets `map_meta_cap => false` (core's default for any
	 * capability_type other than post/page), core reassigns $cap to that type's
	 * own primitive — `edit_book`, not the literal `edit_post` — before firing
	 * this filter. Matching both is what keeps those types from staying
	 * editable via a direct edit URL.
	 *
	 * Archive, unarchive, and author view capabilities resolve through post
	 * type primitives rather than `edit_post`, so this deny cannot lock a post
	 * out of being unarchived or hide it from its own author.
	 *
	 * Core answers some other capabilities by asking `edit_post`, so the deny
	 * also reaches reading an archived post in the admin and moderating its
	 * comments. It is lifted there: read-only covers editing the post.
	 *
	 * @since 0.4.0
	 * @param array<int, string> $caps    Primitive capabilities required.
	 * @param string             $cap     The meta capability being mapped.
	 * @param int                $user_id The user ID being checked.
	 * @param array<int, mixed>  $args    Context arguments; for post capabilities
	 *                                    [0] is the post ID or object.
	 * @return array<int, string>
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- read-only policy and primitive lookups.
	 */
	public function deny_editing_archived( array $caps, string $cap, int $user_id, array $args ): array {
		// map_meta_cap runs on every current_user_can() call that carries an
		// argument, so bail on the mode before get_post() queries the database.
		// Matching $cap needs the post's type, so the post is resolved before it.
		if ( empty( $args[0] ) || ! ReadOnlyPolicy::enabled() ) {
			return $caps;
		}

		if ( in_array( $cap, array( 'edit_comment', 'read_post' ), true ) ) {
			return $this->lift_nested_deny( $caps, $cap, $user_id, $args[0] );
		}

		$post = $this->resolve_post( $args[0] );
		if ( ! $post || ! ReadOnlyPolicy::applies_to( $post ) ) {
			return $caps;
		}

		if ( 'edit_post' !== $cap && PostTypeCapabilityPrimitive::resolve( $post->post_type, 'edit_post' ) !== $cap ) {
			return $caps;
		}

		$caps[] = 'do_not_allow';

		return $caps;
	}

	/**
	 * Lift this guard's deny from a capability that core answers by asking
	 * `edit_post`: `edit_comment`, and `read_post` in some cases.
	 *
	 * @since 0.4.0
	 * @param array<int, string> $caps    Primitive capabilities required.
	 * @param string             $cap     Either `edit_comment` or `read_post`.
	 * @param int                $user_id The user ID being checked.
	 * @param mixed              $arg     First argument of the capability check.
	 * @return array<int, string>
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- read-only policy lookup.
	 */
	private function lift_nested_deny( array $caps, string $cap, int $user_id, $arg ): array {
		$post = 'edit_comment' === $cap
			? $this->resolve_post( get_comment( $arg )?->comment_post_ID )
			: $this->post_read_through_edit( $user_id, $arg );

		if ( ! $post || ! ReadOnlyPolicy::applies_to( $post ) ) {
			return $caps;
		}

		return $this->without_own_deny( $caps );
	}

	/**
	 * The post named by a `read_post` check that core answers by asking
	 * `edit_post`, or null when it answers another way.
	 *
	 * Core asks `edit_post` when the post's status is neither public nor
	 * private and the user is not its author.
	 *
	 * @since 0.4.0
	 * @param int   $user_id The user ID being checked.
	 * @param mixed $arg     First argument of the capability check.
	 * @return \WP_Post|null
	 */
	private function post_read_through_edit( int $user_id, $arg ): ?\WP_Post {
		$post   = $this->resolve_post( $arg );
		$status = $post ? get_post_status_object( $post->post_status ) : null;

		if ( ! $status || $status->public || $status->private || (int) $post->post_author === $user_id ) {
			return null;
		}

		return $post;
	}

	/**
	 * Remove one `do_not_allow`, the one this guard appended. Any other, from
	 * core or another plugin, stays.
	 *
	 * @since 0.4.0
	 * @param array<int, string> $caps Primitive capabilities required.
	 * @return array<int, string>
	 */
	private function without_own_deny( array $caps ): array {
		$own_deny = array_search( 'do_not_allow', $caps, true );
		if ( false !== $own_deny ) {
			unset( $caps[ $own_deny ] );
		}

		return array_values( $caps );
	}

	/**
	 * The post a capability check names, or null when its argument is not a
	 * post ID or object.
	 *
	 * Some capabilities carry another kind of object: core passes a
	 * `WP_Block_Editor_Context` with `edit_block_binding`.
	 *
	 * @since 0.4.0
	 * @param mixed $arg First argument of the capability check.
	 * @return \WP_Post|null
	 */
	private function resolve_post( $arg ): ?\WP_Post {
		if ( $arg instanceof \WP_Post ) {
			return $arg;
		}

		return is_numeric( $arg ) ? get_post( (int) $arg ) : null;
	}

	/**
	 * The message shown when a direct edit attempt on an archived post is blocked.
	 *
	 * @since 0.4.0
	 * @return string
	 */
	public static function read_only_message(): string {
		/* translators: wp_die() message shown when a direct edit attempt on an archived post is blocked. */
		return __( "You can't edit this item because it has been Archived. Please change the post status and try again.", 'archived-post-status' );
	}

	/**
	 * Redirect or block access when an archived post is opened in the editor.
	 *
	 * @since 0.4.0
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- read-only policy lookup.
	 */
	public function enforce_read_only(): void {
		$post = $this->post_in_request();
		if ( ! $post || ! ReadOnlyPolicy::applies_to( $post ) ) {
			return;
		}

		// A user who cannot view the post gets core's response unchanged; the
		// plugin's message would disclose its status.
		if ( ! aps_current_user_can_view( $post->ID ) ) {
			return;
		}

		$action = $this->request_action();

		// Core's post-save redirect.
		if ( 'edit' === $action && 1 === $this->request_message() ) {
			$this->redirect_to_list( $post );
		}

		if ( ! $this->renders_editor( $action ) ) {
			return;
		}

		wp_die(
			esc_html( self::read_only_message() ),
			esc_html__( 'WordPress &rsaquo; Error', 'archived-post-status' )
		);
	}

	/**
	 * The post this request targets, or null when there is no post id or no
	 * such post.
	 *
	 * @since 0.4.0
	 * @return \WP_Post|null
	 */
	private function post_in_request(): ?\WP_Post {
		$post_id = absint( $_GET['post'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $post_id ) {
			return null;
		}

		return get_post( $post_id ) ?: null;
	}

	/**
	 * The sanitized `action` query arg, or an empty string.
	 *
	 * @since 0.4.0
	 * @return string
	 */
	private function request_action(): string {
		if ( ! isset( $_GET['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '';
		}

		return sanitize_text_field( wp_unslash( $_GET['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * The `message` query arg core appends after a save, or 0.
	 *
	 * @since 0.4.0
	 * @return int
	 */
	private function request_message(): int {
		return absint( $_GET['message'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Whether the guard stops an action as an editor request.
	 *
	 * `action=edit` renders the editor; the empty action is stopped alongside
	 * it. Every other post.php action — trash, untrash, delete, unarchive —
	 * passes through to core.
	 *
	 * @since 0.4.0
	 * @param string $action The request's action.
	 * @return bool
	 */
	private function renders_editor( string $action ): bool {
		return '' === $action || 'edit' === $action;
	}

	/**
	 * Redirect to the post list table after saving an archived post.
	 *
	 * @since 0.4.0
	 * @param \WP_Post $post The archived post.
	 * @return never
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess") -- pure-functional URL builder.
	 */
	private function redirect_to_list( \WP_Post $post ): never {
		$url = PostListUrlBuilder::for_post_type( $post->post_type, true );

		wp_safe_redirect( $url );
		exit;
	}
}
