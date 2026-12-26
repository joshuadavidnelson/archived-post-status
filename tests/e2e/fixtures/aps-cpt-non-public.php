<?php
/**
 * E2E mu-plugin fixture: a non-public post type, which 0.3.x could archive.
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

add_action(
	'init',
	function () {
		register_post_type(
			'aps_internal_doc',
			array(
				'label'        => 'Internal docs',
				'public'       => false,
				'show_ui'      => true,
				'show_in_rest' => true,
				'rest_base'    => 'aps_internal_doc',
				'supports'     => array( 'title', 'editor', 'author' ),
			)
		);
	}
);
