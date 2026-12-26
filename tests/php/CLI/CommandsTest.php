<?php
/**
 * WP-CLI command tests.
 *
 * @since 0.4.0
 * @package ArchivedPostStatus
 * @covers ArchivedPostStatus\CLI\Commands
 */

namespace {
	require_once __DIR__ . '/Support/WpCliStub.php';

	use ArchivedPostStatus\CLI\Commands;

	/**
	 * @since 0.4.0
	 * @covers ArchivedPostStatus\CLI\Commands
	 */
	class CommandsTest extends TestCase {

		private Commands $commands;

		public function set_up() {
			parent::set_up();
			\WP_CLI::reset();
			$GLOBALS['aps_test_progress_bars'] = array();
			$this->commands                    = new Commands();
		}

		/**
		 * Describe the post, or posts, that a command will act on.
		 *
		 * @param string $status Post status.
		 * @param array  $state  Overrides: supported, user_can (null for no user), locked.
		 */
		private function given_post( string $status, array $state = array() ): void {
			$state += array(
				'supported' => true,
				'user_can'  => null,
				'locked'    => false,
			);

			\WP_Mock::userFunction( '_prime_post_caches' );
			\WP_Mock::userFunction( 'get_post_type' )->andReturn( 'post' );
			\WP_Mock::userFunction( 'aps_is_supported_post_type' )->with( 'post' )->andReturn( $state['supported'] );
			\WP_Mock::userFunction( 'get_post_status' )->andReturn( $status );
			\WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( null !== $state['user_can'] );
			\WP_Mock::userFunction( 'wp_check_post_lock' )->andReturn( $state['locked'] ? 7 : false );
			\WP_Mock::userFunction( 'sanitize_key' )->andReturnUsing( static fn( $v ) => (string) $v );

			foreach ( array( 'aps_current_user_can_archive', 'aps_current_user_can_unarchive' ) as $capability ) {
				if ( null === $state['user_can'] ) {
					\WP_Mock::userFunction( $capability )->never();
				} else {
					\WP_Mock::userFunction( $capability )->andReturn( $state['user_can'] );
				}
			}

			\WP_Mock::onFilter( 'aps_archivable_statuses' )
				->with( array( 'publish', 'future', 'draft', 'pending', 'private' ) )
				->reply( array( 'publish' ) );
		}

		private function assert_succeeded( string ...$messages ): void {
			$this->assertSame( $messages, \WP_CLI::$successes );
			$this->assertSame( array(), \WP_CLI::$warnings );
			$this->assertNull( \WP_CLI::$halted );
		}

		private function assert_failed( string $message ): void {
			$this->assertSame( array(), \WP_CLI::$successes );
			$this->assertSame( array( $message ), \WP_CLI::$warnings );
			$this->assertSame( 1, \WP_CLI::$halted );
		}

		// -----------------------------------------------------------------------
		// Registration
		// -----------------------------------------------------------------------

		public function test_registers_on_cli_init() {
			$hooks = $this->commands->hooks();

			$this->assertCount( 1, $hooks );
			$this->assertTrue( $hooks[0]->is_action() );
			$this->assertSame( 'cli_init', $hooks[0]->hook );
			$this->assertSame( array( $this->commands, 'register_commands' ), $hooks[0]->callback );
		}

		public function test_each_command_name_is_bound_to_its_own_method() {
			$this->commands->register_commands();

			$this->assertSame(
				array(
					array( 'post archive', array( $this->commands, 'archive' ) ),
					array( 'post unarchive', array( $this->commands, 'unarchive' ) ),
				),
				\WP_CLI::$commands
			);
		}

		// -----------------------------------------------------------------------
		// Archive
		// -----------------------------------------------------------------------

