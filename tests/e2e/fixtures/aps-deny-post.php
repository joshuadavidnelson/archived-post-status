<?php
/**
 * E2E mu-plugin fixture: deny archiving and unarchiving one post.
 *
 * TOGGLE: option `aps_test_denied_post_id` (integer, default 0 = off).
 *
 * A blanket capability filter would stop the bulk handler before it reaches any
 * single post.
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

function aps_test_denied_post_id() {
	return (int) get_option( 'aps_test_denied_post_id', 0 );
}

function aps_test_deny_capability_for_post( $capability, $post_id = 0 ) {
	$denied = aps_test_denied_post_id();

	if ( $denied && (int) $post_id === $denied ) {
		return 'aps_test_impossible_capability';
	}

	return $capability;
}

add_action(
	'init',
	function () {
		register_setting(
			'options',
			'aps_test_denied_post_id',
			array(
				'type'         => 'integer',
				'default'      => 0,
				'show_in_rest' => true,
				'description'  => 'E2E fixture: deny archive/unarchive capability for this post id only.',
			)
		);
	}
);

add_filter( 'aps_default_archive_capability', 'aps_test_deny_capability_for_post', 10, 2 );
add_filter( 'aps_default_unarchive_capability', 'aps_test_deny_capability_for_post', 10, 2 );
