<?php
/**
 * Frontend\AccessGuard Tests
 *
 * @since 0.4.0
 * @package ArchivedPostStatus
 * @covers ArchivedPostStatus\Frontend\AccessGuard
 *
 * Covers:
 *   - is_singular() === false short-circuits the guard
 *   - non-archive singular posts are left untouched
 *   - archived singular posts get a hard 404 when the viewer lacks capability
 *   - archived singular posts pass through when the viewer has capability
 */

/**
 * AccessGuard test case.
 *
 * @since 0.4.0
 * @covers ArchivedPostStatus\Frontend\AccessGuard
 */
class AccessGuardTest extends TestCase {

	/**
	 * @var ArchivedPostStatus\Frontend\AccessGuard
	 */
	protected $guard;

	/**
	 * @since 0.4.0
	 */
	public function set_up() {
		parent::set_up();
		$this->guard = new ArchivedPostStatus\Frontend\AccessGuard();
	}

	/**
	 * Reset the global $wp_query after each test so state doesn't leak
	 * across the suite.
	 */
	public function tear_down() {
		unset( $GLOBALS['wp_query'] );
		parent::tear_down();
	}

	/**
	 * hooks() returns the template_redirect action, then the list,
	 * count and `read_post` filters.
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::hooks
	 */
	public function test_hooks_returns_the_four_descriptors() {
		$hooks = $this->guard->hooks();

		$this->assertCount( 4, $hooks );
		$this->assertInstanceOf( ArchivedPostStatus\Hooks\HookDescriptor::class, $hooks[0] );
		$this->assertTrue( $hooks[0]->is_action() );
		$this->assertSame( 'template_redirect', $hooks[0]->hook );
		$this->assertSame( array( $this->guard, 'enforce_access' ), $hooks[0]->callback );
		$this->assertSame( 10, $hooks[0]->priority );
		$this->assertSame( 1, $hooks[0]->accepted_args );

		$this->assertSame( 'posts_where', $hooks[1]->hook );
		$this->assertSame( array( $this->guard, 'limit_lists_to_own' ), $hooks[1]->callback );
		$this->assertSame( 2, $hooks[1]->accepted_args );

		$this->assertSame( 'wp_count_posts', $hooks[2]->hook );
		$this->assertSame( array( $this->guard, 'count_own_archived' ), $hooks[2]->callback );
		$this->assertSame( 3, $hooks[2]->accepted_args );

		$this->assertSame( 'map_meta_cap', $hooks[3]->hook );
		$this->assertSame( array( $this->guard, 'require_view_capability' ), $hooks[3]->callback );
		$this->assertSame( 4, $hooks[3]->accepted_args );
	}

	/**
	 * On non-singular views (archive pages, home, search) the guard must
	 * return immediately — it never touches get_queried_object() or the
	 * 404 stack.
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::enforce_access
	 */
	public function test_enforce_access_short_circuits_on_non_singular() {
		\WP_Mock::userFunction( 'is_singular' )->andReturn( false );

		// None of the downstream calls may fire on the early-return path.
		\WP_Mock::userFunction( 'get_queried_object' )->never();
		\WP_Mock::userFunction( 'status_header' )->never();
		\WP_Mock::userFunction( 'nocache_headers' )->never();

		$this->guard->enforce_access();

		$this->addToAssertionCount( 1 );
	}

	/**
	 * Singular posts whose status is not 'archive' pass through unchanged —
	 * the guard only intervenes on archived content.
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::enforce_access
	 */
	public function test_enforce_access_passes_through_non_archive_post() {
		$post              = new WP_Post();
		$post->ID          = 7;
		$post->post_status = 'publish';

		\WP_Mock::userFunction( 'is_singular' )->andReturn( true );
		\WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );

		// No 404 sequence on a published singular.
		\WP_Mock::userFunction( 'status_header' )->never();
		\WP_Mock::userFunction( 'nocache_headers' )->never();

		$this->guard->enforce_access();

