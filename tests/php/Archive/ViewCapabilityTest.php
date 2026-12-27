<?php
/**
 * Archive\ViewCapability Tests
 *
 * @since 0.4.0
 * @package ArchivedPostStatus
 * @covers ArchivedPostStatus\Archive\ViewCapability
 */

use ArchivedPostStatus\Archive\ViewCapability;

/**
 * @since 0.4.0
 * @covers ArchivedPostStatus\Archive\ViewCapability
 */
class ViewCapabilityTest extends TestCase {

	/**
	 * Stub the current user and what they hold.
	 *
	 * @param int                $user_id The current user ID.
	 * @param array<int, string> $held    Capabilities held.
	 */
	private function stubUser( int $user_id, array $held ): void {
		\WP_Mock::userFunction( 'get_current_user_id' )->andReturn( $user_id );
		\WP_Mock::userFunction( 'current_user_can' )->andReturnUsing(
			static fn( $capability ) => in_array( $capability, $held, true )
		);
		\WP_Mock::userFunction( 'user_can' )->andReturnUsing(
			static fn( $user, $capability ) => $user === $user_id && in_array( $capability, $held, true )
		);
	}

	/**
	 * Stub archived post 5, a `book`, by the given author.
	 */
	private function stubBook( int $author, bool $registered = true ): void {
		$post = $this->createMockPost( array( 'ID' => 5, 'post_type' => 'book', 'post_author' => $author ) );
		$type = (object) array( 'cap' => (object) array( 'read' => 'read', 'read_private_posts' => 'read_private_books' ) );

		\WP_Mock::userFunction( 'get_post' )->with( 5 )->andReturn( $post );
		\WP_Mock::userFunction( 'get_post_type_object' )->with( 'book' )->andReturn( $registered ? $type : null );
	}

	/**
	 * @return array<string, array{0: array<int, string>, 1: bool}>
	 */
	public function no_post_provider(): array {
		return array(
			'read_private_posts' => array( array( 'read', 'read_private_posts' ), true ),
			'read only'          => array( array( 'read' ), false ),
		);
	}

	/**
	 * @dataProvider no_post_provider
	 *
	 * @param array<int, string> $held    Capabilities held.
	 * @param bool               $granted Expected result.
	 */
	public function test_without_a_post_needs_read_private_posts( array $held, bool $granted ) {
		$this->stubUser( 3, $held );
		\WP_Mock::userFunction( 'get_post_type_object' )->andReturn( null );

		$this->assertSame( $granted, ViewCapability::granted() );
	}

	/**
	 * @return array<string, array{0: int, 1: int, 2: array<int, string>, 3: bool}>
	 */
	public function post_provider(): array {
		return array(
			"others', generic capability"        => array( 3, 9, array( 'read', 'read_private_posts' ), true ),
			"others', the type's own capability" => array( 3, 9, array( 'read', 'read_private_books' ), true ),
			"others', neither"                   => array( 3, 9, array( 'read', 'edit_posts' ), false ),
			'own, with only read'                => array( 9, 9, array( 'read' ), true ),
			'own, no longer a member'            => array( 9, 9, array(), false ),
			'anonymous, post without an author'  => array( 0, 0, array(), false ),
		);
	}

	/**
	 * @dataProvider post_provider
	 *
	 * @param int                $user_id The current user ID.
	 * @param int                $author  The post author.
	 * @param array<int, string> $held    Capabilities held.
	 * @param bool               $granted Expected result.
	 */
	public function test_view_access_to_an_archived_post( int $user_id, int $author, array $held, bool $granted ) {
		$this->stubBook( $author );
		$this->stubUser( $user_id, $held );

		$this->assertSame( $granted, ViewCapability::granted( 5 ) );
	}

	/**
	 * A post type can be checked without a post, as for a list.
	 */
	public function test_a_post_type_accepts_its_own_capability() {
		$this->stubBook( 9 );
		$this->stubUser( 3, array( 'read_private_books' ) );

		$this->assertTrue( ViewCapability::granted( 0, 'book' ) );
	}

	/**
	 * The filter replaces either default for others' posts.
	 */
	public function test_filter_replaces_the_capability_for_others() {
		$this->stubBook( 9 );
		$this->stubUser( 3, array( 'read', 'read_private_posts', 'read_private_books' ) );
		\WP_Mock::onFilter( 'aps_default_read_capability' )->with( 'read_private_books', 5 )->reply( 'manage_options' );

		$this->assertFalse( ViewCapability::granted( 5 ) );
	}

	/**
	 * An author keeps access to their posts of a type that is no longer registered.
	 */
	public function test_own_post_of_an_unregistered_type() {
		$this->stubBook( 9, false );
		$this->stubUser( 9, array( 'read' ) );

		$this->assertTrue( ViewCapability::granted( 5 ) );
	}
}
