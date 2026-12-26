/**
 * Pins comment moderation on an archived post.
 *
 * WordPress decides who may moderate a comment by asking who may edit its post.
 * Read-only mode answers "nobody" for an archived post, and that answer must
 * not reach the comments.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { editUrl } from '../../config/admin';
import { storageStatePath } from '../../config/roles';
import {
	archivePost,
	deletePosts,
	seedPost,
	uniqueTitle,
} from '../../config/seed';

test.describe( 'status: comments on an archived post', () => {
	test.use( { storageState: storageStatePath( 'editor' ) } );

	const created: number[] = [];

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, created.splice( 0 ) );
	} );

	test( 'a pending comment can be approved while the post stays locked', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id } = await seedPost( requestUtils, {
			title: uniqueTitle( 'Archived with comment' ),
			status: 'publish',
			comment_status: 'open',
		} );
		created.push( id );
		const comment = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wp/v2/comments',
			data: { post: id, content: uniqueTitle( 'Pending' ), status: 'hold' },
		} );
		await archivePost( requestUtils, id );

		await admin.visitAdminPage( 'edit-comments.php', `p=${ id }` );
		const row = page.locator( `#comment-${ comment.id }` );
		await row.hover();
		await expect( row.locator( '.row-actions .spam a' ) ).toBeVisible();
		await expect( row.locator( '.row-actions .trash a' ) ).toBeVisible();
		await row.locator( '.row-actions .approve a' ).click();
		await expect( row ).toHaveClass( /approved/ );

		await expect
			.poll( async () => {
				const { status } = await requestUtils.rest< {
					status: string;
				} >( { path: `/wp/v2/comments/${ comment.id }` } );
				return status;
			} )
			.toBe( 'approved' );

		const response = await page.goto( editUrl( id ) );
		expect( response?.status() ).toBe( 500 );
	} );
} );
