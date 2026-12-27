/** Which roles can read an archived post. */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { editUrl, POST_TITLE, READ_ONLY_MESSAGE } from '../../config/admin';
import { ROLE_USERS, storageStatePath } from '../../config/roles';
import {
	archivePost,
	deletePosts,
	POST_TYPES,
	roleUserIds,
	seedPost,
	uniqueTitle,
} from '../../config/seed';

for ( const postType of POST_TYPES ) {
	test.describe( `roles: archived ${ postType.label }`, () => {
		const created: number[] = [];

		test.afterEach( async ( { requestUtils } ) => {
			await deletePosts(
				requestUtils,
				created.splice( 0 ),
				postType.restBase
			);
		} );

		for ( const { role, canView } of [
			{ role: 'administrator', canView: true },
			{ role: 'editor', canView: true },
			{ role: 'author', canView: false },
			{ role: 'subscriber', canView: false },
		] as const ) {
			test.describe( role, () => {
				test.use( { storageState: storageStatePath( role ) } );

				test( `${
					canView ? 'can' : 'cannot'
				} view someone else's on the front end`, async ( {
					page,
					requestUtils,
				} ) => {
					const users = await roleUserIds( requestUtils );
					const title = uniqueTitle( `Role view ${ role }` );
					const { id } = await seedPost( requestUtils, {
						title,
						status: 'publish',
						type: postType.restBase,
						author: users[ ROLE_USERS.contributor.username ],
					} );
					created.push( id );
					const { link } = await archivePost(
						requestUtils,
						id,
						postType.restBase
					);

					const response = await page.goto( link );

					expect( response?.status() ).toBe( canView ? 200 : 404 );
					if ( canView ) {
						await expect( page.locator( POST_TITLE ) ).toContainText(
							title
						);
					} else {
						await expect( page.getByText( title ) ).toHaveCount(
							0
						);
					}
				} );
			} );
		}
	} );
}

test.describe( 'roles: author, their own archived post', () => {
	test.use( { storageState: storageStatePath( 'author' ) } );

	test( 'can be viewed but not edited', async ( { page, requestUtils } ) => {
		const users = await roleUserIds( requestUtils );
		const title = uniqueTitle( 'Own archived' );
		const { id } = await seedPost( requestUtils, {
			title,
			status: 'publish',
			author: users[ ROLE_USERS.author.username ],
		} );
		const { link } = await archivePost( requestUtils, id );

		const view = await page.goto( link );
		expect( view?.status() ).toBe( 200 );
		await expect( page.locator( POST_TITLE ) ).toContainText( title );

		const edit = await page.goto( editUrl( id ) );
		expect( edit?.status() ).toBe( 500 );
		await expect( page.locator( 'body' ) ).toContainText(
			READ_ONLY_MESSAGE
		);

		await deletePosts( requestUtils, [ id ] );
	} );
} );
