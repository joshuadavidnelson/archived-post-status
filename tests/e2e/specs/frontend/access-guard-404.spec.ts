/**
 * A visitor who cannot view archived content gets a 404, not just different
 * markup.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { POST_TITLE } from '../../config/admin';
import {
	archivePost,
	deletePosts,
	seedPost,
	uniqueTitle,
} from '../../config/seed';

/** Seed an archived post and return its permalink. */
async function seedArchived(
	requestUtils: Parameters< typeof archivePost >[ 0 ],
	created: number[]
): Promise< { title: string; link: string; id: number } > {
	const title = uniqueTitle( 'Guarded' );
	const post = await seedPost( requestUtils, { title, status: 'publish' } );
	created.push( post.id );

	const archived = await archivePost( requestUtils, post.id );

	return { title, link: archived.link, id: post.id };
}

test.describe( 'frontend: archived access guard (privileged)', () => {
	const created: number[] = [];

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, created.splice( 0 ) );
	} );

	test( 'an administrator can view a singular archived post', async ( {
		page,
		requestUtils,
	} ) => {
		const { title, link } = await seedArchived( requestUtils, created );

		const response = await page.goto( link );

		expect( response?.status() ).toBe( 200 );
		await expect( page.locator( POST_TITLE ) ).toContainText( title );
	} );
} );

test.describe( 'frontend: archived access guard (logged out)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	const created: number[] = [];

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, created.splice( 0 ) );
	} );

	test( 'an anonymous visitor gets a 404 response for an archived post', async ( {
		page,
		requestUtils,
	} ) => {
		const { title, link } = await seedArchived( requestUtils, created );

		const response = await page.goto( link );

		expect( response?.status() ).toBe( 404 );
		await expect( page.getByText( title ) ).toHaveCount( 0 );
	} );

	test( 'the same URL is a 200 while the post is still published', async ( {
		page,
		requestUtils,
	} ) => {
		const title = uniqueTitle( 'Guard control' );
		const post = await seedPost( requestUtils, {
			title,
			status: 'publish',
		} );
		created.push( post.id );

		const response = await page.goto( post.link );

		expect( response?.status() ).toBe( 200 );
		await expect( page.locator( POST_TITLE ) ).toContainText( title );
	} );
} );
