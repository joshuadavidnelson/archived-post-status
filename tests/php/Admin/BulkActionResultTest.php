<?php
/**
 * Admin\BulkActionResult Tests
 *
 * @since 0.4.0
 * @package ArchivedPostStatus
 * @covers ArchivedPostStatus\Admin\BulkActionResult
 *
 * Pure value-object tests for the bulk-action accumulator. The only WP
 * surface this class touches is add_query_arg(), which is mocked per test
 * so we can verify the query args that get applied to the redirect URL.
 */

use ArchivedPostStatus\Admin\BulkActionResult;
use ArchivedPostStatus\Archive\ArchiveAction;

/**
 * BulkActionResult test case.
 *
 * @since 0.4.0
 * @covers ArchivedPostStatus\Admin\BulkActionResult
 */
class BulkActionResultTest extends TestCase {

	/**
	 * apply_to_url() always adds the action's query arg with the success count.
	 * When locked/ids are all zero/empty, only the action key is added.
	 *
	 * @covers ArchivedPostStatus\Admin\BulkActionResult::apply_to_url
	 */
	public function test_apply_to_url_adds_only_action_query_arg_when_no_skips() {
		$result = new BulkActionResult();
		$result->record( 7 );
		$result->record( 8 );

		$captured = array();
		\WP_Mock::userFunction( 'add_query_arg' )
			->andReturnUsing( function ( $key, $value, $url ) use ( &$captured ) {
				$captured[] = array( $key, $value );
				return $url . '?' . $key . '=' . $value;
			} );

		$final_url = $result->apply_to_url( 'http://example.test/wp-admin/edit.php', ArchiveAction::Archive );

		// The action's query_arg is added with the success count …
		$this->assertContains( array( 'archived', 2 ), $captured );
		// … the ids list is added as a comma-joined string …
		$this->assertContains( array( 'ids', '7,8' ), $captured );
		// … and no locked arg is appended when that counter is 0.
		foreach ( $captured as $pair ) {
			$this->assertNotSame( 'aps_locked', $pair[0] );
		}
		$this->assertStringContainsString( 'archived=2', $final_url );
	}

	/**
	 * @covers ArchivedPostStatus\Admin\BulkActionResult::apply_to_url
	 */
	public function test_apply_to_url_adds_locked_arg_when_recorded() {
		$result = new BulkActionResult();
		$result->record( 5 );
		$result->record_locked();
		$result->record_locked();

		$captured = array();
		\WP_Mock::userFunction( 'add_query_arg' )
			->andReturnUsing( function ( $key, $value, $url ) use ( &$captured ) {
				$captured[] = array( $key, $value );
				return $url;
			} );

		$result->apply_to_url( 'http://example.test/wp-admin/edit.php', ArchiveAction::Unarchive );

		$this->assertContains( array( 'unarchived', 1 ), $captured );
		$this->assertContains( array( 'aps_locked', 2 ), $captured );
		$this->assertContains( array( 'ids', '5' ), $captured );
	}

	/**
	 * apply_to_url() omits the 'ids' query arg entirely when no post was
	 * successfully recorded — the redirect can advertise only the skip counts.
	 *
	 * @covers ArchivedPostStatus\Admin\BulkActionResult::apply_to_url
	 */
	public function test_apply_to_url_omits_ids_when_no_successful_records() {
		$result = new BulkActionResult();
		$result->record_locked();

		$captured = array();
		\WP_Mock::userFunction( 'add_query_arg' )
			->andReturnUsing( function ( $key, $value, $url ) use ( &$captured ) {
				$captured[] = array( $key, $value );
				return $url;
			} );

		$result->apply_to_url( 'http://example.test/wp-admin/edit.php', ArchiveAction::Archive );

		// 'archived=0' is always added; 'aps_locked=1' is added; 'ids' is NOT.
		$this->assertContains( array( 'archived', 0 ), $captured );
		$this->assertContains( array( 'aps_locked', 1 ), $captured );
		foreach ( $captured as $pair ) {
			$this->assertNotSame( 'ids', $pair[0] );
		}
	}

	// -----------------------------------------------------------------------
	// reason-bucket API
	// -----------------------------------------------------------------------

	/**
	 * Each reason counts in its own arg and in the total, and in nothing else.
	 *
	 * @dataProvider provide_skip_reasons
	 * @covers ArchivedPostStatus\Admin\BulkActionResult::apply_to_url
	 */
	public function test_each_skip_reason_reaches_only_its_own_arg_and_the_total( string $method, string $arg ) {
		$result = new BulkActionResult();
		$result->$method();
		$result->$method();

		$captured = array();
		\WP_Mock::userFunction( 'add_query_arg' )
			->andReturnUsing( function ( $key, $value, $url ) use ( &$captured ) {
				$captured[ $key ] = $value;
				return $url;
			} );

		$result->apply_to_url( 'http://example.test/wp-admin/edit.php', ArchiveAction::Archive );

		$this->assertSame(
			array(
				'archived'    => 0,
				'aps_skipped' => 2,
				$arg          => 2,
			),
			$captured
		);
	}

	public static function provide_skip_reasons(): array {
		return array(
			'locked'       => array( 'record_locked', 'aps_locked' ),
			'denied'       => array( 'record_denied', 'denied' ),
			'not found'    => array( 'record_not_found', 'not_found' ),
			'wrong status' => array( 'record_wrong_status', 'wrong_status' ),
		);
	}

