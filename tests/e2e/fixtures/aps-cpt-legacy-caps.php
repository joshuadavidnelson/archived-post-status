<?php
/**
 * E2E mu-plugin fixture: a post type with `map_meta_cap => false`.
 *
 * Core then checks the type's singular primitive (`edit_pamphlet`) in place of
 * `edit_post`, which `PostEditorGuard` has to match too. Always on.
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

define( 'APS_TEST_LEGACY_CPT_SLUG', 'aps_pamphlet' );

add_action(
	'init',
	function () {
		register_post_type(
			APS_TEST_LEGACY_CPT_SLUG,
			array(
				'label'           => 'Pamphlets',
				'public'          => true,
				'show_in_rest'    => true,
				'rest_base'       => APS_TEST_LEGACY_CPT_SLUG,
				'supports'        => array( 'title', 'editor', 'author', 'comments', 'trackbacks', 'custom-fields' ),
				'capability_type' => 'pamphlet',
				'map_meta_cap'    => false,
			)
		);
	}
);

add_action(
	'init',
	function () {
		$full_grant = array(
			'edit_pamphlets',
			'edit_others_pamphlets',
			'edit_private_pamphlets',
			'edit_published_pamphlets',
			'publish_pamphlets',
			'read_private_pamphlets',
			'delete_pamphlets',
			'delete_private_pamphlets',
			'delete_published_pamphlets',
			'delete_others_pamphlets',
			// What core checks directly when map_meta_cap is false.
			'edit_pamphlet',
			'read_pamphlet',
			'delete_pamphlet',
		);

		$own_content_grant = array(
			'edit_pamphlets',
			'edit_published_pamphlets',
			'publish_pamphlets',
			'delete_pamphlets',
			'delete_published_pamphlets',
			'edit_pamphlet',
			'read_pamphlet',
			'delete_pamphlet',
		);

		$grants = array(
			'administrator' => $full_grant,
			'editor'        => $full_grant,
			'author'        => $own_content_grant,
			// `subscriber` gets none, as for `post`.
		);

		foreach ( $grants as $role_slug => $caps ) {
			aps_test_legacy_cpt_grant_role( $role_slug, $caps );
		}
	}
);

/**
 * Grant capabilities, skipping any already held: `add_cap()` writes the option
 * every time.
 *
 * @param string   $role_slug Role to grant.
 * @param string[] $caps      Capabilities to add.
 */
function aps_test_legacy_cpt_grant_role( $role_slug, $caps ) {
	$role = get_role( $role_slug );

	if ( ! $role ) {
		return;
	}

	foreach ( $caps as $cap ) {
		if ( ! $role->has_cap( $cap ) ) {
			$role->add_cap( $cap );
		}
	}
}
