<?php
/**
 * E2E mu-plugin fixture: restrict archivable statuses to `publish`.
 *
 * TOGGLE: option `aps_test_restrict_statuses_enabled` (boolean, default OFF).
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

function aps_test_restrict_statuses_enabled() {
	return (bool) get_option( 'aps_test_restrict_statuses_enabled', false );
}

add_action(
	'init',
	function () {
		register_setting(
			'options',
			'aps_test_restrict_statuses_enabled',
			array(
				'type'         => 'boolean',
				'default'      => false,
				'show_in_rest' => true,
				'description'  => 'E2E fixture: restrict aps_archivable_statuses to publish only.',
			)
		);
	}
);

add_filter(
	'aps_archivable_statuses',
	function ( $statuses ) {
		if ( ! aps_test_restrict_statuses_enabled() ) {
			return $statuses;
		}

		return array( 'publish' );
	}
);
