<?php
/**
 * E2E mu-plugin fixture: run the site on the 0.3.13 release.
 *
 * TOGGLE: option `aps_test_legacy_release_enabled`, boolean, default OFF.
 *
 *   REST:   PUT /wp-json/wp/v2/settings { "aps_test_legacy_release_enabled": true }
 *   WP-CLI: wp option update aps_test_legacy_release_enabled 1
 *           wp option update aps_test_legacy_release_enabled 0
 *
 * While on, the plugin under test is left out of the active plugins and the
 * 0.3.13 release loads in its place, so content archived in that state was
 * written by the code real sites are upgrading from. Switching the option off
 * is the upgrade: the next request runs the plugin under test over whatever
 * 0.3.13 left in the database.
 *
 * `legacy/0.3.13/` holds that release's PHP files, unmodified, from the
 * `0.3.13` git tag. WordPress does not load mu-plugins from subdirectories, so
 * they stay inert until this file requires them.
 *
 * Both releases declare the same `aps_*` functions; the filter below is what
 * keeps them from ever loading in one request.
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
