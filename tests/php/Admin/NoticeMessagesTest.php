<?php
/**
 * Tests for the messages Notices builds from the redirect's query args.
 *
 * Rendering, screen detection and hooks are covered in NoticesTest.
 *
 * @since 0.4.0
 * @package ArchivedPostStatus
 * @covers ArchivedPostStatus\Admin\Notices
 */

use ArchivedPostStatus\Admin\Notices;

/**
 * @since 0.4.0
 * @covers ArchivedPostStatus\Admin\Notices::display_notices
 */
class NoticeMessagesTest extends TestCase {

	public function set_up() {
		parent::set_up();

		\WP_Mock::userFunction( 'get_current_screen' )->andReturn( (object) array( 'base' => 'edit' ) );
		\WP_Mock::userFunction( 'admin_url' )
			->andReturnUsing( static fn( $path ) => 'http://example.com/wp-admin/' . $path );
		\WP_Mock::userFunction( 'wp_nonce_url' )->andReturnUsing( static fn( $url ) => $url . '&_wpnonce=test' );
		\WP_Mock::userFunction( 'esc_url' )->andReturnUsing( static fn( $url ) => (string) $url );

		$GLOBALS['post_type'] = 'post';
	}

	public function tear_down() {
		unset( $GLOBALS['post_type'] );
		parent::tear_down();
	}

	/** The message passed to wp_admin_notice(), or null if there was none. */
	private function rendered_message(): ?string {
		$message = null;
		\WP_Mock::userFunction( 'wp_admin_notice' )->andReturnUsing(
			static function ( $text ) use ( &$message ) {
				$message = $text;
			}
		);

		( new Notices() )->display_notices();

		return $message;
	}

	private function stubQueryVars( array $vars ): void {
		\WP_Mock::userFunction( 'get_query_var' )
			->andReturnUsing( static fn( $name, $default ) => $vars[ $name ] ?? $default );
	}

	/** `wp_sprintf( '%l' )` joins with ", " unless the caller supplies a joiner. */
	private function stubFormatting( ?callable $join = null, ?callable $format = null ): void {
		\WP_Mock::userFunction( '_n' )->andReturnUsing(
			static function ( $singular, $plural, $count ) {
				return 1 === (int) $count ? $singular : $plural;
			}
		);
		\WP_Mock::userFunction( 'number_format_i18n' )
			->andReturnUsing( $format ?? static fn( $n ) => (string) $n );
		\WP_Mock::userFunction( 'wp_sprintf' )
			->andReturnUsing( $join ?? static fn( $format, $list ) => implode( ', ', $list ) );
	}

	public function test_no_query_args_render_nothing() {
		$this->stubQueryVars( array() );

		$this->assertNull( $this->rendered_message() );
	}

	// -----------------------------------------------------------------------
	// Archived
	// -----------------------------------------------------------------------

	/**
	 * The undo link carries every ID, whichever shape the query var takes.
	 *
	 * @dataProvider provide_ids
	 */
	public function test_archive_notice_links_undo_to_the_archived_ids( $ids, string $expected ) {
		$this->stubQueryVars( array( 'archived' => '3', 'ids' => $ids ) );
		$this->stubFormatting();

		$message = $this->rendered_message();

		$this->assertStringStartsWith( '3 posts moved to the Archive. <a href=', $message );
		$this->assertStringContainsString( "ids={$expected}&", $message );
		$this->assertStringContainsString( 'action=unarchive', $message );
		$this->assertStringContainsString( 'doaction=undo', $message );
		$this->assertStringContainsString( '_wpnonce=test', $message );
	}

	public static function provide_ids(): array {
		return array(
			'csv string'               => array( '1,2,3', '1,2,3' ),
			'int array'                => array( array( 1, 2, 3 ), '1,2,3' ),
			'array holding csv string' => array( array( '1,2,3' ), '1,2,3' ),
			'non-numeric id dropped'   => array( '1,abc,3', '1,3' ),
		);
	}

	/**
	 * @dataProvider provide_empty_ids
	 */
	public function test_archive_notice_has_no_undo_link_without_ids( $ids ) {
		$this->stubQueryVars( array( 'archived' => '1', 'ids' => $ids ) );
		$this->stubFormatting();

		$this->assertSame( '1 post moved to the Archive.', $this->rendered_message() );
	}