	/**
	 * @covers ArchivedPostStatus\Admin\BulkActionResult::apply_to_url
	 * @covers ArchivedPostStatus\Admin\BulkActionResult::skipped_count
	 */
	public function test_apply_to_url_emits_per_bucket_and_aggregate_skipped_args() {
		$result = new BulkActionResult();
		$result->record( 1 );
		$result->record_denied();
		$result->record_not_found();
		$result->record_wrong_status();
		$result->record_locked();

		$captured = array();
		\WP_Mock::userFunction( 'add_query_arg' )
			->andReturnUsing( function ( $key, $value, $url ) use ( &$captured ) {
				$captured[ $key ] = $value;
				return $url;
			} );

		$result->apply_to_url( 'http://example.test/wp-admin/edit.php', ArchiveAction::Archive );

		$this->assertSame( 1, $captured['archived'] ?? null );
		$this->assertSame( 1, $captured['denied'] ?? null );
		$this->assertSame( 1, $captured['not_found'] ?? null );
		$this->assertSame( 1, $captured['wrong_status'] ?? null );
		$this->assertSame( 1, $captured['aps_locked'] ?? null );
		// Aggregate: denied + not_found + wrong_status + locked = 4.
		$this->assertSame( 4, $captured['aps_skipped'] ?? null );
	}

	// -----------------------------------------------------------------------
	// ids= URL-length cap
	// -----------------------------------------------------------------------

	/**
	 * At exactly the MAX_IDS_IN_URL cap (200), the 'ids' arg is still
	 * emitted — the cap excludes only counts strictly greater than it.
	 *
	 * @covers ArchivedPostStatus\Admin\BulkActionResult::apply_to_url
	 */
	public function test_apply_to_url_includes_ids_when_count_is_exactly_at_cap() {
		$result = new BulkActionResult();
		for ( $i = 1; $i <= 200; $i++ ) {
			$result->record( $i );
		}

		$captured = array();
		\WP_Mock::userFunction( 'add_query_arg' )
			->andReturnUsing( function ( $key, $value, $url ) use ( &$captured ) {
				$captured[ $key ] = $value;
				return $url;
			} );

		$result->apply_to_url( 'http://example.test/wp-admin/edit.php', ArchiveAction::Archive );

		$this->assertArrayHasKey( 'ids', $captured, 'the ids arg must still be emitted at exactly the cap' );
		$this->assertSame( 200, $captured['archived'] );
	}

	/**
	 * Beyond MAX_IDS_IN_URL (201+ successful ids), apply_to_url() omits the
	 * 'ids' query arg entirely — a large bulk batch degrades to a
	 * count-only success notice instead of risking a URL-length-related
	 * redirect failure. The action's own counter arg (e.g. 'archived=201')
	 * is still emitted so the count-only notice renders correctly.
	 *
	 * @covers ArchivedPostStatus\Admin\BulkActionResult::apply_to_url
	 */
	public function test_apply_to_url_omits_ids_when_count_exceeds_cap() {
		$result = new BulkActionResult();
		for ( $i = 1; $i <= 201; $i++ ) {
			$result->record( $i );
		}

		$captured = array();
		\WP_Mock::userFunction( 'add_query_arg' )
			->andReturnUsing( function ( $key, $value, $url ) use ( &$captured ) {
				$captured[ $key ] = $value;
				return $url;
			} );

		$result->apply_to_url( 'http://example.test/wp-admin/edit.php', ArchiveAction::Archive );

		$this->assertArrayNotHasKey( 'ids', $captured, 'the ids arg must be omitted once the cap is exceeded' );
		$this->assertSame( 201, $captured['archived'] ?? null, 'the plain success count must still be emitted' );
	}

	// -----------------------------------------------------------------------
	// Exact-match pin (Phase 0c) — see docs/plans/0.4.0-refactor.md Step 0.
	// -----------------------------------------------------------------------

	/**
	 * Exact-match pin for apply_to_url() with EVERY bucket populated: a
	 * success record, a locked skip, a denied skip, a not_found skip, and a
	 * wrong_status skip. Pins both the exact ordered sequence of
	 * (arg name, value) pairs handed to add_query_arg() — proving the call
	 * order matches the source (action arg, skipped aggregate, locked,
	 * denied, not_found, wrong_status, ids) — and the exact resulting URL
	 * string built from those calls.
	 *
	 * This is the contract that makes the NoticeQueryArg migration safe:
	 * apply_to_url() uses $action->query_arg() for the archived/unarchived
	 * name and inline literals for the other six, and 'ids' is only
	 * emitted when count( $this->ids ) <= MAX_IDS_IN_URL.
	 *
	 * @covers ArchivedPostStatus\Admin\BulkActionResult::apply_to_url
	 */
	public function test_apply_to_url_pins_the_exact_arg_names_and_url_with_every_bucket_populated() {
		$result = new BulkActionResult();
		$result->record( 1 );
		$result->record( 2 );
		$result->record_locked();
		$result->record_denied();
		$result->record_not_found();
		$result->record_wrong_status();

		$captured = array();
		\WP_Mock::userFunction( 'add_query_arg' )
			->andReturnUsing( function ( $key, $value, $url ) use ( &$captured ) {
				$captured[] = array( $key, $value );
				return $url . '&' . $key . '=' . $value;
			} );

		$final_url = $result->apply_to_url( 'http://example.test/wp-admin/edit.php', ArchiveAction::Archive );

		$this->assertSame(
			array(
				array( 'archived', 2 ),
				array( 'aps_skipped', 4 ),
				array( 'aps_locked', 1 ),
				array( 'denied', 1 ),
				array( 'not_found', 1 ),
				array( 'wrong_status', 1 ),
				array( 'ids', '1,2' ),
			),
			$captured,
			'add_query_arg() must be called with exactly these arg names, values, and order'
		);

		$this->assertSame(
			'http://example.test/wp-admin/edit.php&archived=2&aps_skipped=4&aps_locked=1&denied=1&not_found=1&wrong_status=1&ids=1,2',
			$final_url
		);
	}
}
