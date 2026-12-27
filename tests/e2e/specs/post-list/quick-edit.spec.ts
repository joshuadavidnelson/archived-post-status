/** Archiving and restoring from Quick Edit's status select. */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import {
	openQuickEdit,
	postListQuery,
	rowLocator,
} from '../../config/admin';
import {
	ARCHIVED_STATUS_LABEL,
	ARCHIVED_STATUS_SLUG,
} from '../../config/roles';
import {
	archivePost,
	deletePosts,
	POST_TYPES,
	seedPost,
	uniqueTitle,
} from '../../config/seed';

for ( const postType of POST_TYPES ) {
	test.describe( `post list: Quick Edit, ${ postType.label }`, () => {
		let id: number;

		test.beforeEach( async ( { requestUtils } ) => {
			( { id } = await seedPost( requestUtils, {
				title: uniqueTitle( `Quick edit ${ postType.key }` ),
				status: 'publish',
				type: postType.restBase,
			} ) );
		} );

		test.afterEach( async ( { requestUtils } ) => {
			await deletePosts( requestUtils, [ id ], postType.restBase );
		} );

		test( 'archives a published item, which moves to the Archived view', async ( {
			admin,
			page,
		} ) => {
			const row = rowLocator( page, id );

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( { postType: postType.queryArg } )
			);
			const form = await openQuickEdit( page, id );
			await form
				.locator( 'select[name="_status"]' )
				.selectOption( ARCHIVED_STATUS_SLUG );
			await form.locator( 'button.save' ).click();

			await expect( row ).toHaveClass( /status-archive/ );
			await expect( row.locator( '.post-state' ) ).toHaveText(
				ARCHIVED_STATUS_LABEL
			);

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( {
					postType: postType.queryArg,
					postStatus: ARCHIVED_STATUS_SLUG,
				} )
			);
			await expect( row ).toBeVisible();
		} );

		test( 'restores an archived item to published', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await archivePost( requestUtils, id, postType.restBase );

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( {
					postType: postType.queryArg,
					postStatus: ARCHIVED_STATUS_SLUG,
				} )
			);
			const form = await openQuickEdit( page, id );
			const select = form.locator( 'select[name="_status"]' );
			await expect( select ).toHaveValue( ARCHIVED_STATUS_SLUG );
			await select.selectOption( 'publish' );
			await form.locator( 'button.save' ).click();

			await expect( rowLocator( page, id ) ).toHaveClass(
				/status-publish/
			);
		} );
	} );
}