	public static function provide_empty_ids(): array {
		return array(
			'unset'       => array( false ),
			'empty'       => array( '' ),
			'non-numeric' => array( 'abc' ),
		);
	}

	// -----------------------------------------------------------------------
	// Unarchived
	// -----------------------------------------------------------------------

	public function test_unarchive_notice_links_to_the_restored_post() {
		$this->stubQueryVars( array( 'unarchived' => '1', 'ids' => '123' ) );
		$this->stubFormatting();
		\WP_Mock::userFunction( 'current_user_can' )->with( 'edit_post', 123 )->andReturn( true );
		\WP_Mock::userFunction( 'get_post_type' )->with( 123 )->andReturn( 'post' );
		\WP_Mock::userFunction( 'get_post_type_object' )->with( 'post' )
			->andReturn( (object) array( 'labels' => (object) array( 'edit_item' => 'Edit Post' ) ) );
		\WP_Mock::userFunction( 'get_edit_post_link' )->with( 123 )
			->andReturn( 'http://example.com/wp-admin/post.php?post=123&action=edit' );

		$message = $this->rendered_message();

		$this->assertStringStartsWith( '1 post restored from the Archive. <a href=', $message );
		$this->assertStringContainsString( 'post=123', $message );
		$this->assertStringContainsString( 'Edit Post', $message );
	}

	public function test_unarchive_notice_has_no_edit_link_when_the_user_cannot_edit() {
		$this->stubQueryVars( array( 'unarchived' => '1', 'ids' => '123' ) );
		$this->stubFormatting();
		\WP_Mock::userFunction( 'current_user_can' )->with( 'edit_post', 123 )->andReturn( false );

		$this->assertSame( '1 post restored from the Archive.', $this->rendered_message() );
	}

	public function test_unarchive_notice_edit_link_respects_the_capability_filter() {
		$this->stubQueryVars( array( 'unarchived' => '1', 'ids' => '123' ) );
		$this->stubFormatting();
		\WP_Mock::onFilter( 'aps_default_edit_capability' )->with( 'edit_post', 123 )->reply( 'aps_nonexistent_edit_cap' );
		\WP_Mock::userFunction( 'current_user_can' )->once()->with( 'aps_nonexistent_edit_cap', 123 )->andReturn( false );

		$this->assertSame( '1 post restored from the Archive.', $this->rendered_message() );
	}

	public function test_unarchive_notice_has_no_edit_link_for_several_posts() {
		$this->stubQueryVars( array( 'unarchived' => '2', 'ids' => '1,2' ) );
		$this->stubFormatting();

		$this->assertSame( '2 posts restored from the Archive.', $this->rendered_message() );
	}

	// -----------------------------------------------------------------------
	// Skipped
	// -----------------------------------------------------------------------

	public function test_renders_one_skip_notice_for_a_single_reason() {
		$this->stubQueryVars( array( 'aps_locked' => '1', 'aps_skipped' => '1' ) );
		$this->stubFormatting();

		$this->assertSame( '1 post skipped: 1 is locked by another user.', $this->rendered_message() );
	}

	public function test_combines_every_reason_into_one_notice_in_bucket_order() {
		$this->stubQueryVars(
			array(
				'wrong_status' => '3',
				'not_found'    => '1',
				'denied'       => '2',
				'aps_locked'   => '1',
				'aps_skipped'  => '7',
			)
		);
		$this->stubFormatting();

		$this->assertSame(
			'7 posts skipped: 1 is locked by another user, 2 you are not allowed to change, 1 no longer exists or is unsupported, 3 have an ineligible status.',
			$this->rendered_message()
		);
	}

	public function test_omits_zero_count_reasons() {
		$this->stubQueryVars(
			array(
				'aps_locked'  => '0',
				'denied'      => '2',
				'not_found'   => 'abc',
				'aps_skipped' => '2',
			)
		);
		$this->stubFormatting();

		$this->assertSame( '2 posts skipped: 2 you are not allowed to change.', $this->rendered_message() );
	}

