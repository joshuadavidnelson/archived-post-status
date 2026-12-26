/** Row actions: Archive on archivable rows, Unarchive on archived ones. */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { ARCHIVED_STATUS_SLUG } from '../../config/roles';
import {
	noticeWith,
	postListQuery,
	rowActionLocator,
	rowLocator,
} from '../../config/admin';
import {
	archivePost,
	deletePosts,
	POST_TYPES,
	postState,
	resetPluginSettings,
	seedPost,
	setPluginSettings,
	uniqueTitle,
} from '../../config/seed';
import type { PostTypeUnderTest } from '../../config/seed';
import { pluginStrings } from '../../config/strings';

interface CreatedPost {
	id: number;
	type: PostTypeUnderTest[ 'restBase' ];
}

async function deleteCreated(
	requestUtils: Parameters< typeof deletePosts >[ 0 ],
	posts: CreatedPost[]
): Promise< void > {
	await Promise.all(
		POST_TYPES.map( ( { restBase } ) =>
			deletePosts(
				requestUtils,
				posts
					.filter( ( post ) => post.type === restBase )
					.map( ( post ) => post.id ),
				restBase
			)
		)
	);
}

/** Hover a row to reveal its actions, then click one. */
async function clickRowAction(
	page: import('@playwright/test').Page,
	id: number,
	action: string
): Promise< void > {
	await rowLocator( page, id ).hover();
	await Promise.all( [
		page.waitForURL( /edit\.php/ ),
		rowActionLocator( page, id, action ).click(),
	] );
}

test.describe( 'post list: row actions', () => {
	const created: CreatedPost[] = [];
	let strings: Awaited< ReturnType< typeof pluginStrings > >;

	test.beforeAll( async ( { requestUtils } ) => {
		strings = await pluginStrings( requestUtils );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deleteCreated( requestUtils, created.splice( 0 ) );
		await resetPluginSettings( requestUtils );
	} );

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: the Archive row action archives the post and returns to the list`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const title = uniqueTitle( `Row archive ${ postType.key }` );
			const post = await seedPost( requestUtils, {
				title,
				status: 'publish',
				type: postType.restBase,
			} );
			created.push( { id: post.id, type: postType.restBase } );

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( { postType: postType.queryArg } )
			);

			const action = rowActionLocator( page, post.id, 'archive' );
			await expect( action ).toHaveText( strings.archive_row_action );

			await clickRowAction( page, post.id, 'archive' );

			await expect(
				noticeWith( page, strings.archived_notice_one )
			).toBeVisible();
			expect(
				( await postState( requestUtils, post.id ) ).post_status
			).toBe( ARCHIVED_STATUS_SLUG );
		} );
	}

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: the Unarchive row action restores the previous status`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const post = await seedPost( requestUtils, {
				title: uniqueTitle( `Row unarchive ${ postType.key }` ),
				status: 'publish',
				type: postType.restBase,
			} );
			created.push( { id: post.id, type: postType.restBase } );
			await archivePost( requestUtils, post.id );

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( {
					postType: postType.queryArg,
					postStatus: ARCHIVED_STATUS_SLUG,
				} )
			);

			const action = rowActionLocator( page, post.id, 'unarchive' );
			await expect( action ).toHaveText( strings.unarchive_row_action );

			await clickRowAction( page, post.id, 'unarchive' );

			await expect(
				noticeWith( page, strings.unarchived_notice_one )
			).toBeVisible();
			expect(
				( await postState( requestUtils, post.id ) ).post_status
			).toBe( 'publish' );
		} );
	}

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: an archived row offers Unarchive but not Archive, Edit or Quick Edit`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const post = await seedPost( requestUtils, {
				title: uniqueTitle( `Row actions removed ${ postType.key }` ),
				status: 'publish',
				type: postType.restBase,
			} );
			created.push( { id: post.id, type: postType.restBase } );
			await archivePost( requestUtils, post.id );

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( {
					postType: postType.queryArg,
					postStatus: ARCHIVED_STATUS_SLUG,
				} )
			);

			const row = rowLocator( page, post.id );
			await expect( row ).toBeVisible();

			await expect(
				rowActionLocator( page, post.id, 'unarchive' )
			).toHaveCount( 1 );
			await expect(
				rowActionLocator( page, post.id, 'archive' )
			).toHaveCount( 0 );
			await expect( row.locator( '.row-actions .edit' ) ).toHaveCount(
				0
			);
			await expect(
				row.locator( '.row-actions .inline' )
			).toHaveCount( 0 );
		} );
	}

	test( 'an archived row keeps Edit and Quick Edit while read-only is off', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Row actions kept' ),
			status: 'publish',
		} );
		created.push( { id: post.id, type: 'posts' } );
		await archivePost( requestUtils, post.id );
		await setPluginSettings( requestUtils, false );

		await admin.visitAdminPage(
			'edit.php',
			postListQuery( { postStatus: ARCHIVED_STATUS_SLUG } )
		);

		const row = rowLocator( page, post.id );
		await expect( row.locator( 'a.row-title' ) ).toHaveCount( 1 );
		await expect( row.locator( '.row-actions .edit' ) ).toHaveCount( 1 );
		await expect( row.locator( '.row-actions .inline' ) ).toHaveCount( 1 );
		await expect(
			rowActionLocator( page, post.id, 'unarchive' )
		).toHaveCount( 1 );
	} );

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: an archivable row offers Archive but not Unarchive`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const post = await seedPost( requestUtils, {
				title: uniqueTitle( `Row draft actions ${ postType.key }` ),
				status: 'draft',
				type: postType.restBase,
			} );
			created.push( { id: post.id, type: postType.restBase } );

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( { postType: postType.queryArg } )
			);

			await expect(
				rowActionLocator( page, post.id, 'archive' )
			).toHaveCount( 1 );
			await expect(
				rowActionLocator( page, post.id, 'unarchive' )
			).toHaveCount( 0 );
			await expect(
				rowLocator( page, post.id ).locator( '.row-actions .edit' )
			).toHaveCount( 1 );
		} );
	}

	test( 'archived posts are hidden from the All view', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Hidden from all' ),
			status: 'publish',
		} );
		created.push( { id: post.id, type: 'posts' } );

		await admin.visitAdminPage( 'edit.php', postListQuery() );
		await expect( rowLocator( page, post.id ) ).toBeVisible();

		await archivePost( requestUtils, post.id );

		await admin.visitAdminPage( 'edit.php', postListQuery() );
		await expect( rowLocator( page, post.id ) ).toHaveCount( 0 );
	} );
} );