		$this->addToAssertionCount( 1 );
	}

	/**
	 * Archived singular post + viewer lacks the read capability — full 404
	 * sequence: set_404() on the global query, status_header(404), and
	 * nocache_headers().
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::enforce_access
	 */
	public function test_enforce_access_sets_404_when_capability_denied() {
		$post              = new WP_Post();
		$post->ID          = 7;
		$post->post_status = 'archive';
		$post->post_type   = 'post';
		$post->post_author = 9;

		\WP_Mock::userFunction( 'is_singular' )->andReturn( true );
		\WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );

		// Real view chain (no facade stub): the filtered read capability is
		// denied, and the visitor (user 3) does not own author-9's post, so
		// the ownership fallback denies too.
		$this->stubStatusObject( false );

		\WP_Mock::userFunction( 'current_user_can' )
			->with( 'read_private_posts', 7 )
			->andReturn( false );
		\WP_Mock::userFunction( 'get_post' )->with( 7 )->andReturn( $post );
		\WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 3 );

		$wp_query = \Mockery::mock( 'WP_Query' );
		$wp_query->shouldReceive( 'set_404' )->once();
		$GLOBALS['wp_query'] = $wp_query;

		\WP_Mock::userFunction( 'status_header' )
			->once()
			->with( 404 );
		\WP_Mock::userFunction( 'nocache_headers' )->once();

		$this->guard->enforce_access();

		$this->addToAssertionCount( 1 );
	}

	/**
	 * Archived singular post + viewer has the read capability — the request
	 * proceeds normally; no 404 is issued.
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::enforce_access
	 */
	public function test_enforce_access_passes_through_when_capability_granted() {
		$post              = new WP_Post();
		$post->ID          = 7;
		$post->post_status = 'archive';

		\WP_Mock::userFunction( 'is_singular' )->andReturn( true );
		\WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );

		$this->stubStatusObject( false );

		// Real view chain: the filtered read capability is granted.
		\WP_Mock::userFunction( 'current_user_can' )
			->with( 'read_private_posts', 7 )
			->andReturn( true );

		// Capability passes — no 404 stack should be touched.
		\WP_Mock::userFunction( 'status_header' )->never();
		\WP_Mock::userFunction( 'nocache_headers' )->never();

		$this->guard->enforce_access();

		$this->addToAssertionCount( 1 );
	}

	/**
	 * Archived singular post + the post's own author — the ownership
	 * fallback grants view access even without the read capability, so
	 * authors are never 404ed off their own archived content.
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::enforce_access
	 */
	public function test_enforce_access_passes_through_for_the_posts_own_author() {
		$post              = new WP_Post();
		$post->ID          = 7;
		$post->post_status = 'archive';
		$post->post_type   = 'post';
		$post->post_author = 3;

		\WP_Mock::userFunction( 'is_singular' )->andReturn( true );
		\WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );

		$this->stubStatusObject( false );

		// Real view chain: read capability denied, ownership fallback
		// engages — the visitor authored the post and holds `read`.
		\WP_Mock::userFunction( 'get_post' )->with( 7 )->andReturn( $post );
		\WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 3 );
		\WP_Mock::userFunction( 'get_post_type_object' )
			->with( 'post' )
			->andReturn( null );
		\WP_Mock::userFunction( 'current_user_can' )->andReturnUsing(
			static function ( $capability ) {
				return 'read' === $capability;
			}
		);
		\WP_Mock::userFunction( 'user_can' )->with( 3, 'read' )->andReturn( true );

		\WP_Mock::userFunction( 'status_header' )->never();
		\WP_Mock::userFunction( 'nocache_headers' )->never();

		$this->guard->enforce_access();

		$this->addToAssertionCount( 1 );
	}

	/**
	 * Stub the registered status object the guard reads to decide whether
	 * the site has declared archived content public.
	 *
	 * @param bool $public Value of the registered status's `public` flag.
	 */
	private function stubStatusObject( bool $public ) {
		$status         = new \stdClass();
		$status->public = $public;

		\WP_Mock::userFunction( 'get_post_status_object' )
			->with( 'archive' )
			->andReturn( $status );
	}

	/**
	 * A site can publish archived content with the documented recipe
	 * (`aps_status_arg_public` true, `aps_status_arg_private` false). When
	 * the status is registered public the site has decided archived posts
	 * are world-readable, so the guard stands down rather than overriding
	 * that configuration with a 404.
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::enforce_access
	 */
	public function test_enforce_access_stands_down_when_the_status_is_registered_public() {
		$post              = new WP_Post();
		$post->ID          = 7;
		$post->post_status = 'archive';

		\WP_Mock::userFunction( 'is_singular' )->andReturn( true );
		\WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );

		$this->stubStatusObject( true );

		// The guard must not even ask the capability question, let alone 404.
		\WP_Mock::userFunction( 'current_user_can' )->never();
		\WP_Mock::userFunction( 'status_header' )->never();
		\WP_Mock::userFunction( 'nocache_headers' )->never();

		$this->guard->enforce_access();

		$this->addToAssertionCount( 1 );
	}

	/**
	 * Defensive: if the status object cannot be resolved, fall through to
	 * the capability check rather than assuming public.
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::enforce_access
	 */
	public function test_enforce_access_enforces_when_the_status_object_is_missing() {
		$post              = new WP_Post();
		$post->ID          = 7;
		$post->post_status = 'archive';
		$post->post_type   = 'post';
		$post->post_author = 9;

		\WP_Mock::userFunction( 'is_singular' )->andReturn( true );
		\WP_Mock::userFunction( 'get_queried_object' )->andReturn( $post );

		\WP_Mock::userFunction( 'get_post_status_object' )
			->with( 'archive' )
			->andReturn( null );

		\WP_Mock::userFunction( 'current_user_can' )->andReturn( false );
		\WP_Mock::userFunction( 'get_post' )->with( 7 )->andReturn( $post );
		\WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 3 );

		$wp_query = \Mockery::mock( 'WP_Query' );
		$wp_query->shouldReceive( 'set_404' )->once();
		$GLOBALS['wp_query'] = $wp_query;

		\WP_Mock::userFunction( 'status_header' )->once()->with( 404 );
		\WP_Mock::userFunction( 'nocache_headers' )->once();

		$this->guard->enforce_access();

		$this->addToAssertionCount( 1 );
	}

	/**
	 * Run limit_lists_to_own() and return the resulting WHERE clause.
	 *
	 * @param array<string, mixed> $context Overrides for the request and user.
	 * @return string
	 */
	private function listWhere( array $context ): string {
		$context += array(
			'admin'     => false,
			'main'      => true,
			'status'    => '',
			'logged_in' => true,
			'public'    => false,
			'can_view'  => false,
			'unarchive' => false,
			'types'     => array(),
		);

		\WP_Mock::userFunction( 'is_admin' )->andReturn( $context['admin'] );
		\WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( $context['logged_in'] );
		\WP_Mock::userFunction( 'is_post_status_viewable' )->andReturn( $context['public'] );
		\WP_Mock::userFunction( 'current_user_can' )->with( 'read_private_posts', 0 )->andReturn( $context['can_view'] );
		\WP_Mock::userFunction( 'current_user_can' )->with( 'aps_unarchive_post' )->andReturn( $context['unarchive'] );
		\WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 3 );

		// Each type has its own `read_private_{type}s`.
		$holds = static fn( $cap ) => in_array( $cap, array_map( static fn( $type ) => "read_private_{$type}s", $context['types'] ), true );
		\WP_Mock::userFunction( 'get_post_types' )->andReturn( array( 'post', 'page', 'book' ) );
		\WP_Mock::userFunction( 'get_post_type_object' )->andReturnUsing(
			static fn( $type ) => $type ? (object) array( 'cap' => (object) array( 'read_private_posts' => "read_private_{$type}s" ) ) : null
		);
		\WP_Mock::userFunction( 'user_can' )->andReturnUsing( static fn( $user, $cap ) => $holds( $cap ) );
		\WP_Mock::userFunction( 'current_user_can' )->with( \Mockery::pattern( '/^read_private_(page|book)s$/' ), 0 )->andReturnUsing( $holds );

		$query = \Mockery::mock( 'WP_Query' );
		$query->shouldReceive( 'is_main_query' )->andReturn( $context['main'] );
		$query->shouldReceive( 'get' )->with( 'post_status' )->andReturn( $context['status'] );

		$wpdb        = \Mockery::mock();
		$wpdb->posts = 'wp_posts';
		$wpdb->shouldReceive( 'prepare' )->andReturnUsing(
			static fn( $sql, ...$args ) => vsprintf( str_replace( '%s', "'%s'", $sql ), $args )
		);

		$previous        = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = $wpdb;
		$where           = $this->guard->limit_lists_to_own( 'WHERE 1=1', $query );
		$GLOBALS['wpdb'] = $previous;

		return $where;
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public function list_where_provider(): array {
		return array(
			'front-end list, cannot view'          => array( array(), true ),
			'admin Archived list, cannot view'     => array( array( 'admin' => true, 'status' => 'archive' ), true ),
			'admin list, can unarchive all'        => array( array( 'admin' => true, 'status' => 'archive', 'unarchive' => true ), false ),
			'front end, can unarchive but not view' => array( array( 'unarchive' => true ), true ),
			'can view all'                         => array( array( 'can_view' => true ), false ),
			'logged out, core already excludes it' => array( array( 'logged_in' => false ), false ),
			'status made public by the site'       => array( array( 'public' => true ), false ),
			'front-end query naming its status'    => array( array( 'status' => 'archive' ), false ),
			'secondary admin query'                => array( array( 'admin' => true, 'main' => false, 'status' => 'archive' ), false ),
		);
	}

	/**
	 * @dataProvider list_where_provider
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::limit_lists_to_own
	 *
	 * @param array<string, mixed> $context Overrides for the request and user.
	 * @param bool                 $limited Whether the list is limited to own posts.
	 */
	public function test_limit_lists_to_own( array $context, bool $limited ) {
		$expected = $limited
			? "WHERE 1=1 AND ( wp_posts.post_status <> 'archive' OR wp_posts.post_author = 3 OR FIND_IN_SET( wp_posts.post_type, '' ) )"
			: 'WHERE 1=1';

		$this->assertSame( $expected, $this->listWhere( $context ) );
	}

	/**
	 * A type's own `read_private_*` shows all of that type's archived posts.
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::limit_lists_to_own
	 * @covers ArchivedPostStatus\Archive\ViewCapability::granted_post_types
	 */
	public function test_limit_lists_to_own_exempts_types_the_user_can_view() {
		$this->assertSame(
			"WHERE 1=1 AND ( wp_posts.post_status <> 'archive' OR wp_posts.post_author = 3 OR FIND_IN_SET( wp_posts.post_type, 'page' ) )",
			$this->listWhere( array( 'types' => array( 'page' ) ) )
		);
	}

	/**
	 * Without the view capability, the count covers the user's own posts only.
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::count_own_archived
	 */
	public function test_count_own_archived_counts_own_posts_without_the_view_capability() {
		\WP_Mock::userFunction( 'is_post_status_viewable' )->andReturn( false );
		\WP_Mock::userFunction( 'current_user_can' )->with( 'read_private_posts', 0 )->andReturn( false );
		\WP_Mock::userFunction( 'current_user_can' )->with( 'aps_unarchive_post' )->andReturn( false );
		\WP_Mock::userFunction( 'get_current_user_id' )->andReturn( 3 );

		$wpdb        = \Mockery::mock();
		$wpdb->posts = 'wp_posts';
		$wpdb->shouldReceive( 'prepare' )->once()->with( \Mockery::type( 'string' ), 'post', 'archive', 3 )->andReturn( 'SQL' );
		$wpdb->shouldReceive( 'get_var' )->once()->with( 'SQL' )->andReturn( '2' );

		$previous        = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = $wpdb;
		$counts          = $this->guard->count_own_archived( (object) array( 'archive' => 9, 'publish' => 5 ), 'post', 'readable' );
		$GLOBALS['wpdb'] = $previous;

		$this->assertSame( 2, $counts->archive );
		$this->assertSame( 5, $counts->publish );
	}

	/**
	 * @return array<string, array{0: bool, 1: bool, 2: string}>
	 */
	public function full_count_provider(): array {
		return array(
			'can view all'      => array( true, false, 'readable' ),
			'can unarchive all' => array( false, true, 'readable' ),
			'site-wide count'   => array( false, false, '' ),
		);
	}

	/**
	 * Core's count stands for a user who can act on all, and for a site-wide count.
	 *
	 * @dataProvider full_count_provider
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::count_own_archived
	 */
	public function test_count_own_archived_leaves_other_counts_alone( bool $can_view, bool $can_unarchive, string $perm ) {
		\WP_Mock::userFunction( 'is_post_status_viewable' )->andReturn( false );
		\WP_Mock::userFunction( 'current_user_can' )->with( 'read_private_posts', 0 )->andReturn( $can_view );
		\WP_Mock::userFunction( 'current_user_can' )->with( 'aps_unarchive_post' )->andReturn( $can_unarchive );

		$this->assertSame( 9, $this->guard->count_own_archived( (object) array( 'archive' => 9 ), 'post', $perm )->archive );
	}

	/**
	 * Stub an archived post by author 9 for the `read_post` checks.
	 */
	private function stubArchivedPost( string $status = 'archive', bool $public = false ): void {
		$post              = new WP_Post();
		$post->ID          = 7;
		$post->post_status = $status;
		$post->post_type   = 'post';
		$post->post_author = 9;

		\WP_Mock::userFunction( 'get_post' )->with( 7 )->andReturn( $post );
		\WP_Mock::userFunction( 'is_post_status_viewable' )->andReturn( $public );
		\WP_Mock::userFunction( 'user_can' )->with( 9, 'read' )->andReturn( true );
		\WP_Mock::userFunction( 'map_meta_cap' )->andReturnUsing( static fn( $cap ) => array( $cap ) );
	}

	/**
	 * A stricter `aps_default_read_capability` reaches every `read_post` check.
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::require_view_capability
	 * @covers ArchivedPostStatus\Archive\ViewCapability::required_for
	 */
	public function test_read_post_on_an_archived_post_requires_the_view_capability() {
		$this->stubArchivedPost();
		\WP_Mock::onFilter( 'aps_default_read_capability' )->with( 'read_private_posts', 7 )->reply( 'manage_options' );

		$this->assertSame(
			array( 'read_private_posts', 'manage_options' ),
			$this->guard->require_view_capability( array( 'read_private_posts' ), 'read_post', 3, array( 7 ) )
		);
	}

	/**
	 * The post's own author needs only `read`, as in core.
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::require_view_capability
	 * @covers ArchivedPostStatus\Archive\ViewCapability::required_for
	 */
	public function test_read_post_on_an_own_archived_post_requires_read() {
		$this->stubArchivedPost();
		\WP_Mock::onFilter( 'aps_default_read_capability' )->with( 'read_private_posts', 7 )->reply( 'manage_options' );

		$this->assertSame(
			array( 'read', 'read' ),
			$this->guard->require_view_capability( array( 'read' ), 'read_post', 9, array( 7 ) )
		);
	}

	/**
	 * A filter that returns `read_post` itself must not recurse.
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::require_view_capability
	 */
	public function test_read_post_as_the_view_capability_adds_nothing() {
		$this->stubArchivedPost();
		\WP_Mock::onFilter( 'aps_default_read_capability' )->with( 'read_private_posts', 7 )->reply( 'read_post' );

		$this->assertSame(
			array( 'read_private_posts' ),
			$this->guard->require_view_capability( array( 'read_private_posts' ), 'read_post', 3, array( 7 ) )
		);
	}

	/**
	 * @return array<string, array{0: string, 1: bool, 2: string}>
	 */
	public function untouched_capability_provider(): array {
		return array(
			'post is not archived'   => array( 'publish', false, 'read_post' ),
			'status is public'       => array( 'archive', true, 'read_post' ),
			'another read_ cap'      => array( 'archive', false, 'read_private_posts' ),
			'not a read capability'  => array( 'archive', false, 'edit_post' ),
		);
	}

	/**
	 * @dataProvider untouched_capability_provider
	 *
	 * @covers ArchivedPostStatus\Frontend\AccessGuard::require_view_capability
	 */
	public function test_other_capability_checks_are_left_alone( string $status, bool $public, string $cap ) {
		$this->stubArchivedPost( $status, $public );

		$this->assertSame( array( 'read' ), $this->guard->require_view_capability( array( 'read' ), $cap, 3, array( 7 ) ) );
		$this->assertSame( array( 'read' ), $this->guard->require_view_capability( array( 'read' ), $cap, 3, array() ) );
	}
}
