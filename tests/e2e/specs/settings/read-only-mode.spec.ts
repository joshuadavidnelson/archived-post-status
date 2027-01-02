/** The stored read-only setting takes effect on the next request. */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { editUrl, postListQuery } from '../../config/admin';
import {
	FIXTURE_TOGGLES,
	resetFixtures,
	setFixtures,
} from '../../config/fixtures';
import {
	archivePost,
	deletePosts,
	resetPluginSettings,
	seedPost,
	setPluginSettings,
	uniqueTitle,
} from '../../config/seed';
import { pluginStrings } from '../../config/strings';
import { wpCli } from '../../config/wp-cli';

test.describe( 'settings: read-only mode', () => {
	const created: number[] = [];
	let READ_ONLY_MESSAGE: string;

	test.beforeAll( async ( { requestUtils } ) => {
		( { read_only_message: READ_ONLY_MESSAGE } = await pluginStrings(
			requestUtils
		) );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, created.splice( 0 ) );
		await resetPluginSettings( requestUtils );
		await resetFixtures( requestUtils, [ FIXTURE_TOGGLES.readOnlyFilter ] );
	} );

	test( 'turning the setting off unblocks the editor, turning it on blocks it again', async ( {
		page,
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Read only setting' ),
			status: 'publish',
		} );
		created.push( post.id );
		await archivePost( requestUtils, post.id );

		let response = await page.goto( editUrl( post.id ) );
		expect( response?.status() ).toBe( 500 );
		await expect( page.locator( 'body' ) ).toContainText(
			READ_ONLY_MESSAGE
		);

		await setPluginSettings( requestUtils, false );
		response = await page.goto( editUrl( post.id ) );
		expect( response?.status() ).toBe( 200 );
		await expect( page.locator( 'body' ) ).not.toContainText(
			READ_ONLY_MESSAGE
		);

		await setPluginSettings( requestUtils, true );
		response = await page.goto( editUrl( post.id ) );
		expect( response?.status() ).toBe( 500 );
		await expect( page.locator( 'body' ) ).toContainText(
			READ_ONLY_MESSAGE
		);
	} );

	test( 'archived rows lose their edit affordances while read-only is on', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const title = uniqueTitle( 'Read only title link' );
		const post = await seedPost( requestUtils, {
			title,
			status: 'publish',
		} );
		created.push( post.id );
		await archivePost( requestUtils, post.id );

		await admin.visitAdminPage(
			'edit.php',
			postListQuery( { postStatus: 'archive' } )
		);
		const row = page.locator( `#post-${ post.id }` );
		await expect( row.locator( '.column-title' ) ).toContainText( title );
		await expect( row.locator( 'a.row-title' ) ).toHaveCount( 0 );
		await expect( row.locator( '.row-actions .edit' ) ).toHaveCount( 0 );
		await expect( row.locator( '.row-actions .inline' ) ).toHaveCount( 0 );

		await setPluginSettings( requestUtils, false );
		await admin.visitAdminPage(
			'edit.php',
			postListQuery( { postStatus: 'archive' } )
		);
		await expect( row.locator( 'a.row-title' ) ).toHaveCount( 1 );
		await expect( row.locator( '.row-actions .edit' ) ).toHaveCount( 1 );
		await expect( row.locator( '.row-actions .inline' ) ).toHaveCount( 1 );
	} );

	test( 'an external update_option is visible to Store within the same request', async () => {
		// A stale in-memory cache only shows within a single PHP process.
		const result = await wpCli( [
			'eval',
			'$before = \\ArchivedPostStatus\\Settings\\Store::get( "is_read_only" );' +
				'update_option( "aps_settings", array( "is_read_only" => false ) );' +
				'$after = \\ArchivedPostStatus\\Settings\\Store::get( "is_read_only" );' +
				'echo wp_json_encode( array( "before" => $before, "after" => $after, "filtered" => apply_filters( "aps_is_read_only", true ) ) );',
		] );

		expect( result.exitCode ).toBe( 0 );
		expect( JSON.parse( result.stdout ) ).toEqual( {
			before: true,
			after: false,
			filtered: false,
		} );
	} );

	test( 'a default-priority site filter returning false overrides the plugin default', async ( {
		page,
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Read only site filter off' ),
			status: 'publish',
		} );
		created.push( post.id );
		await archivePost( requestUtils, post.id );

		let response = await page.goto( editUrl( post.id ) );
		expect( response?.status() ).toBe( 500 );

		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.readOnlyFilter ]: 1,
		} );
		response = await page.goto( editUrl( post.id ) );
		expect( response?.status() ).toBe( 200 );
		await expect( page.locator( 'body' ) ).not.toContainText(
			READ_ONLY_MESSAGE
		);

		const result = await wpCli( [
			'eval',
			'echo wp_json_encode( apply_filters( "aps_is_read_only", true ) );',
		] );
		expect( result.exitCode ).toBe( 0 );
		expect( JSON.parse( result.stdout ) ).toBe( false );
	} );

	test( 'a default-priority site filter returning true overrides a stored false', async ( {
		page,
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Read only site filter on' ),
			status: 'publish',
		} );
		created.push( post.id );
		await archivePost( requestUtils, post.id );

		await setPluginSettings( requestUtils, false );
		let response = await page.goto( editUrl( post.id ) );
		expect( response?.status() ).toBe( 200 );

		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.readOnlyFilter ]: 2,
		} );
		response = await page.goto( editUrl( post.id ) );
		expect( response?.status() ).toBe( 500 );
		await expect( page.locator( 'body' ) ).toContainText(
			READ_ONLY_MESSAGE
		);

		const result = await wpCli( [
			'eval',
			'echo wp_json_encode( apply_filters( "aps_is_read_only", true ) );',
		] );
		expect( result.exitCode ).toBe( 0 );
		expect( JSON.parse( result.stdout ) ).toBe( true );
	} );
} );
