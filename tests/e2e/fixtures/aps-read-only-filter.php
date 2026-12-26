<?php
/**
 * E2E mu-plugin fixture: an `aps_is_read_only` filter at the default priority.
 *
 * TOGGLE: option `aps_test_read_only_filter`: 0 = off, 1 = returns false,
 * 2 = returns true.
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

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
