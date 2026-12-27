/** Archiving from the classic editor's status select. */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { editUrl } from '../../config/admin';
import {
	FIXTURE_TOGGLES,
	resetFixtures,
	setFixtures,
} from '../../config/fixtures';
import { ARCHIVED_STATUS_SLUG } from '../../config/roles';
import {
	deletePosts,
	postStatus,
	seedPost,
	uniqueTitle,
} from '../../config/seed';

test.describe( 'editor: classic status select', () => {
	const created: number[] = [];

	test.beforeEach( async ( { requestUtils } ) => {
		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.classicEditor ]: true,
		} );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, created.splice( 0 ) );
		await resetFixtures( requestUtils, [ FIXTURE_TOGGLES.classicEditor ] );
	} );

	test( 'archives a published post and returns to the post list', async ( {
		page,
		requestUtils,
	} ) => {
		const { id } = await seedPost( requestUtils, {
			title: uniqueTitle( 'Classic archive' ),
			status: 'publish',
		} );
		created.push( id );

		await page.goto( editUrl( id ) );
		await page.locator( 'a.edit-post-status' ).click();
		await page
			.locator( '#post_status' )
			.selectOption( ARCHIVED_STATUS_SLUG );
		await page.locator( 'a.save-post-status' ).click();
		await Promise.all( [
			page.waitForURL( /edit\.php/ ),
			page.locator( '#publish' ).click(),
		] );

		expect( await postStatus( requestUtils, id ) ).toBe(
			ARCHIVED_STATUS_SLUG
		);
	} );

	test( 'offers no archived option on a draft', async ( {
		page,
		requestUtils,
	} ) => {
		const { id } = await seedPost( requestUtils, {
			title: uniqueTitle( 'Classic draft' ),
		} );
		created.push( id );

		await page.goto( editUrl( id ) );
		const select = page.locator( '#post_status' );

		await expect( select.locator( 'option[value="draft"]' ) ).toHaveCount(
			1
		);
		await expect(
			select.locator( `option[value="${ ARCHIVED_STATUS_SLUG }"]` )
		).toHaveCount( 0 );
	} );
} );
