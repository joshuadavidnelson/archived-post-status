<?php
/**
 * Archive\ReadOnlyPolicy Tests
 *
 * @since 0.4.0
 * @package ArchivedPostStatus
 * @covers ArchivedPostStatus\Archive\ReadOnlyPolicy
 *
 * Mirrors the facade tests in FunctionsTest
 * (`test_is_read_only_defaults_to_true_and_applies_filter`,
 * `test_read_only_mode_can_be_disabled_via_filter`) but exercises the
 * lifted SUT directly.
 */

use ArchivedPostStatus\Archive\ReadOnlyPolicy;

/**
 * @since 0.4.0
 * @covers ArchivedPostStatus\Archive\ReadOnlyPolicy
 */
class ReadOnlyPolicyTest extends TestCase {

	/**
	 * Default-path: with no filter override, archived content is read-only.
	 * The default `true` is applied through `aps_is_read_only`.
	 *
	 * @covers ArchivedPostStatus\Archive\ReadOnlyPolicy::enabled
	 */
	public function test_enabled_defaults_to_true_and_applies_filter() {
		\WP_Mock::expectFilter( 'aps_is_read_only', true );

		$this->assertTrue( ReadOnlyPolicy::enabled() );
	}

	/**
	 * Filter-override path: sites that want to allow direct edits to
	 * archived posts can flip the policy off via `aps_is_read_only`.
	 *
	 * @covers ArchivedPostStatus\Archive\ReadOnlyPolicy::enabled
	 */
	public function test_enabled_can_be_disabled_via_filter() {
		\WP_Mock::onFilter( 'aps_is_read_only' )
			->with( true )
			->reply( false );

		$this->assertFalse( ReadOnlyPolicy::enabled() );
	}

	/**
	 * Edge case: non-boolean filter returns are coerced via the `(bool)`
	 * cast that the SUT applies. Pin the cast so a future change can't
	 * silently regress the contract.
	 *
	 * @covers ArchivedPostStatus\Archive\ReadOnlyPolicy::enabled
	 */
	public function test_enabled_casts_non_boolean_filter_return_to_bool() {
		\WP_Mock::onFilter( 'aps_is_read_only' )
			->with( true )
			->reply( 0 );

		$this->assertFalse( ReadOnlyPolicy::enabled() );
	}

	/**
	 * Read-only mode on and the post archived: the post is read-only.
	 *
	 * @covers ArchivedPostStatus\Archive\ReadOnlyPolicy::applies_to
	 */
	public function test_applies_to_is_true_for_archived_post_while_enabled() {
		$post = new \WP_Post( array( 'ID' => 5, 'post_status' => 'archive', 'post_type' => 'post' ) );

		$this->assertTrue( ReadOnlyPolicy::applies_to( $post ) );
	}

	/**
	 * Read-only mode off: an archived post is not read-only.
	 *
	 * @covers ArchivedPostStatus\Archive\ReadOnlyPolicy::applies_to
	 */
	public function test_applies_to_is_false_for_archived_post_while_disabled() {
		\WP_Mock::onFilter( 'aps_is_read_only' )
			->with( true )
			->reply( false );

		$post = new \WP_Post( array( 'ID' => 5, 'post_status' => 'archive', 'post_type' => 'post' ) );

		$this->assertFalse( ReadOnlyPolicy::applies_to( $post ) );
	}

	/**
	 * Read-only mode on: only the archived status is read-only.
	 *
	 * @covers ArchivedPostStatus\Archive\ReadOnlyPolicy::applies_to
	 */
	public function test_applies_to_is_false_for_non_archived_post_while_enabled() {
		$post = new \WP_Post( array( 'ID' => 5, 'post_status' => 'publish' ) );

		$this->assertFalse( ReadOnlyPolicy::applies_to( $post ) );
	}

	/**
	 * "Archived" is the resolved slug, not the literal `archive`.
	 *
	 * @covers ArchivedPostStatus\Archive\ReadOnlyPolicy::applies_to
	 */
	public function test_applies_to_follows_the_filtered_archived_slug() {
		\WP_Mock::onFilter( 'aps_post_status_slug' )
			->with( 'archive' )
			->reply( 'shelved' );

		$this->assertTrue( ReadOnlyPolicy::applies_to( new \WP_Post( array( 'post_status' => 'shelved', 'post_type' => 'post' ) ) ) );
		$this->assertFalse( ReadOnlyPolicy::applies_to( new \WP_Post( array( 'post_status' => 'archive', 'post_type' => 'post' ) ) ) );
	}

	/**
	 * A post type that cannot be archived is not locked either: 0.3.x could
	 * archive non-public types, and those posts must not be stranded.
	 *
	 * @covers ArchivedPostStatus\Archive\ReadOnlyPolicy::applies_to
	 */
	public function test_applies_to_is_false_for_archived_post_of_unsupported_type() {
		$post = new \WP_Post( array( 'post_status' => 'archive', 'post_type' => 'internal_doc' ) );

		$this->assertFalse( ReadOnlyPolicy::applies_to( $post ) );
	}
}
