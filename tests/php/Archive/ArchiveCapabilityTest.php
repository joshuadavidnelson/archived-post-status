<?php
/**
 * Archive\ArchiveCapability Tests
 *
 * @since 0.4.0
 * @package ArchivedPostStatus
 * @covers ArchivedPostStatus\Archive\ArchiveCapability
 */

use ArchivedPostStatus\Archive\ArchiveCapability;
use ArchivedPostStatus\Archive\ArchiveMeta;

/**
 * User 7 is checked against post 5, a `book`, whose primitives differ from the
 * generic ones to show that the post type's own are used.
 *
 * @since 0.4.0
 * @covers ArchivedPostStatus\Archive\ArchiveCapability
 */
class ArchiveCapabilityTest extends TestCase {

	public function set_up() {
		parent::set_up();

		// Core returns a primitive as is.
		\WP_Mock::userFunction( 'map_meta_cap' )->andReturnUsing(
			static fn( $capability ) => 'edit_post' === $capability ? array( 'edit_books', 'edit_private_books' ) : array( $capability )
		);
	}

	private function map( string $capability, int $user_id = 7, ...$args ): array {
		return ( new ArchiveCapability() )->map( array( $capability ), $capability, $user_id, $args );
	}

	private function stub_book( int $author_id, string $status, string $previous_status = '' ): \WP_Post {
		$post = $this->createMockPost(
			array(
				'ID'          => 5,
				'post_type'   => 'book',
				'post_status' => $status,
				'post_author' => $author_id,
			)
		);
		\WP_Mock::userFunction( 'get_post' )->with( 5 )->andReturn( $post );
		\WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static fn( $post_id, $key ) => ArchiveMeta::META_PREVIOUS_STATUS === $key ? $previous_status : ''
		);
		\WP_Mock::userFunction( 'get_post_type_object' )->with( 'book' )->andReturn(
			(object) array(
				'cap' => (object) array(
					'edit_posts'           => 'edit_books',
					'edit_others_posts'    => 'edit_others_books',
					'edit_published_posts' => 'edit_published_books',
					'publish_posts'        => 'publish_books',
				),
			)
		);

