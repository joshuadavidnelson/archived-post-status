<?php
/**
 * E2E mu-plugin fixture: a public post type registered the way a theme does it.
 *
 * NOT TOGGLE-GATED, for the reason given in `aps-cpt.php`: an additional public
 * post type changes nothing for the others.
 *
 * A theme's `functions.php` loads after every plugin, so its `init` callback
 * runs after the plugin's own at the same priority. Adding the callback on
 * `after_setup_theme` reproduces that order; adding it straight from this
 * mu-plugin would run it first and prove nothing.
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

add_action(
	'after_setup_theme',
	function () {
		add_action(
			'init',
			function () {
				register_post_type(
					'aps_portfolio',
					array(
						'label'        => 'Portfolio',
						'public'       => true,
						'show_in_rest' => true,
						'rest_base'    => 'aps_portfolio',
						'supports'     => array( 'title', 'editor', 'author' ),
					)
				);
			}
		);
	}
);