		public function test_archives_a_post_without_a_capability_check_when_no_user_is_set() {
			$this->given_post( 'publish' );
			\WP_Mock::userFunction( 'aps_archive_post' )->once()->with( 42, false )->andReturn( new \WP_Post( array( 'ID' => 42 ) ) );

			$this->commands->archive( array( '42' ), array() );

			$this->assert_succeeded( 'archived post 42.' );
		}

		public function test_archives_a_post_for_a_user_with_the_capability() {
			$this->given_post( 'publish', array( 'user_can' => true ) );
			\WP_Mock::userFunction( 'aps_archive_post' )->once()->with( 42, false )->andReturn( new \WP_Post( array( 'ID' => 42 ) ) );

			$this->commands->archive( array( '42' ), array() );

			$this->assert_succeeded( 'archived post 42.' );
		}

		public function test_force_archives_a_status_that_is_not_archivable() {
			$this->given_post( 'draft' );
			\WP_Mock::userFunction( 'aps_archive_post' )->once()->with( 42, true )->andReturn( new \WP_Post( array( 'ID' => 42 ) ) );

			$this->commands->archive( array( '42' ), array( 'force' => true ) );

			$this->assert_succeeded( 'archived post 42.' );
		}

		public function test_warns_when_archiving_fails() {
			$this->given_post( 'publish' );
			\WP_Mock::userFunction( 'aps_archive_post' )->andReturn( false );

			$this->commands->archive( array( '42' ), array() );

			$this->assert_failed( 'Failed to archive post 42.' );
		}

		/**
		 * Each case also fails every later check, which pins the order.
		 *
		 * @dataProvider provide_archive_refusals
		 */
		public function test_refuses_to_archive( string $status, array $state, array $flags, string $message ) {
			$this->given_post( $status, $state );
			\WP_Mock::userFunction( 'aps_archive_post' )->never();

			$this->commands->archive( array( '42' ), $flags );

			$this->assert_failed( $message );
		}

		public static function provide_archive_refusals(): array {
			$denied_and_locked = array(
				'user_can' => false,
				'locked'   => true,
			);

			return array(
				'unsupported type'      => array( 'archive', array( 'supported' => false ) + $denied_and_locked, array(), 'Post 42 is not a supported post type.' ),
				'already archived'      => array( 'archive', $denied_and_locked, array(), 'Post 42 is already archived.' ),
				'no capability'         => array( 'trash', $denied_and_locked, array(), 'User does not have capability to archive post 42.' ),
				'locked'                => array( 'trash', array( 'locked' => true ), array(), 'Post 42 is locked for editing.' ),
				'not archivable'        => array( 'draft', array(), array(), "Post 42 cannot be archived, 'draft' is not an archivable status." ),
				'forced, archived'      => array( 'archive', array(), array( 'force' => true ), 'Post 42 is already archived.' ),
				'forced, no capability' => array( 'draft', $denied_and_locked, array( 'force' => true ), 'User does not have capability to archive post 42.' ),
				'forced, locked'        => array( 'draft', array( 'locked' => true ), array( 'force' => true ), 'Post 42 is locked for editing.' ),
			);
		}

		// -----------------------------------------------------------------------
		// Unarchive
		// -----------------------------------------------------------------------

		/**
		 * @dataProvider provide_unarchivable_posts
		 */
		public function test_unarchives_an_archived_post( array $state ) {
			$this->given_post( 'archive', $state );
			\WP_Mock::userFunction( 'aps_unarchive_post' )->once()->with( 42 )->andReturn( new \WP_Post( array( 'ID' => 42 ) ) );

			$this->commands->unarchive( array( '42' ), array() );

			$this->assert_succeeded( 'unarchived post 42.' );
		}

		public static function provide_unarchivable_posts(): array {
			return array(
				'no user'              => array( array() ),
				'user with capability' => array( array( 'user_can' => true ) ),
				'unsupported type'     => array( array( 'supported' => false ) ),
			);
		}

