<?php
/**
 * NoticeBuilder Tests
 *
 * @since 0.4.0
 * @package ArchivedPostStatus
 * @covers ArchivedPostStatus\Admin\NoticeBuilder
 *
 * Direct unit coverage on `parse_ids()`, the two `build_*` methods, and the
 * `build_notices()` orchestration — separate from the
 * `Notices::display_notices()` HTML-render tests in `NoticesTest`.
 */

/**
 * NoticeBuilder test case.
 *
 * @since 0.4.0
 * @covers ArchivedPostStatus\Admin\NoticeBuilder
 */
class NoticeBuilderTest extends TestCase {

	/**
	 * @var ArchivedPostStatus\Admin\NoticeBuilder
	 */
	protected $builder;

	public function set_up() {
		parent::set_up();
		$this->builder = new ArchivedPostStatus\Admin\NoticeBuilder();
	}

	// -----------------------------------------------------------------------
	// parse_ids()
	// -----------------------------------------------------------------------
	//
	// Normalizes the `ids` query var into an int[] regardless of whether
	// WordPress handed us:
	//   - a CSV string ("1,2,3")
	//   - a real array ([1, 2, 3])
	//   - an array whose first element is itself a CSV string (["1,2,3"])
	//
	// The third shape shows up because some core list-table flows pass
	// `ids` through `wp_parse_id_list()` before the query var is read,
	// and others don't. Both shapes flow through here.
	//
	// Moved from `NoticesTest::test_parse_ids_normalizes_inputs_to_int_array`
	// `parse_ids()` is public on
	// `NoticeBuilder`, so the test no longer needs ReflectionMethod.

	/**
	 * Data provider for parse_ids().
	 *
	 * @return array<string, array{0: mixed, 1: array<int, int>}>
	 */
	public function parse_ids_provider(): array {
		return array(
			'csv string'                            => array( '1,2,3', array( 1, 2, 3 ) ),
			'native int array'                      => array( array( 1, 2, 3 ), array( 1, 2, 3 ) ),
			'array containing csv string in [0]'    => array( array( '1,2,3' ), array( 1, 2, 3 ) ),
			'empty string'                          => array( '', array() ),
			'non-numeric string'                    => array( 'abc', array() ),
			'mixed numeric and non-numeric string'  => array( '1,abc,3', array( 1, 3 ) ),
			// `false` is what WordPress hands back for unset query vars; the
			// `! $ids` guard short-circuits to an empty array.
			'falsy bool from unset query var'       => array( false, array() ),
		);
	}

	/**
	 * parse_ids() returns int[] for each documented input shape, dropping
	 * non-numeric tokens and never raising on absent values.
	 *
	 * @dataProvider parse_ids_provider
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::parse_ids
	 *
	 * @param mixed       $input    Raw value as it would come from get_query_var().
	 * @param array<int>  $expected The normalized int[] we expect back.
	 */
	public function test_parse_ids_normalizes_inputs_to_int_array( $input, array $expected ) {
		$result = $this->builder->parse_ids( $input );

		// array_filter inside parse_ids() preserves source keys; for the
		// "mixed" case the expected indices aren't a 0..N sequence. Sort
		// by value so the assertion checks "right set of ids" rather than
		// "right keys" — keys aren't part of the contract.
		$result_values = array_values( $result );
		sort( $result_values );
		$expected_sorted = $expected;
		sort( $expected_sorted );

		$this->assertSame( $expected_sorted, $result_values );
	}

	// -----------------------------------------------------------------------
	// build_archive_notice()
	// -----------------------------------------------------------------------
	//
	// `build_archive_notice( int $count, array<int> $ids, string $post_type )`
	// returns a translation-ready string. With at least one id, the message
	// is suffixed with an Undo anchor pointing at the `unarchive` bulk
	// action; without ids (e.g. a count-only locked-post recovery flow),
	// only the count message comes back.

