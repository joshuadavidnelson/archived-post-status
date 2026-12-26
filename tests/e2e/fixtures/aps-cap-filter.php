<?php
/**
 * E2E mu-plugin fixture: require `manage_options` to archive and unarchive, or
 * to view archived content.
 *
 * TOGGLES (boolean, default OFF): `aps_test_cap_filter_enabled` for archive and
 * unarchive, `aps_test_read_cap_filter_enabled` for viewing.
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

function aps_test_cap_filter_enabled() {
	return (bool) get_option( 'aps_test_cap_filter_enabled', false );
}

function aps_test_read_cap_filter_enabled() {
	return (bool) get_option( 'aps_test_read_cap_filter_enabled', false );
}

add_action(
	'init',
	function () {
		register_setting(
			'options',
			'aps_test_cap_filter_enabled',
			array(
				'type'         => 'boolean',
				'default'      => false,
				'show_in_rest' => true,
				'description'  => 'E2E fixture: require manage_options to archive and unarchive.',
			)
		);

		register_setting(
			'options',
			'aps_test_read_cap_filter_enabled',
			array(
				'type'         => 'boolean',
				'default'      => false,
				'show_in_rest' => true,
				'description'  => 'E2E fixture: require manage_options to view archived content.',
			)
		);
	}
);

add_filter(
	'aps_default_archive_capability',
	function ( $capability ) {
		return aps_test_cap_filter_enabled() ? 'manage_options' : $capability;
	}
);

add_filter(
	'aps_default_unarchive_capability',
	function ( $capability ) {
		return aps_test_cap_filter_enabled() ? 'manage_options' : $capability;
	}
);

add_filter(
	'aps_default_read_capability',
	function ( $capability ) {
		return aps_test_read_cap_filter_enabled() ? 'manage_options' : $capability;
	}
);
