/** Bulk archive and unarchive: per-item skips, notices and Undo. */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * External dependencies
 */
import type { Page } from '@playwright/test';

/**
 * Internal dependencies
 */
import { ARCHIVED_STATUS_SLUG } from '../../config/roles';
import {
	applyBulkAction,
	noticeLocator,
	noticeWith,
	postListQuery,
	selectRows,
} from '../../config/admin';
import {
	FIXTURE_TOGGLES,
	resetFixtures,
	setFixtures,
} from '../../config/fixtures';
import {
	archivePost,
	deletePosts,
	lockPost,
	POST_TYPES,
	postState,
	roleUserIds,
	seedPost,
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

/** The `invalid` bucket was removed in 0.4.0. */
async function expectNoInvalidBucket(
	page: Page,
	params: URLSearchParams
): Promise< void > {
	expect( params.has( 'invalid' ) ).toBe( false );
	await expect( noticeWith( page, /invalid/i ) ).toHaveCount( 0 );
}

/** Assert exactly one plugin skip notice, and no lock notice from core. */
async function expectSingleSkipNotice( page: Page ): Promise< void > {
	const text = await page.locator( '#wpbody-content' ).innerText();

	expect( text ).not.toMatch( /somebody is editing/i );
	expect( text.match( /\d+ posts? skipped/g ) ).toHaveLength( 1 );
}

test.describe( 'post list: bulk actions', () => {
	const created: CreatedPost[] = [];
	let strings: Awaited< ReturnType< typeof pluginStrings > >;

	test.beforeAll( async ( { requestUtils } ) => {
		strings = await pluginStrings( requestUtils );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deleteCreated( requestUtils, created.splice( 0 ) );
		await resetFixtures( requestUtils, [
			FIXTURE_TOGGLES.deniedPostId,
			FIXTURE_TOGGLES.restrictStatuses,
		] );
	} );

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: bulk Archive archives every selected post and offers Undo`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const first = await seedPost( requestUtils, {
				title: uniqueTitle( `Bulk archive one ${ postType.key }` ),
				status: 'publish',
				type: postType.restBase,
			} );
			const second = await seedPost( requestUtils, {
				title: uniqueTitle( `Bulk archive two ${ postType.key }` ),
				status: 'publish',
				type: postType.restBase,
			} );
			created.push(
				{ id: first.id, type: postType.restBase },
				{ id: second.id, type: postType.restBase }
			);

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( { postType: postType.queryArg } )
			);
			await selectRows( page, [ first.id, second.id ] );
			const params = await applyBulkAction( page, 'archive' );

			await expect(
				noticeWith( page, strings.archived_notice_many )
			).toBeVisible();
			expect( params.get( 'archived' ) ).toBe( '2' );
			// Ids arrive in list-table order.
			expect(
				params.get( 'ids' )?.split( ',' ).map( Number ).sort()
			).toEqual( [ first.id, second.id ].sort() );
			expect( params.has( 'aps_skipped' ) ).toBe( false );
			await expectNoInvalidBucket( page, params );

			for ( const id of [ first.id, second.id ] ) {
				expect(
					( await postState( requestUtils, id ) ).post_status
				).toBe( ARCHIVED_STATUS_SLUG );
			}

			const undo = noticeLocator( page ).getByRole( 'link', {
				name: strings.undo_label,
			} );
			await expect( undo ).toBeVisible();

			await Promise.all( [
				page.waitForURL( /edit\.php/ ),
				undo.click(),
			] );

			await expect(
				noticeWith( page, strings.unarchived_notice_many )
			).toBeVisible();

			for ( const id of [ first.id, second.id ] ) {
				expect(
					( await postState( requestUtils, id ) ).post_status
				).toBe( 'publish' );
			}
		} );
	}

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: bulk Unarchive restores every selected post`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const published = await seedPost( requestUtils, {
				title: uniqueTitle( `Bulk unarchive publish ${ postType.key }` ),
				status: 'publish',
				type: postType.restBase,
			} );
			const draft = await seedPost( requestUtils, {
				title: uniqueTitle( `Bulk unarchive draft ${ postType.key }` ),
				status: 'draft',
				type: postType.restBase,
			} );
			created.push(
				{ id: published.id, type: postType.restBase },
				{ id: draft.id, type: postType.restBase }
			);

			await archivePost( requestUtils, published.id );
			await archivePost( requestUtils, draft.id );

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( {
					postType: postType.queryArg,
					postStatus: ARCHIVED_STATUS_SLUG,
				} )
			);
			await selectRows( page, [ published.id, draft.id ] );
			const params = await applyBulkAction( page, 'unarchive' );

			await expect(
				noticeWith( page, strings.unarchived_notice_many )
			).toBeVisible();
			expect( params.get( 'unarchived' ) ).toBe( '2' );
			await expectNoInvalidBucket( page, params );

			expect(
				( await postState( requestUtils, published.id ) ).post_status
			).toBe( 'publish' );
			expect(
				( await postState( requestUtils, draft.id ) ).post_status
			).toBe( 'draft' );
		} );
	}

	test( 'a post locked by another user lands in the locked bucket', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const free = await seedPost( requestUtils, {
			title: uniqueTitle( 'Bulk lock free' ),
			status: 'publish',
		} );
		const locked = await seedPost( requestUtils, {
			title: uniqueTitle( 'Bulk lock held' ),
			status: 'publish',
		} );
		created.push(
			{ id: free.id, type: 'posts' },
			{ id: locked.id, type: 'posts' }
		);

		const users = await roleUserIds( requestUtils );

		await admin.visitAdminPage( 'edit.php', postListQuery() );
		await selectRows( page, [ free.id, locked.id ] );

		// Lock after selecting: core hides the checkbox on locked rows.
		await lockPost( requestUtils, locked.id, users.aps_editor );

		const params = await applyBulkAction( page, 'archive' );

		await expect(
			noticeWith( page, strings.archived_notice_one )
		).toBeVisible();
		await expect(
			noticeWith( page, strings.skipped_locked_one )
		).toBeVisible();
		await expectSingleSkipNotice( page );
		expect( params.get( 'archived' ) ).toBe( '1' );
		expect( params.get( 'aps_locked' ) ).toBe( '1' );
		expect( params.get( 'aps_skipped' ) ).toBe( '1' );
		await expectNoInvalidBucket( page, params );

		expect( ( await postState( requestUtils, free.id ) ).post_status ).toBe(
			ARCHIVED_STATUS_SLUG
		);
		expect(
			( await postState( requestUtils, locked.id ) ).post_status
		).toBe( 'publish' );
	} );

	test( "core's Bulk Edit skip count renders no plugin notice", async ( {
		admin,
		page,
	} ) => {
		// The redirect shape core's Bulk Edit produces.
		await admin.visitAdminPage( 'edit.php', 'updated=0&skipped=1&locked=1' );

		await expect( page.locator( '#the-list' ) ).toBeVisible();
		await expect( noticeWith( page, /skipped/ ) ).toHaveCount( 0 );
	} );

	test( 'a post the user cannot archive lands in the denied bucket', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const allowed = await seedPost( requestUtils, {
			title: uniqueTitle( 'Bulk denied allowed' ),
			status: 'publish',
		} );
		const denied = await seedPost( requestUtils, {
			title: uniqueTitle( 'Bulk denied blocked' ),
			status: 'publish',
		} );
		created.push(
			{ id: allowed.id, type: 'posts' },
			{ id: denied.id, type: 'posts' }
		);

		// Denying one post lets the screen-level check pass.
		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.deniedPostId ]: denied.id,
		} );

		await admin.visitAdminPage( 'edit.php', postListQuery() );
		await selectRows( page, [ allowed.id, denied.id ] );
		const params = await applyBulkAction( page, 'archive' );

		await expect(
			noticeWith( page, strings.archived_notice_one )
		).toBeVisible();
		await expect(
			noticeWith( page, strings.skipped_denied_one )
		).toBeVisible();
		expect( params.get( 'archived' ) ).toBe( '1' );
		expect( params.get( 'denied' ) ).toBe( '1' );
		expect( params.get( 'aps_skipped' ) ).toBe( '1' );
		await expectNoInvalidBucket( page, params );

		expect(
			( await postState( requestUtils, allowed.id ) ).post_status
		).toBe( ARCHIVED_STATUS_SLUG );
		expect(
			( await postState( requestUtils, denied.id ) ).post_status
		).toBe( 'publish' );
	} );

	test( 'a post whose status is not archivable lands in the wrong_status bucket', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const published = await seedPost( requestUtils, {
			title: uniqueTitle( 'Bulk status publish' ),
			status: 'publish',
		} );
		const draft = await seedPost( requestUtils, {
			title: uniqueTitle( 'Bulk status draft' ),
			status: 'draft',
		} );
		created.push(
			{ id: published.id, type: 'posts' },
			{ id: draft.id, type: 'posts' }
		);

		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.restrictStatuses ]: true,
		} );

		await admin.visitAdminPage( 'edit.php', postListQuery() );
		await selectRows( page, [ published.id, draft.id ] );
		const params = await applyBulkAction( page, 'archive' );

		await expect(
			noticeWith( page, strings.archived_notice_one )
		).toBeVisible();
		await expect(
			noticeWith( page, strings.skipped_wrong_status_one )
		).toBeVisible();
		expect( params.get( 'archived' ) ).toBe( '1' );
		expect( params.get( 'wrong_status' ) ).toBe( '1' );
		expect( params.get( 'aps_skipped' ) ).toBe( '1' );
		await expectNoInvalidBucket( page, params );

		expect(
			( await postState( requestUtils, draft.id ) ).post_status
		).toBe( 'draft' );
	} );

	test( 'the aggregate skipped count is the sum of every bucket', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const ok = await seedPost( requestUtils, {
			title: uniqueTitle( 'Bulk mixed ok' ),
			status: 'publish',
		} );
		const locked = await seedPost( requestUtils, {
			title: uniqueTitle( 'Bulk mixed locked' ),
			status: 'publish',
		} );
		const denied = await seedPost( requestUtils, {
			title: uniqueTitle( 'Bulk mixed denied' ),
			status: 'publish',
		} );
		const missing = await seedPost( requestUtils, {
			title: uniqueTitle( 'Bulk mixed missing' ),
			status: 'publish',
		} );
		created.push(
			{ id: ok.id, type: 'posts' },
			{ id: locked.id, type: 'posts' },
			{ id: denied.id, type: 'posts' }
		);

		const users = await roleUserIds( requestUtils );
		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.deniedPostId ]: denied.id,
		} );

		await admin.visitAdminPage( 'edit.php', postListQuery() );
		await selectRows( page, [ ok.id, locked.id, denied.id, missing.id ] );

		// Change the posts after selecting, before applying.
		await lockPost( requestUtils, locked.id, users.aps_editor );
		await deletePosts( requestUtils, [ missing.id ] );

		const params = await applyBulkAction( page, 'archive' );

		expect( params.get( 'archived' ) ).toBe( '1' );
		expect( params.get( 'aps_locked' ) ).toBe( '1' );
		expect( params.get( 'denied' ) ).toBe( '1' );
		expect( params.get( 'not_found' ) ).toBe( '1' );
		expect( params.get( 'aps_skipped' ) ).toBe( '3' );
		expect( params.get( 'wrong_status' ) ).toBeNull();

		await expect(
			noticeWith( page, strings.skipped_mixed_three )
		).toBeVisible();
		await expectSingleSkipNotice( page );
		await expectNoInvalidBucket( page, params );
	} );

	test( 'Undo after a mixed batch restores only the items that were actually archived', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const first = await seedPost( requestUtils, {
			title: uniqueTitle( 'Bulk undo mixed first' ),
			status: 'publish',
		} );
		const second = await seedPost( requestUtils, {
			title: uniqueTitle( 'Bulk undo mixed second' ),
			status: 'publish',
		} );
		const denied = await seedPost( requestUtils, {
			title: uniqueTitle( 'Bulk undo mixed denied' ),
			status: 'publish',
		} );
		created.push(
			{ id: first.id, type: 'posts' },
			{ id: second.id, type: 'posts' },
			{ id: denied.id, type: 'posts' }
		);

		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.deniedPostId ]: denied.id,
		} );

		await admin.visitAdminPage( 'edit.php', postListQuery() );
		await selectRows( page, [ first.id, second.id, denied.id ] );
		const params = await applyBulkAction( page, 'archive' );

		expect( params.get( 'archived' ) ).toBe( '2' );
		expect( params.get( 'denied' ) ).toBe( '1' );
		expect( params.get( 'aps_skipped' ) ).toBe( '1' );

		expect(
			( await postState( requestUtils, first.id ) ).post_status
		).toBe( ARCHIVED_STATUS_SLUG );
		expect(
			( await postState( requestUtils, second.id ) ).post_status
		).toBe( ARCHIVED_STATUS_SLUG );
		expect(
			( await postState( requestUtils, denied.id ) ).post_status
		).toBe( 'publish' );

		const undo = noticeLocator( page ).getByRole( 'link', {
			name: strings.undo_label,
		} );
		await expect( undo ).toBeVisible();

		const undoHref = await undo.getAttribute( 'href' );
		if ( ! undoHref ) {
			throw new Error( 'The Undo link had no href.' );
		}
		const idsParam = new URL( undoHref, page.url() ).searchParams.get(
			'ids'
		);
		if ( ! idsParam ) {
			throw new Error( 'The Undo link had no "ids" query arg.' );
		}
		const undoIds = idsParam
			.split( ',' )
			.map( Number )
			.sort( ( a, b ) => a - b );
		expect( undoIds ).toEqual(
			[ first.id, second.id ].sort( ( a, b ) => a - b )
		);

		await Promise.all( [ page.waitForURL( /edit\.php/ ), undo.click() ] );

		await expect(
			noticeWith( page, strings.unarchived_notice_many )
		).toBeVisible();

		expect(
			( await postState( requestUtils, first.id ) ).post_status
		).toBe( 'publish' );
		expect(
			( await postState( requestUtils, second.id ) ).post_status
		).toBe( 'publish' );

		expect(
			( await postState( requestUtils, denied.id ) ).post_status
		).toBe( 'publish' );
	} );
} );
