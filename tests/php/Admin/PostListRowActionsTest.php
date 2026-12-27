<?php
/**
 * PostList::row_actions() tests.
 *
 * Read-only mode is on, the filter's default, unless a test turns it off.
 *
 * @since 0.4.0
 * @package ArchivedPostStatus
 * @covers ArchivedPostStatus\Admin\PostList::row_actions
 */

use ArchivedPostStatus\Admin\BulkActionHandler;
use ArchivedPostStatus\Admin\PostList;

/**
 * @since 0.4.0
 * @covers ArchivedPostStatus\Admin\PostList::row_actions
 */
class PostListRowActionsTest extends TestCase {

	private PostList $post_list;

	public function set_up() {
		parent::set_up();
		$this->post_list = new PostList( new BulkActionHandler() );
	}

	/**
	 * Which actions each status offers for each set of capabilities.
	 *
	 * @dataProvider provide_status_and_capabilities
	 */
	public function test_row_actions_for_each_status_and_capability( string $status, bool $can_archive, bool $can_view, array $expected ) {
		$this->configure_boundary( 7, $can_archive, $can_view );

		$post = $this->createMockPost(
			array(
				'ID'          => 7,
				'post_type'   => 'post',
				'post_status' => $status,
			)
		);

		$result = $this->post_list->row_actions(
			array(
				'edit'                 => '<a>Edit</a>',
				'inline hide-if-no-js' => '<a>Quick Edit</a>',
				'view'                 => '<a>View</a>',
			),
			$post
		);

		$this->assertSame( $expected, array_keys( $result ) );
	}

	public static function provide_status_and_capabilities(): iterable {
		$unchanged = array( 'edit', 'inline hide-if-no-js', 'view' );

		foreach ( array( 'publish', 'draft', 'pending', 'archive' ) as $status ) {
			$allowed = 'archive' === $status ? array( 'view', 'unarchive' ) : array( ...$unchanged, 'archive' );

			yield "{$status}, all capabilities" => array( $status, true, true, $allowed );
			yield "{$status}, view only"        => array( $status, false, true, $unchanged );
			yield "{$status}, no capabilities"  => array( $status, false, false, $unchanged );
		}
	}

	/**
	 * Stub the boundary `row_actions()` traverses via the static
	 * helpers (SupportedPostTypes, ArchivableStatuses, capability functions,
	 * link builders).
	 *
	 * @param bool $can_archive   Whether the user can archive and unarchive the post.
	 * @param bool $can_view      Result of current_user_can('read_private_posts', $id).
	 */
	private function configure_boundary( int $post_id, bool $can_archive, bool $can_view ): void {
		\WP_Mock::userFunction( 'get_post_types' )
			->andReturn( array( 'post' => 'post' ) );
		\WP_Mock::userFunction( 'esc_attr' )
			->andReturnUsing( static fn( $v ) => $v );
		\WP_Mock::onFilter( 'aps_excluded_post_types' )
			->with( array( 'attachment' ) )
			->reply( array( 'attachment' ) );
		\WP_Mock::onFilter( 'aps_supported_post_types' )
			->with( array( 'post' => 'post' ) )
			->reply( array( 'post' ) );

		\WP_Mock::onFilter( 'aps_archivable_statuses' )
			->with( array( 'publish', 'future', 'draft', 'pending', 'private' ) )
			->reply( array( 'publish', 'future', 'draft', 'pending', 'private' ) );

		// Anonymous, so ViewCapability's author fallback never engages.
		\WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 0 );

		foreach ( array( 'aps_archive_post', 'aps_unarchive_post' ) as $capability ) {
			\WP_Mock::userFunction( 'current_user_can' )
				->with( $capability, $post_id )
				->andReturn( $can_archive );
		}
		\WP_Mock::userFunction( 'current_user_can' )
			->with( 'read_private_posts', $post_id )
			->andReturn( $can_view );