	/**
	 * Common WP-boundary stubs shared across the build_archive_notice cases.
	 *
	 * `wp_nonce_url` returns the URL with a sentinel `_wpnonce` query arg
	 * appended so callers can verify the nonce hop actually fired.
	 */
	private function stubArchiveNoticeBoundary(): void {
		\WP_Mock::userFunction( '_n' )->andReturnUsing(
			static function ( $singular, $plural, $count ) {
				return 1 === (int) $count ? $singular : $plural;
			}
		);
		\WP_Mock::userFunction( 'number_format_i18n' )
			->andReturnUsing( static fn( $n ) => (string) $n );
		\WP_Mock::userFunction( 'admin_url' )
			->andReturnUsing( static fn( $path ) => 'http://example.com/wp-admin/' . ltrim( (string) $path, '/' ) );
		\WP_Mock::userFunction( 'wp_nonce_url' )
			->andReturnUsing( static fn( $url ) => $url . '&_wpnonce=test' );
		\WP_Mock::userFunction( '__' )
			->with( 'Undo', 'archived-post-status' )->andReturn( 'Undo' );
		\WP_Mock::userFunction( 'esc_url' )
			->andReturnUsing( static fn( $url ) => (string) $url );
	}

	/**
	 * Single-post archive: the message uses the singular form and appends
	 * an Undo anchor carrying the post id.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_archive_notice
	 */
	public function test_build_archive_notice_single_post_includes_undo_anchor_with_id() {
		$this->stubArchiveNoticeBoundary();

		$message = $this->builder->build_archive_notice( 1, array( 123 ), 'post' );

		$this->assertStringContainsString( 'post moved to the Archive', $message );
		$this->assertStringContainsString( '<a href=', $message );
		$this->assertStringContainsString( 'ids=123', $message );
		$this->assertStringContainsString( '_wpnonce=test', $message );
		$this->assertStringContainsString( 'action=unarchive', $message );
		$this->assertStringContainsString( 'doaction=undo', $message );
	}

	/**
	 * Bulk archive: the plural form fires and the Undo anchor carries the
	 * full CSV id list, not just the first id.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_archive_notice
	 */
	public function test_build_archive_notice_bulk_includes_full_id_list_in_undo_anchor() {
		$this->stubArchiveNoticeBoundary();

		$message = $this->builder->build_archive_notice( 3, array( 123, 456, 789 ), 'post' );

		$this->assertStringContainsString( 'posts moved to the Archive', $message );
		$this->assertStringContainsString( 'ids=123,456,789', $message );
	}

	/**
	 * When the ids array is empty (e.g. a counter-only message flow), the
	 * Undo anchor must NOT be appended — there's nothing to undo.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_archive_notice
	 */
	public function test_build_archive_notice_omits_undo_anchor_when_ids_empty() {
		// No need for the full fixture — the empty-ids branch never reaches
		// wp_nonce_url / admin_url / esc_url, so we only stub the _n + format.
		\WP_Mock::userFunction( '_n' )->andReturn( '2 posts moved to the Archive.' );
		\WP_Mock::userFunction( 'number_format_i18n' )->andReturn( '2' );

		$message = $this->builder->build_archive_notice( 2, array(), 'post' );

		$this->assertStringNotContainsString( '<a href=', $message );
		$this->assertStringContainsString( 'moved to the Archive', $message );
	}

	// -----------------------------------------------------------------------
	// build_unarchive_notice()
	// -----------------------------------------------------------------------
	//
	// `build_unarchive_notice( int $count, array<int> $ids )` returns a
	// translation-ready string. The single-id branch appends an Edit anchor
	// pointing back at the now-restored post (only when the current user
	// has the edit_post capability AND the post type still resolves to a
	// real post-type object). Bulk unarchive returns the count message
	// alone — no edit link, because there's no single post to edit.

