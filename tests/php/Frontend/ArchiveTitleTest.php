<?php
/**
 * ArchivedTitle Tests
 *
 * Focus on testing title modification behavior rather than implementation.
 * Tests the actual output and filter integration.
 *
 * @since 0.4.0
 * @package ArchivedPostStatus
 * @covers ArchivedPostStatus\Frontend\ArchiveTitle
 */

/**
 * Archived Title test case
 *
 * @since 0.4.0
 * @covers ArchivedPostStatus\Frontend\ArchiveTitle
 */
class ArchiveTitleTest extends TestCase {

	/**
	 * The feature instance being tested.
	 *
	 * @var ArchivedPostStatus\Frontend\ArchiveTitle
	 */
	private $feature;

	/**
	 * Set up the test.
	 *
	 * @since 0.4.0
	 */
	public function set_up() {
		parent::set_up();
		$this->feature = new ArchivedPostStatus\Frontend\ArchiveTitle();

		// Delegates to the real accessor instead of a fixed string so a
		// test can inject an alternate label via the
		// `aps_archived_label_string` filter and exercise
		// ArchiveLabel::value()'s own behavior end to end -- see
		// test_filter_title_escapes_ampersand_label_exactly_once(). Every
		// other test in this file still observes the plain translated
		// default ('Archived'): __() and apply_filters() both fall back to
		// WP_Mock's identity passthrough when nothing overrides them, so
		// this is behaviorally identical to the previous fixed stub for
		// every test that doesn't register its own filter reply.
		\WP_Mock::userFunction( 'aps_archived_label_string' )
			->andReturnUsing( static function () {
				return \ArchivedPostStatus\Status\ArchiveLabel::value();
			} );

		// Mock current post ID retrieval
		\WP_Mock::userFunction( 'get_the_ID' )
			->andReturn( 123 );
	}

	/**
	 * ArchiveTitle::hooks() returns a single descriptor binding `the_title`
	 * as a filter to filter_title(), at priority 10 with two accepted
	 * arguments. The priority is load-bearing — moving it earlier would
	 * clash with WordPress core filters that prefix `Private:` and
	 * `Protected:` to the title.
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::hooks
	 */
	public function test_register_hooks_adds_title_filter_at_priority_ten() {
		// Act
		$hooks = $this->feature->hooks();

		// Assert
		$this->assertCount( 1, $hooks );
		$this->assertEquals( 'the_title', $hooks[0]->hook );
		$this->assertEquals( 'filter', $hooks[0]->type );
		$this->assertSame( array( $this->feature, 'filter_title' ), $hooks[0]->callback );
		$this->assertEquals( 10, $hooks[0]->priority );
		$this->assertEquals( 2, $hooks[0]->accepted_args );
	}

	/**
	 * Test that archived posts get a label prefix by default
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::filter_title
	 */
	public function test_adds_label_prefix_to_archived_posts() {
		// Arrange
		$post = $this->createMockPost([
			'post_status' => 'archive'
		]);

		// Mock post object retrieval
		\WP_Mock::userFunction( 'get_post' )
			->with( 123 )
			->andReturn( $post );

		// Mock admin context check for frontend display
		\WP_Mock::userFunction( 'is_admin' )
			->andReturn( false );

		// Mock filter for customizing archived label text
		\WP_Mock::onFilter( 'aps_title_label' )
			->with( 'Archived', 123, 'Test Post' )
			->reply( 'Archived' );

		// Mock filter for label positioning (before/after title)
		\WP_Mock::onFilter( 'aps_title_label_before' )
			->with( true, 123 )
			->reply( true );

		// Mock filter for title separator customization
		\WP_Mock::onFilter( 'aps_title_separator' )
			->with( ': ', 123 )
			->reply( ': ' );

		// Act
		$result = $this->feature->filter_title( 'Test Post', 123 );

		// Assert
		$this->assertEquals( 'Archived: Test Post', $result );
	}

