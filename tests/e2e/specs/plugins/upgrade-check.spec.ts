/**
 * `Plugin::upgrade_check()` records a pre-0.4.0 upgrade when archived content
 * exists but no version option does.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { wpCli, wpCliOk } from '../../config/wp-cli';

const VERSION_OPTION = 'archived_post_status_version';
const PREVIOUS_VERSION_OPTION = 'archived_post_status_previous_version';

interface UpgradeMarkerState {
	version: string;
	stored_version: string | false;
	previous_version: string | false;
}

/** Not `wp option delete`, which fails when the option is absent. */
async function resetUpgradeMarkers(): Promise< void > {
	await wpCliOk( [
		'eval',
		`delete_option( '${ VERSION_OPTION }' ); delete_option( '${ PREVIOUS_VERSION_OPTION }' );`,
	] );
}

/**
 * Purge archived posts in the database, including those the REST helpers cannot
 * see.
 */
async function purgeArchivedPosts(): Promise< void > {
	await wpCli( [
		'eval',
		'foreach ( get_posts( array( "post_status" => "archive", "post_type" => "any", "numberposts" => -1, "fields" => "ids" ) ) as $stray ) { wp_delete_post( $stray, true ); }',
	] );
}

async function readUpgradeMarkerState(): Promise< UpgradeMarkerState > {
	const output = await wpCliOk( [
		'eval',
		`echo json_encode( array(
			'version'          => ARCHIVED_POST_STATUS_VERSION,
			'stored_version'   => get_option( '${ VERSION_OPTION }', false ),
			'previous_version' => get_option( '${ PREVIOUS_VERSION_OPTION }', false )
		) );`,
	] );

	return JSON.parse( output );
}

test.describe( 'plugin: pre-0.4.0 upgrade marker', () => {
	test.beforeEach( async () => {
		await resetUpgradeMarkers();
		await purgeArchivedPosts();
	} );

	test.afterEach( async () => {
		await purgeArchivedPosts();
	} );

	test( 'raw "archive" content predating the version option records the pre-0.4.0 marker on the next admin load', async ( {
		admin,
	} ) => {
		// The shape of pre-0.4.0 content: archived status, no archive meta.
		const legacyPostId = Number(
			await wpCliOk( [
				'post',
				'create',
				'--post_status=archive',
				'--post_title=Pre-0.4.0 legacy content',
				'--porcelain',
			] )
		);
		expect( legacyPostId ).toBeGreaterThan( 0 );

		await admin.visitAdminPage( 'edit.php' );

		const state = await readUpgradeMarkerState();
		expect( state.stored_version ).toBe( state.version );
		expect( state.previous_version ).toBe( 'pre-0.4.0' );
	} );

	test( 'with no archived content, only the version option is written', async ( {
		admin,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );

		const state = await readUpgradeMarkerState();
		expect( state.stored_version ).toBe( state.version );
		expect( state.previous_version ).toBe( false );
	} );
} );