	/**
	 * Single-post unarchive: appends an Edit link routed through
	 * `get_edit_post_link()` with the post type object's `edit_item` label.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_unarchive_notice
	 */
	public function test_build_unarchive_notice_single_post_appends_edit_link() {
		\WP_Mock::userFunction( '_n' )->andReturn( '1 post restored from the Archive.' );
		\WP_Mock::userFunction( 'number_format_i18n' )->andReturn( '1' );

		\WP_Mock::userFunction( 'current_user_can' )
			->with( 'edit_post', 123 )->andReturn( true );
		\WP_Mock::userFunction( 'get_post_type' )
			->with( 123 )->andReturn( 'post' );

		$post_type_object                  = new \stdClass();
		$post_type_object->labels          = new \stdClass();
		$post_type_object->labels->edit_item = 'Edit Post';
		\WP_Mock::userFunction( 'get_post_type_object' )
			->with( 'post' )->andReturn( $post_type_object );
		\WP_Mock::userFunction( 'get_edit_post_link' )
			->with( 123 )->andReturn( 'http://example.com/wp-admin/post.php?post=123&action=edit' );
		\WP_Mock::userFunction( 'esc_url' )
			->andReturnUsing( static fn( $url ) => (string) $url );
		\WP_Mock::userFunction( 'esc_html' )
			->andReturnUsing( static fn( $text ) => (string) $text );

		$message = $this->builder->build_unarchive_notice( 1, array( 123 ) );

		$this->assertStringContainsString( 'restored from the Archive', $message );
		$this->assertStringContainsString( '<a href=', $message );
		$this->assertStringContainsString( 'post=123', $message );
		$this->assertStringContainsString( 'Edit Post', $message );
	}

	/**
	 * Single-post unarchive without the edit capability: the message comes
	 * back without an Edit anchor (no point linking to a screen the user
	 * can't open).
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_unarchive_notice
	 */
	public function test_build_unarchive_notice_omits_edit_link_when_user_cannot_edit() {
		\WP_Mock::userFunction( '_n' )->andReturn( '1 post restored from the Archive.' );
		\WP_Mock::userFunction( 'number_format_i18n' )->andReturn( '1' );
		\WP_Mock::userFunction( 'current_user_can' )
			->with( 'edit_post', 123 )->andReturn( false );

		$message = $this->builder->build_unarchive_notice( 1, array( 123 ) );

		$this->assertStringContainsString( 'restored from the Archive', $message );
		$this->assertStringNotContainsString( '<a href=', $message );
	}

	/**
	 * Edit-link-gate regression: the routing
	 * through the centralized `aps_current_user_can_edit()` helper, which
	 * consults the `aps_default_edit_capability` filter to resolve the
	 * capability. Filtering the cap to one the user lacks must suppress
	 * the edit anchor without touching NoticeBuilder.
	 *
	 * Proves the cap question now goes through a single filterable
	 * surface — sites can grant or deny the unarchive-notice edit link
	 * without intercepting the raw `current_user_can` call site.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_unarchive_notice
	 */
	public function test_build_unarchive_notice_respects_edit_capability_filter_override() {
		\WP_Mock::userFunction( '_n' )->andReturn( '1 post restored from the Archive.' );
		\WP_Mock::userFunction( 'number_format_i18n' )->andReturn( '1' );

		// Filter resolves to a capability the user does not hold. The
		// helper must call current_user_can() with the filtered cap (not
		// the default 'edit_post') and treat the false return as a denial.
		\WP_Mock::onFilter( 'aps_default_edit_capability' )
			->with( 'edit_post', 123 )
			->reply( 'aps_nonexistent_edit_cap' );

		\WP_Mock::userFunction( 'current_user_can' )
			->with( 'aps_nonexistent_edit_cap', 123 )
			->andReturn( false );

		$message = $this->builder->build_unarchive_notice( 1, array( 123 ) );

		$this->assertStringContainsString( 'restored from the Archive', $message );
		$this->assertStringNotContainsString( '<a href=', $message );
	}

	/**
	 * Bulk unarchive: the plural form fires and no edit anchor is appended
	 * (only the single-id branch builds one).
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_unarchive_notice
	 */
	public function test_build_unarchive_notice_bulk_omits_edit_link() {
		\WP_Mock::userFunction( '_n' )->andReturn( '5 posts restored from the Archive.' );
		\WP_Mock::userFunction( 'number_format_i18n' )->andReturn( '5' );

		$message = $this->builder->build_unarchive_notice( 5, array( 1, 2, 3, 4, 5 ) );

		$this->assertStringContainsString( 'posts restored from the Archive', $message );
		$this->assertStringNotContainsString( '<a href=', $message );
	}

	// -----------------------------------------------------------------------
	// build_notices() orchestration
	// -----------------------------------------------------------------------
	//
	// `build_notices( string $post_type )` reads the `archived`,
	// `unarchived`, `ids`, `aps_skipped` and reason-bucket query vars and assembles
	// the corresponding notice strings in order. Returns an empty array
	// when no counters are set. The render layer in `Notices::display_notices`
	// then concatenates and emits the array.