	/**
	 * filter_title() passes the label and the separator through wp_kses_post()
	 * and builds the title from its return value, not the raw inputs. A label
	 * may carry post-safe markup, such as a `<span>` to style it. The mock is
	 * pinned per argument and returns a distinguishable marker instead of a
	 * passthrough, so a change that discards the sanitized value produces a
	 * title without the markers and fails this assertion.
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::filter_title
	 */
	public function test_adds_label_prefix_sanitizes_label_and_separator_as_post_html() {
		// Arrange
		$post = $this->createMockPost([
			'post_status' => 'archive'
		]);

		\WP_Mock::userFunction( 'get_post' )
			->with( 123 )
			->andReturn( $post );

		\WP_Mock::userFunction( 'is_admin' )
			->andReturn( false );

		\WP_Mock::onFilter( 'aps_title_label' )
			->with( 'Archived', 123, 'Test Post' )
			->reply( 'Archived' );

		\WP_Mock::onFilter( 'aps_title_label_before' )
			->with( true, 123 )
			->reply( true );

		\WP_Mock::onFilter( 'aps_title_separator' )
			->with( ': ', 123 )
			->reply( ': ' );

		// Each expectation is pinned to one of the two real inputs, so
		// together they also pin the call count to exactly two: an
		// unexpected argument (or a third call) is unmatched and fails.
		\WP_Mock::userFunction( 'wp_kses_post' )
			->once()
			->with( 'Archived' )
			->andReturnUsing( static fn( $value ) => "[[{$value}]]" );

		\WP_Mock::userFunction( 'wp_kses_post' )
			->once()
			->with( ': ' )
			->andReturnUsing( static fn( $value ) => "[[{$value}]]" );

		// Act
		$result = $this->feature->filter_title( 'Test Post', 123 );

		// Assert - the marked (sanitized) values must flow into the output,
		// not the raw label/separator.
		$this->assertEquals( '[[Archived]][[: ]]Test Post', $result );
	}

	/**
	 * Test leaves non-archived posts unchanged
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::filter_title
	 */
	public function test_leaves_non_archived_posts_unchanged() {
		// Arrange
		$post = $this->createMockPost([
			'post_status' => 'publish'
		]);

		\WP_Mock::userFunction( 'get_post' )->with( 123 )->andReturn( $post );
		\WP_Mock::userFunction( 'is_admin' )->andReturn( false );

		// Act
		$result = $this->feature->filter_title( 'Test Post', 123 );

		// Assert
		$this->assertEquals( 'Test Post', $result );
	}

	/**
	 * Test skips modification in admin context
	 *
	 * Performance: is_admin() is checked before any post resolution, since
	 * this filter runs on every the_title() call on a page — get_post()
	 * must never be reached in admin context.
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::filter_title
	 */
	public function test_skips_modification_in_admin_context() {
		// Arrange
		\WP_Mock::userFunction( 'is_admin' )->andReturn( true ); // Admin context
		\WP_Mock::userFunction( 'get_post' )->never();

		// Act
		$result = $this->feature->filter_title( 'Test Post', 123 );

		// Assert
		$this->assertEquals( 'Test Post', $result );
	}

	/**
	 * Test custom label through filter
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::filter_title
	 */
	public function test_custom_label_through_filter() {
		// Arrange
		$post = $this->createMockPost([
			'post_status' => 'archive'
		]);

		\WP_Mock::userFunction( 'get_post' )->andReturn( $post );
		\WP_Mock::userFunction( 'is_admin' )->andReturn( false );

		\WP_Mock::onFilter( 'aps_title_label' )
			->with( 'Archived', 123, 'Test Post' )
			->reply( 'Old Content' );

		\WP_Mock::onFilter( 'aps_title_label_before' )
			->with( true, 123 )
			->reply( true );

		\WP_Mock::onFilter( 'aps_title_separator' )
			->with( ': ', 123 )
			->reply( ': ' );

		// Act
		$result = $this->feature->filter_title( 'Test Post', 123 );

		// Assert
		$this->assertEquals( 'Old Content: Test Post', $result );
	}

