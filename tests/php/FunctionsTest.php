<?php
/**
 * Facade-contract smoke test for the `aps_*` public global functions.
 *
 * A thin smoke test (mechanics live in the per-class suites) that
 * confirms, for every
 * `aps_*` global facade in `src/functions/functions.php` and
 * `src/functions/deprecated.php`:
 *
 *   1. `function_exists()` returns true (the require_once chain in
 *      {@see \ArchivedPostStatus\Loader::init()} successfully loaded both
 *      files).
 *   2. The symbol is `is_callable()` (no broken signature, no fatal at
 *      definition time).
 *   3. The facade routes through to the lifted static class — verified by
 *      injecting a sentinel at the WP boundary (`apply_filters`,
 *      `current_user_can`, or `get_post`) the delegate's body consults,
 *      and asserting the sentinel is what comes back to the caller.
 *
 * The full mechanics tests now live with the lifted classes:
 *
 *   - {@see \ArchivedPostStatus\Status\ArchiveLabel}        → ArchiveLabelTest
 *   - {@see \ArchivedPostStatus\Archive\ViewCapability}     → ViewCapabilityTest
 *   - {@see \ArchivedPostStatus\Archive\ReadOnlyPolicy}     → ReadOnlyPolicyTest
 *   - {@see \ArchivedPostStatus\Archive\ArchiveOperation}   → ArchiveOperationTest
 *   - {@see \ArchivedPostStatus\Archive\UnarchiveOperation} → UnarchiveOperationTest
 *
 * This file catches "did someone break a delegate signature" and "is this
 * facade still exposed at the documented global name" — nothing more.
 *
 * @since 0.4.0
 * @package ArchivedPostStatus
 */

/**
 * Functions test case.
 *
 * @since 0.3.9
 */
class FunctionsTest extends TestCase {

	/**
	 * It still escapes the label, as 0.3.13 did.
	 *
	 * @covers ::aps_archived_label_string
	 */
	public function test_aps_archived_label_string_is_deprecated_and_returns_the_escaped_label() {
		\WP_Mock::userFunction( '_deprecated_function' )->once();
		\WP_Mock::userFunction( '__', array( 'return' => 'Archived' ) );
		\WP_Mock::userFunction( 'esc_attr' )->with( 'R&D' )->andReturn( 'R&amp;D' );
		\WP_Mock::onFilter( 'aps_archived_label_string' )->with( 'Archived' )->reply( 'R&D' );

		$this->assertSame( 'R&amp;D', aps_archived_label_string() );
	}

	/**
	 * @covers ::aps_current_user_can_view
	 */
	public function test_aps_current_user_can_view_is_deprecated_and_checks_the_filtered_capability() {
		\WP_Mock::userFunction( '_deprecated_function' )->once();
		\WP_Mock::onFilter( 'aps_default_read_capability' )->with( 'read_private_posts', 0 )->reply( 'manage_options' );
		\WP_Mock::userFunction( 'current_user_can' )->with( 'manage_options', 0 )->andReturn( true );

		$this->assertTrue( aps_current_user_can_view() );
	}

	/**
	 * @covers ::aps_is_read_only
	 */
	public function test_aps_is_read_only_is_deprecated_and_returns_the_filtered_value() {
		\WP_Mock::userFunction( '_deprecated_function' )->once();
		\WP_Mock::onFilter( 'aps_is_read_only' )->with( true )->reply( false );

		$this->assertFalse( aps_is_read_only() );
	}

	/**
	 * `aps_archive_post()` is exposed and routes through
	 * {@see \ArchivedPostStatus\Archive\ArchiveOperation::perform()} —
	 * verified by the "post does not exist" short-circuit which returns
	 * `false`.
	 *
	 * @covers ::aps_archive_post
	 */
	public function test_aps_archive_post_facade_delegates_to_archive_operation() {
		$this->assertTrue( function_exists( 'aps_archive_post' ) );
		$this->assertTrue( is_callable( 'aps_archive_post' ) );

		\WP_Mock::userFunction( 'get_post' )->andReturn( null );

		$this->assertFalse( aps_archive_post( 999 ) );
	}

