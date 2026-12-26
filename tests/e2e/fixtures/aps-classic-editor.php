<?php
/**
 * E2E mu-plugin fixture: render post.php with the classic editor.
 *
 * TOGGLE: option `aps_test_classic_editor_enabled` (boolean, default OFF).
 *
 * Needs both filters: the plugin only detects the Classic Editor plugin, so a
 * site that disables blocks by filter must also set `aps_is_classic_editor`.
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

function aps_test_classic_editor_enabled() {
	return (bool) get_option( 'aps_test_classic_editor_enabled', false );
}

add_action(
	'init',
	function () {
		register_setting(
			'options',
			'aps_test_classic_editor_enabled',
			array(
				'type'         => 'boolean',
				'default'      => false,
				'show_in_rest' => true,
				'description'  => 'E2E fixture: force the classic editor and trip aps_is_classic_editor.',
			)
		);
	}
);

add_filter(
	'use_block_editor_for_post',
	function ( $use_block_editor ) {
		return aps_test_classic_editor_enabled() ? false : $use_block_editor;
	}
);

add_filter(
	'aps_is_classic_editor',
	function ( $is_classic ) {
		return aps_test_classic_editor_enabled() ? true : $is_classic;
	}
);