	/**
	 * Test disable label through filter
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::filter_title
	 */
	public function test_disable_label_through_filter() {
		// Arrange
		$post = $this->createMockPost([
			'post_status' => 'archive'
		]);

		\WP_Mock::userFunction( 'get_post' )->andReturn( $post );
		\WP_Mock::userFunction( 'is_admin' )->andReturn( false );

		\WP_Mock::onFilter( 'aps_title_label' )
			->with( 'Archived', 123, 'Test Post' )
			->reply( '' ); // Empty label disables modification

		// Act
		$result = $this->feature->filter_title( 'Test Post', 123 );

		// Assert
		$this->assertEquals( 'Test Post', $result );
	}

	/**
	 * Test label after title
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::filter_title
	 */
	public function test_label_after_title() {
		// Arrange
		$post = $this->createMockPost([
			'post_status' => 'archive'
		]);

		\WP_Mock::userFunction( 'get_post' )->andReturn( $post );
		\WP_Mock::userFunction( 'is_admin' )->andReturn( false );

		\WP_Mock::onFilter( 'aps_title_label' )
			->with( 'Archived', 123, 'Test Post' )
			->reply( 'Archived' );

		\WP_Mock::onFilter( 'aps_title_label_before' )
			->with( true, 123 )
			->reply( false ); // Label after title

		\WP_Mock::onFilter( 'aps_title_separator' )
			->with( ' - ', 123 )
			->reply( ' - ' );

		// Act
		$result = $this->feature->filter_title( 'Test Post', 123 );

		// Assert
		$this->assertEquals( 'Test Post - Archived', $result );
	}

	/**
	 * Test uses get_the_id when post_id not provided
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::filter_title
	 */
	public function test_uses_get_the_id_when_post_id_not_provided() {
		// Arrange
		$post = $this->createMockPost([
			'post_status' => 'archive'
		]);

		\WP_Mock::userFunction( 'get_post' )->with( 123 )->andReturn( $post );
		\WP_Mock::userFunction( 'is_admin' )->andReturn( false );

		\WP_Mock::onFilter( 'aps_title_label' )
			->with( 'Archived', 123, 'Test Post' )
			->reply( 'Archived' );
		\WP_Mock::onFilter( 'aps_title_label_before' )
			->with( true, 123 )
			->reply( true );
		\WP_Mock::onFilter( 'aps_title_separator' )
			->with( ': ', 123 )
			->reply( ': ' );

		// Act - call without post_id parameter
		$result = $this->feature->filter_title( 'Test Post' );

		// Assert
		$this->assertEquals( 'Archived: Test Post', $result );
	}

	/**
	 * Test handles null post gracefully
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::filter_title
	 */
	public function test_handles_null_post_gracefully() {
		// Arrange
		\WP_Mock::userFunction( 'get_post' )->with( 123 )->andReturn( null );
		\WP_Mock::userFunction( 'is_admin' )->andReturn( false );

		// Act
		$result = $this->feature->filter_title( 'Test Post', 123 );

		// Assert - should return unchanged title when post is null
		$this->assertEquals( 'Test Post', $result );
	}

	/**
	 * Test custom separator functionality
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::filter_title
	 */
	public function test_custom_separator() {
		// Arrange
		$post = $this->createMockPost([
			'post_status' => 'archive'
		]);

		\WP_Mock::userFunction( 'get_post' )->with( 123 )->andReturn( $post );
		\WP_Mock::userFunction( 'is_admin' )->andReturn( false );

		\WP_Mock::onFilter( 'aps_title_label' )->with( 'Archived', 123, 'Test Post' )->reply( 'Archived' );
		\WP_Mock::onFilter( 'aps_title_label_before' )->with( true, 123 )->reply( true );
		\WP_Mock::onFilter( 'aps_title_separator' )->with( ': ', 123 )->reply( ' | ' );

		// Act
		$result = $this->feature->filter_title( 'Test Post', 123 );

		// Assert
		$this->assertEquals( 'Archived | Test Post', $result );
	}

