<?php
/**
 * E2E mu-plugin fixture: a post type registered in the order a theme does it,
 * after the plugin's own `init` callback.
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
