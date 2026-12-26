/**
 * Pins when the editors offer the Archive button.
 *
 * A post that was never saved has nothing to archive, so clicking there would
 * lose what was typed. The block editor saves without a reload, so its button
 * has to appear by itself once the post is saved.
 */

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
import {
	archivePost,
	deletePosts,
	seedPost,
	uniqueTitle,
} from '../../config/seed';

test.describe( 'editor: Archive button follows the post status', () => {
	const created: number[] = [];

	test.afterEach( async ( { requestUtils } ) => {
		await resetFixtures( requestUtils, [
			FIXTURE_TOGGLES.classicEditor,
			FIXTURE_TOGGLES.readOnlyFilter,
		] );
		await deletePosts( requestUtils, created.splice( 0 ) );
	} );

	test( 'block editor: absent on a new post, present once it is saved', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { title: uniqueTitle( 'New post' ) } );
		await editor.openDocumentSettingsSidebar();
		await expect(
			page.locator( '.editor-post-summary, .edit-post-post-status' ).first()
		).toBeVisible();
		const button = page.locator( '.editor-post-archive' );
		await expect( button ).toHaveCount( 0 );

		await editor.saveDraft();
		created.push(
			await page.evaluate( () =>
				( window as any ).wp.data
					.select( 'core/editor' )
					.getCurrentPostId()
			)
		);

		await expect( button ).toBeVisible();
	} );

	test( 'classic editor: absent on a new post, present on a saved one', async ( {
		page,
		requestUtils,
	} ) => {
		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.classicEditor ]: true,
		} );
		const button = page.locator( '#archive-action a' );

		await page.goto( '/wp-admin/post-new.php' );
		await expect( page.locator( '#submitdiv' ) ).toBeVisible();
		await expect( button ).toHaveCount( 0 );

		const { id } = await seedPost( requestUtils, {
			title: uniqueTitle( 'Classic draft' ),
		} );
		created.push( id );
		await page.goto( editUrl( id ) );
		await expect( button ).toBeVisible();
	} );

	test( 'both editors: absent on an archived post left editable', async ( {
		editor,
		page,
		requestUtils,
	} ) => {
		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.readOnlyFilter ]: 1,
		} );
		const { id } = await seedPost( requestUtils, {
			title: uniqueTitle( 'Archived and editable' ),
			status: 'publish',
		} );
		created.push( id );
		await archivePost( requestUtils, id );

		await page.goto( editUrl( id ) );
		await editor.openDocumentSettingsSidebar();
		await expect(
			page.locator( '.editor-post-summary, .edit-post-post-status' ).first()
		).toBeVisible();
		await expect( page.locator( '.editor-post-archive' ) ).toHaveCount( 0 );

		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.classicEditor ]: true,
		} );
		await page.goto( editUrl( id ) );
		await expect( page.locator( '#submitdiv' ) ).toBeVisible();
		await expect( page.locator( '#archive-action' ) ).toHaveCount( 0 );
	} );
} );