	/**
	 * Test empty label handling
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::filter_title
	 */
	public function test_empty_label_handling() {
		// Arrange
		$post = $this->createMockPost([
			'post_status' => 'archive'
		]);

		\WP_Mock::userFunction( 'get_post' )->with( 123 )->andReturn( $post );
		\WP_Mock::userFunction( 'is_admin' )->andReturn( false );

		\WP_Mock::onFilter( 'aps_title_label' )->with( 'Archived', 123, 'Test Post' )->reply( '' );
		\WP_Mock::onFilter( 'aps_title_label_before' )->with( true, 123 )->reply( true );
		\WP_Mock::onFilter( 'aps_title_separator' )->with( ': ', 123 )->reply( ': ' );

		// Act
		$result = $this->feature->filter_title( 'Test Post', 123 );

		// Assert - should return unchanged title when label is empty
		$this->assertEquals( 'Test Post', $result );
	}

	/**
	 * Test special characters in title and label
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::filter_title
	 */
	public function test_special_characters_handling() {
		// Arrange
		$post = $this->createMockPost([
			'post_status' => 'archive'
		]);

		\WP_Mock::userFunction( 'get_post' )->with( 123 )->andReturn( $post );
		\WP_Mock::userFunction( 'is_admin' )->andReturn( false );

		\WP_Mock::onFilter( 'aps_title_label' )->with( 'Archived', 123, 'Tëst Pöst & Special Chars' )->reply( 'Archivé' );
		\WP_Mock::onFilter( 'aps_title_label_before' )->with( true, 123 )->reply( true );
		\WP_Mock::onFilter( 'aps_title_separator' )->with( ': ', 123 )->reply( ': ' );

		// Act
		$result = $this->feature->filter_title( 'Tëst Pöst & Special Chars', 123 );

		// Assert
		$this->assertEquals( 'Archivé: Tëst Pöst & Special Chars', $result );
	}

	/**
	 * Regression: a label containing an ampersand, supplied via a
	 * site's `aps_archived_label_string` filter callback, must appear in
	 * the rendered title escaped exactly once. Before the fix,
	 * ArchiveLabel::value() escaped the filtered label with esc_attr() and
	 * this method escaped it again,
	 * turning `&` into `&amp;amp;` instead of `&amp;`.
	 *
	 * Real esc_attr() (htmlspecialchars) and wp_kses_post()'s entity handling
	 * (a bare ampersand is encoded, an existing entity is kept) stand in for
	 * WP_Mock's inert passthrough defaults so a double-escape is observable in the
	 * final string. set_up() wires aps_archived_label_string() through to
	 * the real ArchiveLabel::value() so this test exercises the actual
	 * accessor -- a stubbed-away label would hide the bug entirely.
	 *
	 * @covers ArchivedPostStatus\Frontend\ArchiveTitle::filter_title
	 * @covers ArchivedPostStatus\Status\ArchiveLabel::value
	 */
	public function test_filter_title_escapes_ampersand_label_exactly_once() {
		// Arrange
		$post = $this->createMockPost([
			'post_status' => 'archive'
		]);

		\WP_Mock::userFunction( 'get_post' )
			->with( 123 )
			->andReturn( $post );

		\WP_Mock::userFunction( 'is_admin' )
			->andReturn( false );

		$real_escape = static fn( $value ) => htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );

		\WP_Mock::userFunction( 'esc_attr' )->andReturnUsing( $real_escape );
		\WP_Mock::userFunction( 'wp_kses_post' )->andReturnUsing(
			static fn( $value ) => preg_replace( '/&(?!#?\w+;)/', '&amp;', (string) $value )
		);

		// A site filter replaces the translated default with a label
		// containing an ampersand -- exactly the scenario from the bug
		// report.
		\WP_Mock::onFilter( 'aps_archived_label_string' )
			->with( 'Archived' )
			->reply( 'Archived & Retired' );

		// Act
		$result = $this->feature->filter_title( 'Test Post', 123 );

		// Assert - escaped exactly once: '&' becomes '&amp;', not '&amp;amp;'.
		$this->assertSame( 'Archived &amp; Retired: Test Post', $result );
	}
}
