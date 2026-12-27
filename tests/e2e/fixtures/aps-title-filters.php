<?php
/**
 * E2E mu-plugin fixture: override the archived title label, position and
 * separator, so "Foo" renders as "Foo :: Retired".
 *
 * TOGGLE: option `aps_test_title_filters_enabled` (boolean, default OFF).
 *
 * @package ArchivedPostStatus\TestFixtures
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

function aps_test_title_filters_enabled() {
	return (bool) get_option( 'aps_test_title_filters_enabled', false );
}

define( 'APS_TEST_TITLE_LABEL', 'Retired' );

define( 'APS_TEST_TITLE_SEPARATOR', ' :: ' );

add_action(
	'init',
	function () {
		register_setting(
			'options',
			'aps_test_title_filters_enabled',
			array(
				'type'         => 'boolean',
				'default'      => false,
				'show_in_rest' => true,
				'description'  => 'E2E fixture: override aps_title_label / _before / aps_title_separator.',
			)
		);
	}
);

add_filter(
	'aps_title_label',
	function ( $label ) {
		return aps_test_title_filters_enabled() ? APS_TEST_TITLE_LABEL : $label;
	}
);

add_filter(
	'aps_title_label_before',
	function ( $before ) {
		return aps_test_title_filters_enabled() ? false : $before;
	}
);

add_filter(
	'aps_title_separator',
	function ( $separator ) {
		return aps_test_title_filters_enabled() ? APS_TEST_TITLE_SEPARATOR : $separator;
	}
);