	/**
	 * No query vars set → empty notices array. Documents the no-op path.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_notices
	 */
	public function test_build_notices_returns_empty_array_when_no_counters_present() {
		\WP_Mock::userFunction( 'get_query_var' )->andReturn( false );

		$result = $this->builder->build_notices( 'post' );

		$this->assertSame( array(), $result );
	}

	/**
	 * `archived=1`, `ids=123` → exactly one notice in the array (the
	 * archive notice). No skip notice is added because every skip counter
	 * is absent.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_notices
	 */
	public function test_build_notices_returns_single_archive_notice_for_archived_query_var() {
		\WP_Mock::userFunction( 'get_query_var' )
			->with( 'archived', false )->andReturn( '1' );
		\WP_Mock::userFunction( 'get_query_var' )
			->with( 'unarchived', false )->andReturn( false );
		\WP_Mock::userFunction( 'get_query_var' )
			->with( 'aps_locked', false )->andReturn( false );
		\WP_Mock::userFunction( 'get_query_var' )
			->with( 'denied', false )->andReturn( false );
		\WP_Mock::userFunction( 'get_query_var' )
			->with( 'not_found', false )->andReturn( false );
		\WP_Mock::userFunction( 'get_query_var' )
			->with( 'wrong_status', false )->andReturn( false );
		\WP_Mock::userFunction( 'get_query_var' )
			->with( 'aps_skipped', false )->andReturn( false );
		\WP_Mock::userFunction( 'get_query_var' )
			->with( 'ids', false )->andReturn( '123' );

		$this->stubArchiveNoticeBoundary();

		$result = $this->builder->build_notices( 'post' );

		$this->assertCount( 1, $result );
		$this->assertStringContainsString( 'moved to the Archive', $result[0] );
		$this->assertStringContainsString( 'ids=123', $result[0] );
	}

	/**
	 * Answer `get_query_var()` from a name => value map; anything absent reads
	 * as `false`, the default the builder passes.
	 *
	 * @param array<string, mixed> $vars Query var values.
	 */
	private function stubQueryVars( array $vars ): void {
		\WP_Mock::userFunction( 'get_query_var' )
			->andReturnUsing( static fn( $name, $default ) => $vars[ $name ] ?? $default );
	}

	/**
	 * Stub the translation and list-joining boundary used by the skip notice.
	 * `wp_sprintf( '%l', … )` is joined with ", " so assertions read plainly,
	 * unless the caller supplies its own joiner.
	 *
	 * @param callable|null $join Receives the format and the list.
	 */
	private function stubSkipNoticeBoundary( ?callable $join = null ): void {
		\WP_Mock::userFunction( '_n' )->andReturnUsing(
			static function ( $singular, $plural, $count ) {
				return 1 === (int) $count ? $singular : $plural;
			}
		);
		\WP_Mock::userFunction( 'number_format_i18n' )
			->andReturnUsing( static fn( $n ) => (string) $n );
		\WP_Mock::userFunction( 'wp_sprintf' )
			->andReturnUsing( $join ?? static fn( $format, $list ) => implode( ', ', $list ) );
	}

	/**
	 * One reason: a single skip notice led by the total, then the reason.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_notices
	 */
	public function test_build_notices_renders_one_skip_notice_for_a_single_reason() {
		$this->stubQueryVars( array( 'aps_locked' => '1', 'aps_skipped' => '1' ) );
		$this->stubSkipNoticeBoundary();

		$this->assertSame(
			array( '1 post skipped: 1 is locked by another user.' ),
			$this->builder->build_notices( 'post' )
		);
	}

	/**
	 * Every reason together: still ONE notice, led by the `aps_skipped` total,
	 * with the breakdown in bucket order (locked, denied, not_found,
	 * wrong_status) no matter the order the query vars arrive in.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_notices
	 */
	public function test_build_notices_combines_every_reason_into_one_notice_in_bucket_order() {
		$this->stubQueryVars(
			array(
				'wrong_status' => '3',
				'not_found'    => '1',
				'denied'       => '2',
				'aps_locked'   => '1',
				'aps_skipped'  => '7',
			)
		);
		$this->stubSkipNoticeBoundary();

		$this->assertSame(
			array(
				'7 posts skipped: 1 is locked by another user, 2 you are not allowed to change, 1 no longer exists or is unsupported, 3 have an ineligible status.',
			),
			$this->builder->build_notices( 'post' )
		);
	}