	public function test_joins_the_breakdown_with_wp_sprintf_list_placeholder() {
		$this->stubQueryVars( array( 'aps_locked' => '1', 'denied' => '1', 'aps_skipped' => '2' ) );
		$calls = array();
		$this->stubFormatting(
			static function ( $format, $list ) use ( &$calls ) {
				$calls[] = array( $format, $list );
				return 'JOINED';
			}
		);

		$this->assertSame( '2 posts skipped: JOINED.', $this->rendered_message() );
		$this->assertSame(
			array( array( '%l', array( '1 is locked by another user', '1 you are not allowed to change' ) ) ),
			$calls
		);
	}

	/**
	 * A hand-edited URL can carry reasons without a total.
	 *
	 * @dataProvider missing_skipped_total_provider
	 */
	public function test_leads_with_the_bucket_sum_when_skipped_is_absent_or_zero( array $extra ) {
		$this->stubQueryVars( array_merge( array( 'aps_locked' => '1', 'denied' => '2' ), $extra ) );
		$this->stubFormatting();

		$this->assertSame( '3 posts skipped: 1 is locked by another user, 2 you are not allowed to change.', $this->rendered_message() );
	}

	public function missing_skipped_total_provider(): array {
		return array(
			'aps_skipped absent' => array( array() ),
			'aps_skipped zero'   => array( array( 'aps_skipped' => '0' ) ),
		);
	}

	/**
	 * @dataProvider disagreeing_skipped_total_provider
	 */
	public function test_leads_with_the_skipped_total_over_the_bucket_sum( string $total, string $expected ) {
		$this->stubQueryVars(
			array(
				'aps_locked'  => '1',
				'denied'      => '2',
				'aps_skipped' => $total,
			)
		);
		$this->stubFormatting();

		$this->assertSame( $expected, $this->rendered_message() );
	}

	public function disagreeing_skipped_total_provider(): array {
		return array(
			'smaller than the sum' => array( '1', '1 post skipped: 1 is locked by another user, 2 you are not allowed to change.' ),
			'larger than the sum'  => array( '5', '5 posts skipped: 1 is locked by another user, 2 you are not allowed to change.' ),
		);
	}

	public function test_skip_notice_formats_every_count_for_the_locale() {
		$this->stubQueryVars( array( 'aps_skipped' => '5', 'aps_locked' => '2' ) );
		$this->stubFormatting( null, static fn( $n ) => "#{$n}" );

		$this->assertSame( '#5 posts skipped: #2 are locked by another user.', $this->rendered_message() );
	}

	public function test_renders_the_lead_alone_when_skipped_has_no_buckets() {
		$this->stubQueryVars( array( 'aps_skipped' => '4' ) );
		$this->stubFormatting();
		\WP_Mock::userFunction( 'wp_sprintf' )->never();

		$this->assertSame( '4 posts skipped.', $this->rendered_message() );
	}

	/**
	 * Core's Bulk Edit writes the bare `skipped` and `locked` args.
	 */
	public function test_ignores_cores_bulk_edit_args() {
		$this->stubQueryVars(
			array(
				'updated' => '0',
				'skipped' => '2',
				'locked'  => '1',
			)
		);
		$this->stubFormatting();

		$this->assertNull( $this->rendered_message() );
	}

	public function test_ignores_unusable_skip_counters() {
		$this->stubQueryVars(
			array(
				'aps_skipped' => 'lots',
				'aps_locked'  => '-3',
				'denied'      => array(),
			)
		);
		$this->stubFormatting();

		$this->assertNull( $this->rendered_message() );
	}

	public function test_skip_notice_uses_singular_forms_for_a_count_of_one() {
		$this->stubQueryVars( array( 'aps_skipped' => '1', 'not_found' => '1' ) );
		$this->stubFormatting();

		$this->assertSame( '1 post skipped: 1 no longer exists or is unsupported.', $this->rendered_message() );
	}

	public function test_archived_unarchived_and_skip_notices_share_one_message() {
		$this->stubQueryVars(
			array(
				'archived'   => '2',
				'unarchived' => '1',
				'aps_locked' => '3',
				'ids'        => '10,20',
			)
		);
		$this->stubFormatting();

		$this->assertMatchesRegularExpression(
			'/^2 posts moved to the Archive\..* 1 post restored from the Archive\. 3 posts skipped: 3 are locked by another user\.$/',
			$this->rendered_message()
		);
	}
}
