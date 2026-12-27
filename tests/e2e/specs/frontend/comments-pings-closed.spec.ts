/** Archiving closes discussion. */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { ARCHIVED_STATUS_SLUG } from '../../config/roles';
import {
	archivePost,
	deletePosts,
	seedPost,
	uniqueTitle,
} from '../../config/seed';

const COMMENT_FORM = 'form.comment-form';

test.describe( 'frontend: archiving closes comments and pings', () => {
	const created: number[] = [];

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, created.splice( 0 ) );
	} );

	test( 'an open post has both statuses closed after archiving', async ( {
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Open discussion' ),
			status: 'publish',
			comment_status: 'open',
			ping_status: 'open',
		} );
		created.push( post.id );

		const after = await archivePost( requestUtils, post.id );

		expect( after.status ).toBe( ARCHIVED_STATUS_SLUG );
		expect( after.comment_status ).toBe( 'closed' );
		expect( after.ping_status ).toBe( 'closed' );
	} );

	test( 'the front-end comment form is present before archiving and gone after', async ( {
		page,
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Commentable' ),
			status: 'publish',
			comment_status: 'open',
			ping_status: 'open',
		} );
		created.push( post.id );

		await page.goto( post.link );
		await expect( page.locator( COMMENT_FORM ) ).toBeVisible();

		const archived = await archivePost( requestUtils, post.id );

		await page.goto( archived.link );
		await expect( page.locator( COMMENT_FORM ) ).toHaveCount( 0 );
	} );
} );