		public function test_warns_when_unarchiving_fails() {
			$this->given_post( 'archive' );
			\WP_Mock::userFunction( 'aps_unarchive_post' )->andReturn( false );

			$this->commands->unarchive( array( '42' ), array() );

			$this->assert_failed( 'Failed to unarchive post 42.' );
		}

		/**
		 * Each case also fails every later check, which pins the order.
		 *
		 * @dataProvider provide_unarchive_refusals
		 */
		public function test_refuses_to_unarchive( string $status, array $state, string $message ) {
			$this->given_post( $status, $state );
			\WP_Mock::userFunction( 'aps_unarchive_post' )->never();

			$this->commands->unarchive( array( '42' ), array() );

			$this->assert_failed( $message );
		}

		public static function provide_unarchive_refusals(): array {
			$denied_and_locked = array(
				'user_can' => false,
				'locked'   => true,
			);

			return array(
				'unsupported type' => array( 'publish', array( 'supported' => false ) + $denied_and_locked, 'Post 42 is not a supported post type.' ),
				'no capability'    => array( 'publish', $denied_and_locked, 'User does not have capability to unarchive post 42.' ),
				'locked'           => array( 'publish', array( 'locked' => true ), 'Post 42 is locked for editing.' ),
				'not archived'     => array( 'publish', array(), 'Post 42 cannot be unarchived because it is not in the archive.' ),
				'archived, locked' => array( 'archive', array( 'locked' => true ), 'Post 42 is locked for editing.' ),
			);
		}

		public function test_status_flag_overrides_the_restored_status_for_that_run_only() {
			$removed = array();
			\WP_Mock::userFunction( 'remove_filter' )->once()->andReturnUsing(
				static function ( ...$args ) use ( &$removed ) {
					$removed = $args;
					return true;
				}
			);

			$this->commands->unarchive( array(), array( 'status' => 'draft' ) );

			// WP_Mock routes add_filter() through its own hook layer, so the
			// closure is read back from there.
			$added = new \ReflectionProperty( \WP_Mock::onFilterAdded( 'aps_unarchive_post_status' ), 'callback' );

			$this->assertSame( 'aps_unarchive_post_status', $removed[0] );
			$this->assertSame( $added->getValue( \WP_Mock::onFilterAdded( 'aps_unarchive_post_status' ) ), $removed[1] );
			$this->assertSame( PHP_INT_MAX, $removed[2] );
			$this->assertSame( 'draft', $removed[1]() );
		}

		public function test_status_filter_is_untouched_without_the_flag() {
			\WP_Mock::userFunction( 'remove_filter' )->never();

			$this->commands->unarchive( array(), array() );

			$this->assertNull( \WP_CLI::$halted );
		}

		// -----------------------------------------------------------------------
		// Batches
		// -----------------------------------------------------------------------

		/**
		 * Archive a batch in which the given posts fail.
		 *
		 * @param int[] $ids     Post IDs.
		 * @param int[] $failing IDs that fail.
		 * @param array $flags   Associative flags.
		 */
		private function archive_batch( array $ids, array $failing = array(), array $flags = array() ): void {
			$this->given_post( 'publish' );
			\WP_Mock::userFunction( 'aps_archive_post' )->andReturnUsing(
				static fn( $id ) => in_array( $id, $failing, true ) ? false : new \WP_Post( array( 'ID' => $id ) )
			);

			$this->commands->archive( array_map( 'strval', $ids ), $flags );
		}

		/**
		 * @dataProvider provide_failing_positions
		 */
		public function test_one_failure_does_not_stop_the_batch_and_exits_one( int $failing, array $successes ) {
			$this->archive_batch( array( 1, 2, 3 ), array( $failing ) );

			$this->assertSame( $successes, \WP_CLI::$successes );
			$this->assertSame( array( "Failed to archive post {$failing}." ), \WP_CLI::$warnings );
			$this->assertSame( 1, \WP_CLI::$halted );
		}

