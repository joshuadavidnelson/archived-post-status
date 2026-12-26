<?php
/**
 * E2E mu-plugin fixture: force `aps_enable_archive_meta` to false, so archiving
 * records no meta.
 *
 * TOGGLE: option `aps_test_disable_archive_meta_enabled` (boolean, default
 * OFF).
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

function aps_test_disable_archive_meta_enabled() {
	return (bool) get_option( 'aps_test_disable_archive_meta_enabled', false );
}

add_action(
	'init',
	function () {
		register_setting(
			'options',
			'aps_test_disable_archive_meta_enabled',
			array(
				'type'         => 'boolean',
				'default'      => false,
				'show_in_rest' => true,
				'description'  => 'E2E fixture: force aps_enable_archive_meta to false.',
			)
		);
	}
);

add_filter(
	'aps_enable_archive_meta',
	function ( $enabled ) {
		return aps_test_disable_archive_meta_enabled() ? false : $enabled;
	}
);