	/**
	 * Zero-count reasons (a literal `0` or junk in the URL) never appear in
	 * the breakdown.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_notices
	 */
	public function test_build_notices_omits_zero_count_reasons() {
		$this->stubQueryVars(
			array(
				'aps_locked'  => '0',
				'denied'      => '2',
				'not_found'   => 'abc',
				'aps_skipped' => '2',
			)
		);
		$this->stubSkipNoticeBoundary();

		$this->assertSame(
			array( '2 posts skipped: 2 you are not allowed to change.' ),
			$this->builder->build_notices( 'post' )
		);
	}

	/**
	 * The breakdown goes through `wp_sprintf( '%l', … )` so a translation
	 * controls the list separators.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_notices
	 */
	public function test_build_notices_joins_the_breakdown_with_wp_sprintf_list_placeholder() {
		$this->stubQueryVars( array( 'aps_locked' => '1', 'denied' => '1', 'aps_skipped' => '2' ) );
		$calls = array();
		$this->stubSkipNoticeBoundary(
			static function ( $format, $list ) use ( &$calls ) {
				$calls[] = array( $format, $list );
				return 'JOINED';
			}
		);

		$this->assertSame(
			array( '2 posts skipped: JOINED.' ),
			$this->builder->build_notices( 'post' )
		);
		$this->assertSame(
			array( array( '%l', array( '1 is locked by another user', '1 you are not allowed to change' ) ) ),
			$calls
		);
	}

	/**
	 * A hand-edited URL with reasons but no (or a zero) `aps_skipped` total: the
	 * lead count is the sum of the reason buckets.
	 *
	 * @dataProvider missing_skipped_total_provider
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_notices
	 *
	 * @param array<string, string> $extra Extra query vars (the `aps_skipped` shapes).
	 */
	public function test_build_notices_leads_with_the_bucket_sum_when_skipped_is_absent_or_zero( array $extra ) {
		$this->stubQueryVars( array_merge( array( 'aps_locked' => '1', 'denied' => '2' ), $extra ) );
		$this->stubSkipNoticeBoundary();

		$this->assertSame(
			array( '3 posts skipped: 1 is locked by another user, 2 you are not allowed to change.' ),
			$this->builder->build_notices( 'post' )
		);
	}

	/**
	 * @return array<string, array{0: array<string, string>}>
	 */
	public function missing_skipped_total_provider(): array {
		return array(
			'aps_skipped absent' => array( array() ),
			'aps_skipped zero'   => array( array( 'aps_skipped' => '0' ) ),
		);
	}