		public static function provide_failing_positions(): array {
			return array(
				'first' => array( 1, array( 'archived post 2.', 'archived post 3.' ) ),
				'last'  => array( 3, array( 'archived post 1.', 'archived post 2.' ) ),
			);
		}

		public function test_a_batch_of_twenty_reports_each_post() {
			$this->archive_batch( range( 1, 20 ) );

			$this->assertCount( 20, \WP_CLI::$successes );
			$this->assertSame( array(), $GLOBALS['aps_test_progress_bars'] );
			$this->assertNull( \WP_CLI::$halted );
		}

		/**
		 * @dataProvider provide_large_batches
		 */
		public function test_a_larger_batch_shows_a_progress_bar_instead( array $failing, ?int $exit_code ) {
			$this->archive_batch( range( 1, 21 ), $failing );

			$this->assertSame( array(), \WP_CLI::$successes );
			$this->assertSame( array(), \WP_CLI::$warnings );
			$this->assertCount( 1, $GLOBALS['aps_test_progress_bars'] );

			$bar = $GLOBALS['aps_test_progress_bars'][0];
			$this->assertSame( 'Archiving', $bar->message );
			$this->assertSame( 21, $bar->count );
			$this->assertSame( 21, $bar->ticks );
			$this->assertTrue( $bar->finished );
			$this->assertSame( $exit_code, \WP_CLI::$halted );
		}

		public static function provide_large_batches(): array {
			return array(
				'all succeed' => array( array(), null ),
				'one fails'   => array( array( 2 ), 1 ),
			);
		}

		public function test_the_unarchive_progress_bar_has_its_own_label() {
			$this->given_post( 'archive' );
			\WP_Mock::userFunction( 'aps_unarchive_post' )->andReturn( new \WP_Post( array( 'ID' => 1 ) ) );

			$this->commands->unarchive( array_map( 'strval', range( 1, 21 ) ), array() );

			$this->assertSame( 'Unarchiving', $GLOBALS['aps_test_progress_bars'][0]->message );
		}

		public function test_primes_the_post_cache_once_for_the_batch() {
			\WP_Mock::userFunction( '_prime_post_caches' )->once()->with( array( 1, 2 ) );

			$this->archive_batch( array( 1, 2 ) );

			$this->assertCount( 2, \WP_CLI::$successes );
		}

		public function test_an_empty_batch_does_nothing() {
			\WP_Mock::userFunction( '_prime_post_caches' )->never();

			$this->commands->archive( array(), array() );

			$this->assert_succeeded();
		}

		public function test_defer_term_counting_wraps_the_whole_batch_once() {
			$calls = $this->record_term_counting();

			$this->archive_batch( array( 1, 2, 3 ), array(), array( 'defer-term-counting' => true ) );

			$this->assertSame( array( true, false ), $calls->getArrayCopy() );
		}

		public function test_term_counting_is_untouched_without_the_flag() {
			$calls = $this->record_term_counting();

			$this->archive_batch( array( 1 ) );

			$this->assertCount( 0, $calls );
		}

		public function test_term_counting_resumes_when_a_post_throws() {
			$calls = $this->record_term_counting();
			$this->given_post( 'publish' );
			\WP_Mock::userFunction( 'aps_archive_post' )->andThrow( new \RuntimeException( 'simulated failure' ) );

			try {
				$this->commands->archive( array( '1' ), array( 'defer-term-counting' => true ) );
				$this->fail( 'The exception must propagate.' );
			} catch ( \RuntimeException $e ) {
				$this->assertSame( 'simulated failure', $e->getMessage() );
			}

			$this->assertSame( array( true, false ), $calls->getArrayCopy() );
		}

		private function record_term_counting(): \ArrayObject {
			$calls = new \ArrayObject();
			\WP_Mock::userFunction( 'wp_defer_term_counting' )->andReturnUsing(
				static function ( $defer ) use ( $calls ) {
					$calls[] = $defer;
				}
			);

			return $calls;
		}
	}
}
