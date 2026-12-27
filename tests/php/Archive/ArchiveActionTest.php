<?php
/**
 * Archive\ArchiveAction Tests
 *
 * @since 0.4.0
 * @package ArchivedPostStatus
 * @covers ArchivedPostStatus\Archive\ArchiveAction
 *
 * Pure-enum tests: every method is a single match expression, so coverage
 * is one assertion per case per method.
 */

use ArchivedPostStatus\Archive\ArchiveAction;

/**
 * ArchiveAction test case.
 *
 * @since 0.4.0
 * @covers ArchivedPostStatus\Archive\ArchiveAction
 */
class ArchiveActionTest extends TestCase {

	/**
	 * past_tense() — used as the success query arg in redirect URLs.
	 *
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::past_tense
	 */
	public function test_past_tense_archive_returns_archived() {
		$this->assertSame( 'archived', ArchiveAction::Archive->past_tense() );
	}

	/**
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::past_tense
	 */
	public function test_past_tense_unarchive_returns_unarchived() {
		$this->assertSame( 'unarchived', ArchiveAction::Unarchive->past_tense() );
	}

	/**
	 * query_arg() is an alias for past_tense() — keep the alias contract
	 * explicit so a future refactor cannot silently break readability at
	 * call sites.
	 *
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::query_arg
	 */
	public function test_query_arg_matches_past_tense() {
		$this->assertSame( ArchiveAction::Archive->past_tense(), ArchiveAction::Archive->query_arg() );
		$this->assertSame( ArchiveAction::Unarchive->past_tense(), ArchiveAction::Unarchive->query_arg() );
	}

	/**
	 * nonce_key() formats as 'archive-{id}' / 'unarchive-{id}'.
	 *
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::nonce_key
	 */
	public function test_nonce_key_archive_concatenates_post_id() {
		$this->assertSame( 'archive-42', ArchiveAction::Archive->nonce_key( 42 ) );
	}

	/**
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::nonce_key
	 */
	public function test_nonce_key_unarchive_concatenates_post_id() {
		$this->assertSame( 'unarchive-42', ArchiveAction::Unarchive->nonce_key( 42 ) );
	}

	/**
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::capability
	 */
	public function test_each_action_has_its_own_meta_capability() {
		$this->assertSame( 'aps_archive_post', ArchiveAction::Archive->capability() );
		$this->assertSame( 'aps_unarchive_post', ArchiveAction::Unarchive->capability() );
	}

	/**
	 * Each action reaches its own operation and returns the pre-filter's value
	 * as is, including a bare `true`.
	 *
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::perform
	 * @dataProvider provide_pre_filters
	 *
	 * @param ArchiveAction $action The action to perform.
	 * @param string        $status The post's status before it.
	 * @param array         $args   What the pre-filter receives after the post.
	 */
	public function test_perform_runs_the_matching_operation( ArchiveAction $action, string $status, array $args ) {
		$post = $this->createMockPost( array( 'ID' => 42, 'post_status' => $status ) );
		\WP_Mock::userFunction( 'get_post' )->with( 42 )->andReturn( $post );
		\WP_Mock::userFunction( 'get_post_meta' )->andReturn( '' );
		\WP_Mock::userFunction( 'wp_update_post' )->never();
		\WP_Mock::onFilter( "aps_pre_{$action->value}_post" )->with( null, $post, ...$args )->reply( true );

		$this->assertTrue( $action->perform( 42 ) );
	}

	public static function provide_pre_filters(): array {
		return array(
			'archive'   => array( ArchiveAction::Archive, 'publish', array( 'publish' ) ),
			'unarchive' => array( ArchiveAction::Unarchive, 'archive', array( 'draft' ) ),
		);
	}

	/**
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::perform
	 */
	public function test_perform_forwards_force_to_archiving() {
		$post = $this->createMockPost( array( 'ID' => 42, 'post_status' => 'trash' ) );
		\WP_Mock::userFunction( 'get_post' )->with( 42 )->andReturn( $post );
		\WP_Mock::userFunction( 'wp_update_post' )->once()->andReturn( 42 );

		$this->assertFalse( ArchiveAction::Archive->perform( 42 ) );
		$this->assertSame( $post, ArchiveAction::Archive->perform( 42, true ) );
	}

	// -----------------------------------------------------------------------
	// locked_message() / failure_message() / denied_message()
	// -----------------------------------------------------------------------
	//
	// PostActionHandler::handle_post_action() is shared by both directions but its
	// wp_die() copy used to be archive-only regardless of which action was
	// running. These three accessors give each direction its own complete,
	// independently translatable string — not a shared template assembled by
	// concatenating a direction word into it — so PostActionHandler can select the
	// right copy without ever building a sentence out of fragments.

	/**
	 * locked_message() names the archive action and carries the %s
	 * placeholder PostActionHandler fills in with the locking user's display name.
	 *
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::locked_message
	 */
	public function test_locked_message_archive_names_the_archive_action() {
		$message = ArchiveAction::Archive->locked_message();

		$this->assertStringContainsString( 'cannot archive this item', $message );
		$this->assertStringNotContainsString( 'unarchive', $message );
		$this->assertStringContainsString( '%s', $message );
	}

	/**
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::locked_message
	 */
	public function test_locked_message_unarchive_names_the_unarchive_action() {
		$message = ArchiveAction::Unarchive->locked_message();

		$this->assertStringContainsString( 'cannot unarchive this item', $message );
		$this->assertStringContainsString( '%s', $message );
	}

	/**
	 * failure_message() names the archive action — the wp_die() shown when
	 * ArchiveAction::perform() fails to persist the status change.
	 *
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::failure_message
	 */
	public function test_failure_message_archive_names_the_archive_action() {
		$this->assertSame( 'Error in archiving this item.', ArchiveAction::Archive->failure_message() );
	}

	/**
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::failure_message
	 */
	public function test_failure_message_unarchive_names_the_unarchive_action() {
		$this->assertSame( 'Error in unarchiving this item.', ArchiveAction::Unarchive->failure_message() );
	}

	/**
	 * denied_message() names the archive action — the wp_die() shown when
	 * the current user fails the capability check. This branch used to return
	 * silently with no explanation at all.
	 *
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::denied_message
	 */
	public function test_denied_message_archive_names_the_archive_action() {
		$this->assertSame(
			'You do not have permission to archive this item.',
			ArchiveAction::Archive->denied_message()
		);
	}

	/**
	 * @covers ArchivedPostStatus\Archive\ArchiveAction::denied_message
	 */
	public function test_denied_message_unarchive_names_the_unarchive_action() {
		$this->assertSame(
			'You do not have permission to unarchive this item.',
			ArchiveAction::Unarchive->denied_message()
		);
	}
}