	/**
	 * A positive `aps_skipped` total leads the notice even when it disagrees
	 * with the bucket sum (3 here).
	 *
	 * @dataProvider disagreeing_skipped_total_provider
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_notices
	 *
	 * @param string $total    The `aps_skipped` value.
	 * @param string $expected The rendered notice.
	 */
	public function test_build_notices_leads_with_the_skipped_total_over_the_bucket_sum( string $total, string $expected ) {
		$this->stubQueryVars(
			array(
				'aps_locked'  => '1',
				'denied'      => '2',
				'aps_skipped' => $total,
			)
		);
		$this->stubSkipNoticeBoundary();

		$this->assertSame( array( $expected ), $this->builder->build_notices( 'post' ) );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function disagreeing_skipped_total_provider(): array {
		return array(
			'smaller than the sum' => array( '1', '1 post skipped: 1 is locked by another user, 2 you are not allowed to change.' ),
			'larger than the sum'  => array( '5', '5 posts skipped: 1 is locked by another user, 2 you are not allowed to change.' ),
		);
	}

	/**
	 * Every count in the skip notice goes through `number_format_i18n()`: the
	 * lead (with and without a breakdown) and each reason.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_skipped_notice
	 */
	public function test_build_skipped_notice_formats_every_count_for_the_locale() {
		\WP_Mock::userFunction( '_n' )->andReturnUsing(
			static fn( $singular, $plural, $count ) => 1 === (int) $count ? $singular : $plural
		);
		\WP_Mock::userFunction( 'number_format_i18n' )
			->andReturnUsing( static fn( $n ) => "#{$n}" );
		\WP_Mock::userFunction( 'wp_sprintf' )
			->andReturnUsing( static fn( $format, $list ) => implode( ', ', $list ) );

		$this->assertSame(
			'#5 posts skipped: #2 are locked by another user.',
			$this->builder->build_skipped_notice( 5, array( 'aps_locked' => 2 ) )
		);
		$this->assertSame( '#5 posts skipped.', $this->builder->build_skipped_notice( 5, array() ) );
	}

	/**
	 * `aps_skipped` present and no reason buckets: the lead renders alone.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_notices
	 */
	public function test_build_notices_renders_the_lead_alone_when_skipped_has_no_buckets() {
		$this->stubQueryVars( array( 'aps_skipped' => '4' ) );
		$this->stubSkipNoticeBoundary();
		\WP_Mock::userFunction( 'wp_sprintf' )->never();

		$this->assertSame(
			array( '4 posts skipped.' ),
			$this->builder->build_notices( 'post' )
		);
	}

	/**
	 * Core's Bulk Edit redirect (`updated`, `skipped`, `locked`) is core's own
	 * vocabulary: the plugin renders nothing for it.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_notices
	 */
	public function test_build_notices_ignores_cores_bulk_edit_args() {
		$this->stubQueryVars(
			array(
				'updated' => '0',
				'skipped' => '2',
				'locked'  => '1',
			)
		);
		$this->stubSkipNoticeBoundary();

		$this->assertSame( array(), $this->builder->build_notices( 'post' ) );
	}

	/**
	 * Junk counters (non-numeric, negative, array) produce no skip notice and
	 * no error.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_notices
	 */
	public function test_build_notices_ignores_unusable_skip_counters() {
		$this->stubQueryVars(
			array(
				'aps_skipped' => 'lots',
				'aps_locked'  => '-3',
				'denied'      => array(),
			)
		);
		$this->stubSkipNoticeBoundary();

		$this->assertSame( array(), $this->builder->build_notices( 'post' ) );
	}

	/**
	 * A reason name that is not a skip bucket contributes no fragment, so the
	 * lead renders alone rather than with an empty breakdown.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_skipped_notice
	 */
	public function test_build_skipped_notice_ignores_unknown_reasons() {
		$this->stubSkipNoticeBoundary();

		$this->assertSame(
			'2 posts skipped.',
			$this->builder->build_skipped_notice( 2, array( 'bogus' => 2 ) )
		);
	}

	/**
	 * Singular forms: one skipped post with one reason.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_skipped_notice
	 */
	public function test_build_skipped_notice_uses_singular_forms_for_a_count_of_one() {
		$this->stubSkipNoticeBoundary();

		$this->assertSame(
			'1 post skipped: 1 no longer exists or is unsupported.',
			$this->builder->build_skipped_notice( 1, array( 'not_found' => 1 ) )
		);
	}

	/**
	 * Archived + unarchived + skips → three notices in the documented order,
	 * the skip notice last, led by the bucket sum when no total is present.
	 * `Notices::render_notices` joins them with a single space and the user
	 * reads them top-to-bottom.
	 *
	 * @covers ArchivedPostStatus\Admin\NoticeBuilder::build_notices
	 */
	public function test_build_notices_returns_archived_unarchived_and_one_skip_notice() {
		$this->stubQueryVars(
			array(
				'archived'   => '2',
				'unarchived' => '1',
				'aps_locked' => '3',
				'ids'        => '10,20',
			)
		);
		$this->stubArchiveNoticeBoundary();
		\WP_Mock::userFunction( 'wp_sprintf' )
			->andReturnUsing( static fn( $format, $list ) => implode( ', ', $list ) );

		$result = $this->builder->build_notices( 'post' );

		$this->assertCount( 3, $result );
		$this->assertStringContainsString( 'moved to the Archive', $result[0] );
		$this->assertStringContainsString( 'restored from the Archive', $result[1] );
		$this->assertSame( '3 posts skipped: 3 are locked by another user.', $result[2] );
	}
}
