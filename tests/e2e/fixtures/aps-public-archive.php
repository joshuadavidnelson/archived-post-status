<?php
/**
 * E2E mu-plugin fixture: the readme's three-filter recipe for publicly readable
 * archives.
 *
 * TOGGLE: option `aps_test_public_archive_enabled` (boolean, default OFF).
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

function aps_test_public_archive_enabled() {
	return (bool) get_option( 'aps_test_public_archive_enabled', false );
}

add_action(
	'init',
	function () {
		register_setting(
			'options',
			'aps_test_public_archive_enabled',
			array(
				'type'         => 'boolean',
				'default'      => false,
				'show_in_rest' => true,
				'description'  => 'E2E fixture: make archived content publicly readable.',
			)
		);
	}
);

foreach ( array( 'aps_status_arg_public', 'aps_status_arg_private', 'aps_status_arg_exclude_from_search' ) as $aps_test_status_arg ) {
	add_filter(
		$aps_test_status_arg,
		function ( $value ) use ( $aps_test_status_arg ) {
			if ( ! aps_test_public_archive_enabled() ) {
				return $value;
			}

			return 'aps_status_arg_public' === $aps_test_status_arg;
		}
	);
}
