<?php
/**
 * E2E mu-plugin fixture: a custom post type with its own capability primitives.
 *
 * Always on. `map_meta_cap` must stay `true`: WordPress defaults it to `false`
 * for a custom `capability_type`.
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/** Keep in sync with the `book` entry of `POST_TYPES` in config/seed.ts. */
define( 'APS_TEST_CPT_SLUG', 'aps_book' );

add_action(
	'init',
	function () {
		register_post_type(
			APS_TEST_CPT_SLUG,
			array(
				'label'           => 'Books',
				'public'          => true,
				'show_in_rest'    => true,
				'rest_base'       => APS_TEST_CPT_SLUG,
				'supports'        => array( 'title', 'editor', 'author', 'comments', 'trackbacks', 'custom-fields' ),
				'capability_type' => 'book',
				'map_meta_cap'    => true,
			)
		);
	}
);

add_action(
	'init',
	function () {
		$full_grant = array(
			'edit_books',
			'edit_others_books',
			'edit_private_books',
			'edit_published_books',
			'publish_books',
			'read_private_books',
			'delete_books',
			'delete_private_books',
			'delete_published_books',
			'delete_others_books',
		);

		$own_content_grant = array(
			'edit_books',
			'edit_published_books',
			'publish_books',
			'delete_books',
			'delete_published_books',
		);

		$grants = array(
			'administrator' => $full_grant,
			'editor'        => $full_grant,
			'author'        => $own_content_grant,
			// `subscriber` gets none, as for `post`.
		);

		foreach ( $grants as $role_slug => $caps ) {
			aps_test_cpt_grant_role( $role_slug, $caps );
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
function aps_test_cpt_grant_role( $role_slug, $caps ) {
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
