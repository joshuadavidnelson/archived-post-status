/** By default, an archived post cannot be opened in the editor. */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import {
	editUrl,
	postListQuery,
	READ_ONLY_MESSAGE,
	rowActionLocator,
	rowLocator,
} from '../../config/admin';
import {
	FIXTURE_TOGGLES,
	resetFixtures,
	setFixtures,
} from '../../config/fixtures';
import { ARCHIVED_STATUS_SLUG } from '../../config/roles';
import {
	archivePost,
	deletePosts,
	POST_TYPES,
	seedPost,
	uniqueTitle,
} from '../../config/seed';

for ( const postType of POST_TYPES ) {
	test.describe( `editor: read-only guard, ${ postType.label }`, () => {
		let id: number;

		test.beforeEach( async ( { requestUtils } ) => {
			( { id } = await seedPost( requestUtils, {
				title: uniqueTitle( `Read only ${ postType.key }` ),
				status: 'publish',
				type: postType.restBase,
			} ) );
			await archivePost( requestUtils, id, postType.restBase );
		} );

		test.afterEach( async ( { requestUtils } ) => {
			await resetFixtures( requestUtils, [
				FIXTURE_TOGGLES.readOnlyFilter,
			] );
			await deletePosts( requestUtils, [ id ], postType.restBase );
		} );

		test( 'the editor refuses an archived post and says why', async ( {
			page,
		} ) => {
			const response = await page.goto( editUrl( id ) );

			expect( response?.status() ).toBe( 500 );
			await expect( page.locator( 'body' ) ).toContainText(
				READ_ONLY_MESSAGE
			);
		} );

		test( 'the redirect after saving as archived lands on the post list', async ( {
			page,
		} ) => {
			await page.goto( `${ editUrl( id ) }&message=1` );

			const url = new URL( page.url() );
			expect( url.pathname ).toBe( '/wp-admin/edit.php' );
			expect( url.searchParams.get( 'post_type' ) ?? 'post' ).toBe(
				postType.queryArg
			);
		} );

		test( 'the archived row has no edit links until aps_is_read_only returns false', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const query = postListQuery( {
				postType: postType.queryArg,
				postStatus: ARCHIVED_STATUS_SLUG,
			} );
			const titleLink = rowLocator( page, id ).locator( 'a.row-title' );

			await admin.visitAdminPage( 'edit.php', query );
			await expect( rowLocator( page, id ) ).toBeVisible();
			await expect( titleLink ).toHaveCount( 0 );
			await expect( rowActionLocator( page, id, 'edit' ) ).toHaveCount(
				0
			);

			await setFixtures( requestUtils, {
				[ FIXTURE_TOGGLES.readOnlyFilter ]: 1,
			} );

			await admin.visitAdminPage( 'edit.php', query );
			await expect( titleLink ).toHaveCount( 1 );
			await expect( rowActionLocator( page, id, 'edit' ) ).toHaveCount(
				1
			);

			const response = await page.goto( editUrl( id ) );
			expect( response?.status() ).toBe( 200 );
		} );
	} );
}

test( 'editor: a published post still opens', async ( {
	page,
	requestUtils,
} ) => {
	const { id } = await seedPost( requestUtils, {
		title: uniqueTitle( 'Read only control' ),
		status: 'publish',
	} );

	const response = await page.goto( editUrl( id ) );

	expect( response?.status() ).toBe( 200 );
	await expect( page.locator( 'body' ) ).not.toContainText(
		READ_ONLY_MESSAGE
	);
	await deletePosts( requestUtils, [ id ] );
} );
