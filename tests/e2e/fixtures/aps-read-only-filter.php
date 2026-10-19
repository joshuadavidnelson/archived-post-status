<?php
/**
 * E2E mu-plugin fixture: a site-level `aps_is_read_only` filter at the DEFAULT
 * priority.
 *
 * TOGGLE: option `aps_test_read_only_filter` (integer, default 0 = off).
 *
 *   0 = inert
 *   1 = the filter returns false (read-only forced off)
 *   2 = the filter returns true  (read-only forced on)
 *
 *   REST:   PUT /wp-json/wp/v2/settings { "aps_test_read_only_filter": 1 }
 *   WP-CLI: wp option update aps_test_read_only_filter 1
 *           wp option update aps_test_read_only_filter 0
 *
 * The callback is hooked with no priority argument, which is the point: it is
 * what a site's own `add_filter( 'aps_is_read_only', '__return_false' )` looks
 * like, and it must override both the stored setting and the plugin default.
 * That only holds while `Settings\HookAdapter` registers below priority 10, so
 * this fixture is what exercises the real filter stack that unit tests cannot.
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Mode the read-only filter fixture is in: 0 off, 1 force false, 2 force true.
 *
 * @return int
 */
function aps_test_read_only_filter_mode() {
	return (int) get_option( 'aps_test_read_only_filter', 0 );
}

add_action(
	'init',
	function () {
		register_setting(
			'options',
			'aps_test_read_only_filter',
			array(
				'type'         => 'integer',
				'default'      => 0,
				'show_in_rest' => true,
				'description'  => 'E2E fixture: 1 forces aps_is_read_only false, 2 forces it true, at default priority.',
			)
		);
	}
);

add_filter(
	'aps_is_read_only',
	function ( $is_read_only ) {
		$mode = aps_test_read_only_filter_mode();

		return $mode ? 2 === $mode : $is_read_only;
	}
);
