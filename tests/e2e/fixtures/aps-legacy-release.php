<?php
/**
 * E2E mu-plugin fixture: run the unmodified 0.3.13 release in `legacy/` in place
 * of the plugin under test. Switching it off is the upgrade.
 *
 * TOGGLE: option `aps_test_legacy_release_enabled`, boolean, default OFF.
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

add_action(
	'init',
	function () {
		register_setting(
			'options',
			'aps_test_legacy_release_enabled',
			array(
				'type'         => 'boolean',
				'default'      => false,
				'show_in_rest' => true,
				'description'  => 'E2E fixture: run 0.3.13 in place of the plugin under test.',
			)
		);
	}
);

if ( get_option( 'aps_test_legacy_release_enabled', false ) ) {
	add_filter(
		'option_active_plugins',
		function ( $plugins ) {
			return array_values(
				array_filter(
					(array) $plugins,
					static function ( $plugin ) {
						return 'archived-post-status.php' !== basename( $plugin );
					}
				)
			);
		}
	);

	require_once __DIR__ . '/legacy/0.3.13/archived-post-status.php';
}