		\WP_Mock::userFunction( 'get_post' )
			->andReturnUsing( static function ( $arg ) {
				if ( is_object( $arg ) ) {
					return $arg;
				}
				$post              = new \WP_Post();
				$post->ID          = (int) $arg;
				$post->post_type   = 'post';
				$post->post_status = 'publish';
				return $post;
			} );
		\WP_Mock::userFunction( 'get_post_type_object' )
			->andReturn( (object) array( '_edit_link' => 'post.php?post=%d&action=edit' ) );
		\WP_Mock::userFunction( 'admin_url' )
			->andReturnUsing( static fn( $path ) => 'http://example.com/wp-admin/' . $path );
		\WP_Mock::userFunction( 'add_query_arg' )
			->andReturnUsing( static fn( $arg, $value, $url ) => $url . '&' . $arg . '=' . $value );
		\WP_Mock::userFunction( 'wp_nonce_url' )
			->andReturnUsing( static fn( $url ) => $url . '&_wpnonce=abc' );
		\WP_Mock::userFunction( 'esc_url' )
			->andReturnUsing( static fn( $url ) => $url );
	}

	/**
	 * Publish status + cannot archive.
	 * The archive branch is gated on capability, so the actions array comes
	 * back unchanged — no `archive` entry, no `unarchive` entry, original
	 * `edit`/`view`/`inline` keys all preserved.
	 */
	public function test_row_actions_omits_archive_entry_when_user_lacks_archive_cap_on_publish_post() {
		$post_id = 11;
		$this->configure_boundary( $post_id, false, false );

		$post = $this->createMockPost(
			array(
				'ID'          => $post_id,
				'post_type'   => 'post',
				'post_status' => 'publish',
			)
		);

		$incoming = array(
			'edit'                 => '<a>Edit</a>',
			'inline hide-if-no-js' => '<a>Quick Edit</a>',
			'view'                 => '<a>View</a>',
		);

		$result = $this->post_list->row_actions( $incoming, $post );

		$this->assertArrayNotHasKey( 'archive', $result );
		$this->assertArrayNotHasKey( 'unarchive', $result );
		// Original keys must survive verbatim.
		$this->assertSame( $incoming, $result );
	}

	/**
	 * Archive status + cannot unarchive. The unarchive
	 * branch is gated on capability, so the actions array comes back
	 * unchanged — no `unarchive` entry, edit and view both preserved
	 * (the strip-edit behavior is also gated on can-unarchive).
	 */
	public function test_row_actions_omits_unarchive_entry_when_user_lacks_unarchive_cap_on_archived_post() {
		$post_id = 12;
		$this->configure_boundary( $post_id, false, false );

		$post = $this->createMockPost(
			array(
				'ID'          => $post_id,
				'post_type'   => 'post',
				'post_status' => 'archive',
			)
		);

		$incoming = array(
			'edit'                 => '<a>Edit</a>',
			'inline hide-if-no-js' => '<a>Quick Edit</a>',
			'view'                 => '<a>View</a>',
		);

		$result = $this->post_list->row_actions( $incoming, $post );

		$this->assertArrayNotHasKey( 'unarchive', $result );
		$this->assertArrayNotHasKey( 'archive', $result );
		// edit / view / inline are NOT stripped when the unarchive branch
		// short-circuits — the strip is part of the unarchive-branch logic.
		$this->assertSame( $incoming, $result );
	}

	/**
	 * Archive status + can unarchive + cannot view.
	 * The unarchive branch runs and strips `edit` + `inline`. The extra
	 * branch under test: when the user CANNOT view archived content,
	 * `view` is also stripped from the row.
	 */
	public function test_row_actions_strips_view_entry_when_user_can_unarchive_but_cannot_view() {
		$post_id = 13;
		$this->configure_boundary( $post_id, true, false );

		$post = $this->createMockPost(
			array(
				'ID'          => $post_id,
				'post_type'   => 'post',
				'post_status' => 'archive',
			)
		);

		$incoming = array(
			'edit'                 => '<a>Edit</a>',
			'inline hide-if-no-js' => '<a>Quick Edit</a>',
			'view'                 => '<a>View</a>',
			'trash'                => '<a>Trash</a>',
		);

		$result = $this->post_list->row_actions( $incoming, $post );

		$this->assertArrayHasKey( 'unarchive', $result );
		$this->assertArrayNotHasKey( 'view', $result );
		$this->assertArrayNotHasKey( 'edit', $result );
		$this->assertArrayNotHasKey( 'inline hide-if-no-js', $result );
		// Non-archive-related entries (trash) are untouched.
		$this->assertArrayHasKey( 'trash', $result );
	}

	public function test_row_actions_keeps_edit_and_quick_edit_on_archived_row_when_read_only_off() {
		$post_id = 17;
		$this->configure_boundary( $post_id, true, true );
		\WP_Mock::onFilter( 'aps_is_read_only' )
			->with( true )
			->reply( false );

		$post = $this->createMockPost(
			array(
				'ID'          => $post_id,
				'post_type'   => 'post',
				'post_status' => 'archive',
			)
		);

		$incoming = array(
			'edit'                 => '<a>Edit</a>',
			'inline hide-if-no-js' => '<a>Quick Edit</a>',
			'view'                 => '<a>View</a>',
			'trash'                => '<a>Trash</a>',
		);

		$result = $this->post_list->row_actions( $incoming, $post );

		$this->assertSame(
			array( 'edit', 'inline hide-if-no-js', 'view', 'trash', 'unarchive' ),
			array_keys( $result )
		);
	}

	public function test_row_actions_still_strips_view_when_read_only_off_and_user_cannot_view() {
		$post_id = 18;
		$this->configure_boundary( $post_id, true, false );
		\WP_Mock::onFilter( 'aps_is_read_only' )
			->with( true )
			->reply( false );

		$post = $this->createMockPost(
			array(
				'ID'          => $post_id,
				'post_type'   => 'post',
				'post_status' => 'archive',
			)
		);

		$incoming = array(
			'edit'                 => '<a>Edit</a>',
			'inline hide-if-no-js' => '<a>Quick Edit</a>',
			'view'                 => '<a>View</a>',
		);

		$result = $this->post_list->row_actions( $incoming, $post );

		$this->assertSame(
			array( 'edit', 'inline hide-if-no-js', 'unarchive' ),
			array_keys( $result )
		);
	}

	/**
	 * An unsupported post type returns the actions unchanged, whatever the
	 * status or capabilities.
	 */
	public function test_row_actions_returns_actions_unchanged_for_unsupported_post_type() {
		\WP_Mock::userFunction( 'get_post_types' )
			->andReturn( array( 'post' => 'post', 'attachment' => 'attachment' ) );
		\WP_Mock::userFunction( 'esc_attr' )
			->andReturnUsing( static fn( $v ) => $v );
		// The default-exclusions list is only kept if the excluded slug
		// actually exists — see SupportedPostTypes::all().
		\WP_Mock::userFunction( 'post_type_exists' )
			->andReturn( true );
		\WP_Mock::onFilter( 'aps_excluded_post_types' )
			->with( array( 'attachment' ) )
			->reply( array( 'attachment' ) );
		\WP_Mock::onFilter( 'aps_supported_post_types' )
			->with( array( 'post' => 'post' ) )
			->reply( array( 'post' ) );

		// Cap functions must never even be consulted — the post-type gate
		// is the early return.
		\WP_Mock::userFunction( 'current_user_can' )->never();

		$post = $this->createMockPost(
			array(
				'ID'          => 15,
				'post_type'   => 'attachment',
				'post_status' => 'publish',
			)
		);

		$incoming = array( 'edit' => '<a>Edit</a>' );

		$result = $this->post_list->row_actions( $incoming, $post );

		$this->assertSame( $incoming, $result );
	}

	public function test_row_actions_offers_unarchive_on_archived_post_of_unsupported_type() {
		$this->supportPostTypes();
		\WP_Mock::userFunction( 'current_user_can' )->with( 'aps_unarchive_post', 15 )->andReturn( true );
		\WP_Mock::userFunction( 'current_user_can' )->with( 'read_private_posts', 15 )->andReturn( true );

		$post = $this->createMockPost( array( 'ID' => 15, 'post_type' => 'internal_doc', 'post_status' => 'archive' ) );
		\WP_Mock::userFunction( 'get_post' )->andReturn( $post );
		\WP_Mock::userFunction( 'get_post_type_object' )->andReturn( (object) array( '_edit_link' => 'post.php?post=%d' ) );

		$result = $this->post_list->row_actions(
			array(
				'edit'                 => 'Edit',
				'inline hide-if-no-js' => 'Quick Edit',
			),
			$post
		);

		$this->assertSame( array( 'edit', 'inline hide-if-no-js', 'unarchive' ), array_keys( $result ) );
	}
}
