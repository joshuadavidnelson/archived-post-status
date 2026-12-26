<?php
/**
 * E2E mu-plugin fixture: a non-public post type with an admin screen.
 *
 * NOT TOGGLE-GATED: `SupportedPostTypes::all()` starts from the public types,
 * so this one is never supported and changes nothing for the others.
 *
 * 0.3.x could archive any type that was not explicitly excluded, this one
 * included, so sites upgrade with archived posts of types that can no longer be
 * archived.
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