	/**
	 * @covers ::aps_archive_post
	 */
	public function test_aps_archive_post_enforces_archivable_statuses_unless_forced() {
		$post = $this->createMockPost(
			array(
				'ID'          => 42,
				'post_status' => 'trash',
			)
		);

		\WP_Mock::userFunction( 'get_post' )->with( 42 )->andReturn( $post );
		\WP_Mock::userFunction( 'wp_update_post' )->once()->andReturn( 42 );
		\WP_Mock::onFilter( 'aps_pre_archive_post' )
			->with( null, $post, 'trash' )
			->reply( null );

		$this->assertFalse( aps_archive_post( 42 ) );
		$this->assertEquals( $post, aps_archive_post( 42, true ) );
	}

	/**
	 * `aps_unarchive_post()` is exposed and routes through
	 * {@see \ArchivedPostStatus\Archive\UnarchiveOperation::perform()} —
	 * verified by the "post does not exist" short-circuit.
	 *
	 * @covers ::aps_unarchive_post
	 */
	public function test_aps_unarchive_post_facade_delegates_to_unarchive_operation() {
		$this->assertTrue( function_exists( 'aps_unarchive_post' ) );
		$this->assertTrue( is_callable( 'aps_unarchive_post' ) );

		\WP_Mock::userFunction( 'get_post' )->andReturn( null );

		$this->assertFalse( aps_unarchive_post( 999 ) );
	}

	/**
	 * `aps_is_excluded_post_type()` self-deprecates via
	 * `_deprecated_function()` and keeps its exact pre-0.4.0 semantics:
	 * membership in the filterable `aps_excluded_post_types` list — a
	 * non-public type is unsupported but not excluded.
	 *
	 * @covers ::aps_is_excluded_post_type
	 */
	public function test_aps_is_excluded_post_type_keeps_its_pre_040_membership_semantics() {
		$this->assertTrue( function_exists( 'aps_is_excluded_post_type' ) );
		$this->assertTrue( is_callable( 'aps_is_excluded_post_type' ) );

		\WP_Mock::userFunction( '_deprecated_function' )
			->with( 'aps_is_excluded_post_type', '0.4.0', 'the aps_supported_post_types filter' )
			->times( 2 );
		\WP_Mock::onFilter( 'aps_excluded_post_types' )
			->with( array( 'attachment' ) )
			->reply( array( 'attachment' ) );

		$this->assertTrue( aps_is_excluded_post_type( 'attachment' ) );

		// A non-public CPT outside the excluded list is NOT excluded, even
		// though it is unsupported.
		$this->assertFalse( aps_is_excluded_post_type( 'internal_notes' ) );
	}

	/**
	 * `aps_post_status_slug()` still returns the filtered slug.
	 *
	 * @covers ::aps_post_status_slug
	 */
	public function test_aps_post_status_slug_is_deprecated_and_returns_the_filtered_slug() {
		\WP_Mock::userFunction( '_deprecated_function' )->once();
		\WP_Mock::userFunction( 'esc_attr' )->andReturnArg( 0 );
		\WP_Mock::onFilter( 'aps_post_status_slug' )->with( 'archive' )->reply( 'retired' );

		$this->assertSame( 'retired', aps_post_status_slug() );
	}

	/**
	 * The global namespace holds the public API and the deprecated functions.
	 *
	 * @coversNothing
	 */
	public function test_no_other_functions_are_declared() {
		$declared = array();
		foreach ( glob( dirname( __DIR__, 2 ) . '/src/functions/*.php' ) as $file ) {
			preg_match_all( '/^function (\w+)/m', file_get_contents( $file ), $matches );
			$declared[ basename( $file, '.php' ) ] = $matches[1];
		}

		$this->assertSame( array( 'aps_archive_post', 'aps_unarchive_post' ), $declared['functions'] );
		$this->assertSame(
			array(
				'aps_is_excluded_post_type',
				'aps_post_status_slug',
				'aps_archived_label_string',
				'aps_is_read_only',
				'aps_current_user_can_view',
			),
			$declared['deprecated']
		);
	}
}