		return $post;
	}

	public function test_hooks_map_meta_cap() {
		$hooks = ( new ArchiveCapability() )->hooks();

		$this->assertCount( 1, $hooks );
		$this->assertSame( 'filter', $hooks[0]->type );
		$this->assertSame( 'map_meta_cap', $hooks[0]->hook );
		$this->assertSame( 4, $hooks[0]->accepted_args );
	}

	public function test_other_capabilities_are_left_alone() {
		\WP_Mock::userFunction( 'get_post' )->never();

		$this->assertSame(
			array( 'edit_others_books', 'edit_published_books' ),
			( new ArchiveCapability() )->map( array( 'edit_others_books', 'edit_published_books' ), 'edit_post', 7, array( 5 ) )
		);
	}

	/**
	 * @dataProvider provide_required_primitives
	 *
	 * @param string   $capability      The meta capability.
	 * @param int      $author_id       The post's author.
	 * @param string   $status          The post's status.
	 * @param string   $previous_status The status before archiving, if recorded.
	 * @param string[] $expected        The primitives needed.
	 */
	public function test_maps_to_the_post_types_own_primitives( string $capability, int $author_id, string $status, string $previous_status, array $expected ) {
		$this->stub_book( $author_id, $status, $previous_status );

		$this->assertSame( $expected, $this->map( $capability, 7, 5 ) );
	}

	public static function provide_required_primitives(): iterable {
		$archive   = 'aps_archive_post';
		$unarchive = 'aps_unarchive_post';

		yield 'archive own draft'       => array( $archive, 7, 'draft', '', array( 'edit_books' ) );
		yield 'archive own pending'     => array( $archive, 7, 'pending', '', array( 'edit_books' ) );
		yield 'archive own private'     => array( $archive, 7, 'private', '', array( 'edit_books' ) );
		yield 'archive own published'   => array( $archive, 7, 'publish', '', array( 'edit_published_books' ) );
		yield 'archive own scheduled'   => array( $archive, 7, 'future', '', array( 'edit_published_books' ) );
		yield 'archive other draft'     => array( $archive, 9, 'draft', '', array( 'edit_others_books' ) );
		yield 'archive other published' => array( $archive, 9, 'publish', '', array( 'edit_others_books', 'edit_published_books' ) );

		yield 'unarchive own to draft'       => array( $unarchive, 7, 'archive', 'draft', array( 'edit_books' ) );
		yield 'unarchive own, no meta'       => array( $unarchive, 7, 'archive', '', array( 'edit_books' ) );
		yield 'unarchive own to published'   => array( $unarchive, 7, 'archive', 'publish', array( 'publish_books' ) );
		yield 'unarchive own to scheduled'   => array( $unarchive, 7, 'archive', 'future', array( 'publish_books' ) );
		yield 'unarchive own to private'     => array( $unarchive, 7, 'archive', 'private', array( 'publish_books' ) );
		yield 'unarchive other to draft'     => array( $unarchive, 9, 'archive', 'draft', array( 'edit_others_books' ) );
		yield 'unarchive other to published' => array( $unarchive, 9, 'archive', 'publish', array( 'edit_others_books', 'publish_books' ) );
	}

	public function test_unarchive_follows_the_filtered_restore_status() {
		$this->stub_book( 7, 'archive', 'draft' );
		\WP_Mock::onFilter( 'aps_unarchive_post_status' )->with( 'draft', 5, 'draft' )->reply( 'publish' );

		$this->assertSame( array( 'publish_books' ), $this->map( 'aps_unarchive_post', 7, 5 ) );
	}

	public function test_accepts_a_post_object() {
		$post = $this->stub_book( 7, 'draft' );

		$this->assertSame( array( 'edit_books' ), $this->map( 'aps_archive_post', 7, $post ) );
	}

	/**
	 * An anonymous visitor doesn't own a post that has no author.
	 */
	public function test_an_anonymous_visitor_never_owns_a_post() {
		$this->stub_book( 0, 'draft' );

		$this->assertSame( array( 'edit_others_books' ), $this->map( 'aps_archive_post', 0, 5 ) );
	}

	/**
	 * @dataProvider provide_checks_without_a_post
	 */
	public function test_needs_edit_others_posts_without_a_post( string $capability, array $args ) {
		\WP_Mock::userFunction( 'get_post' )->with( 99 )->andReturn( null );

		$this->assertSame( array( 'edit_others_posts' ), $this->map( $capability, 7, ...$args ) );
	}

	public static function provide_checks_without_a_post(): array {
		return array(
			'archive, no argument'   => array( 'aps_archive_post', array() ),
			'unarchive, no argument' => array( 'aps_unarchive_post', array() ),
			'archive, zero'          => array( 'aps_archive_post', array( 0 ) ),
			'archive, missing post'  => array( 'aps_archive_post', array( 99 ) ),
		);
	}

	/**
	 * Each filter replaces every default check, for its own action only.
	 */
	public function test_a_filtered_capability_replaces_the_default_checks() {
		$this->stub_book( 9, 'publish', 'publish' );
		\WP_Mock::onFilter( 'aps_default_archive_capability' )->with( 'edit_others_books', 5 )->reply( 'manage_archives' );

		$this->assertSame( array( 'manage_archives' ), $this->map( 'aps_archive_post', 7, 5 ) );
		$this->assertSame( array( 'edit_others_books', 'publish_books' ), $this->map( 'aps_unarchive_post', 7, 5 ) );
	}

	public function test_a_filter_can_return_a_meta_capability() {
		$this->stub_book( 7, 'archive', 'publish' );
		\WP_Mock::onFilter( 'aps_default_unarchive_capability' )->with( 'publish_books', 5 )->reply( 'edit_post' );

		$this->assertSame( array( 'edit_books', 'edit_private_books' ), $this->map( 'aps_unarchive_post', 7, 5 ) );
	}

	/**
	 * A site that grants the plugin's capability to a role returns its name,
	 * which must not be mapped again.
	 */
	public function test_a_filter_can_require_the_plugins_own_capability() {
		$this->stub_book( 7, 'draft' );
		\WP_Mock::onFilter( 'aps_default_archive_capability' )->with( 'edit_books', 5 )->reply( 'aps_archive_post' );

		$this->assertSame( array( 'aps_archive_post' ), $this->map( 'aps_archive_post', 7, 5 ) );
	}
}
