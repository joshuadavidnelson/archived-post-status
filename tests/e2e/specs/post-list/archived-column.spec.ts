/** The Archived column: who archived the post, when, and sorting by date. */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { ARCHIVED_STATUS_SLUG } from '../../config/roles';
import { postListQuery, rowLocator } from '../../config/admin';
import {
	FIXTURE_TOGGLES,
	resetFixtures,
	setFixtures,
} from '../../config/fixtures';
import {
	archivePost,
	deletePosts,
	POST_TYPES,
	postState,
	seedPost,
	setArchiveMeta,
	uniqueTitle,
} from '../../config/seed';
import type { PostTypeUnderTest } from '../../config/seed';
import { pluginStrings } from '../../config/strings';
import { wpCli } from '../../config/wp-cli';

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

async function deleteCreatedUsers(
	requestUtils: Parameters< typeof deletePosts >[ 0 ],
	userIds: number[]
): Promise< void > {
	await Promise.all(
		userIds.map( async ( id ) => {
			try {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `/wp/v2/users/${ id }`,
					params: { force: true, reassign: 1 },
				} );
			} catch {
			}
		} )
	);
}

let usernameCounter = 0;

/** A username unique across runs that WP-CLI accepts unquoted. */
function uniqueUsername( prefix: string ): string {
	usernameCounter += 1;

	return `${ prefix }_${ Date.now().toString( 36 ) }_${ usernameCounter }`;
}

const COLUMN_KEY = 'aps_archived';

/** 2001-09-09 01:46:40 UTC. */
const FIXED_TIMESTAMP = 1_000_000_000;

/** `FIXED_TIMESTAMP` in the stock date format. */
const FIXED_TIMESTAMP_DISPLAY = 'September 9, 2001 at 1:46 am';

const ARCHIVED_VIEW = postListQuery( { postStatus: ARCHIVED_STATUS_SLUG } );

test.describe( 'post list: archived column', () => {
	const created: CreatedPost[] = [];
	const createdUsers: number[] = [];
	let strings: Awaited< ReturnType< typeof pluginStrings > >;

	test.beforeAll( async ( { requestUtils } ) => {
		strings = await pluginStrings( requestUtils );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deleteCreated( requestUtils, created.splice( 0 ) );
		await deleteCreatedUsers( requestUtils, createdUsers.splice( 0 ) );
		await resetFixtures( requestUtils, [
			FIXTURE_TOGGLES.disableArchiveMeta,
		] );
	} );

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: the column is registered on the archived view and absent from All`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const post = await seedPost( requestUtils, {
				title: uniqueTitle( `Column visibility ${ postType.key }` ),
				status: 'publish',
				type: postType.restBase,
			} );
			created.push( { id: post.id, type: postType.restBase } );

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( { postType: postType.queryArg } )
			);
			await expect(
				page.locator( `th#${ COLUMN_KEY }` )
			).toHaveCount( 0 );

			await archivePost( requestUtils, post.id );

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( {
					postType: postType.queryArg,
					postStatus: ARCHIVED_STATUS_SLUG,
				} )
			);
			await expect( page.locator( `th#${ COLUMN_KEY }` ) ).toContainText(
				strings.archived_column_label
			);
		} );
	}

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: the cell attributes the archive to the user and shows the date`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			// The expected date assumes stock formatting.
			const settings = await requestUtils.rest< {
				date_format: string;
				time_format: string;
				timezone: string;
			} >( { path: '/wp/v2/settings' } );
			expect( settings.date_format ).toBe( 'F j, Y' );
			expect( settings.time_format ).toBe( 'g:i a' );
			expect( settings.timezone ).toBe( '' );

			const post = await seedPost( requestUtils, {
				title: uniqueTitle( `Column attribution ${ postType.key }` ),
				status: 'publish',
				type: postType.restBase,
			} );
			created.push( { id: post.id, type: postType.restBase } );

			const archived = await archivePost( requestUtils, post.id );
			expect( archived.meta.archive_user ).toBeGreaterThan( 0 );

			await setArchiveMeta( requestUtils, post.id, {
				archive_date: FIXED_TIMESTAMP,
			} );

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( {
					postType: postType.queryArg,
					postStatus: ARCHIVED_STATUS_SLUG,
				} )
			);

			const cell = rowLocator( page, post.id ).locator(
				`td.column-${ COLUMN_KEY }`
			);

			await expect( cell ).toContainText(
				strings.attribution_template.replace( '%1$s', 'admin' )
			);
			await expect( cell.locator( '.aps-archive-datetime' ) ).toHaveText(
				FIXED_TIMESTAMP_DISPLAY
			);
		} );
	}

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: the column is absent when archive meta is disabled`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			await setFixtures( requestUtils, {
				[ FIXTURE_TOGGLES.disableArchiveMeta ]: true,
			} );

			const post = await seedPost( requestUtils, {
				title: uniqueTitle( `Column disabled ${ postType.key }` ),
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

			await expect( rowLocator( page, post.id ) ).toBeVisible();
			await expect( page.locator( `th#${ COLUMN_KEY }` ) ).toHaveCount( 0 );
			await expect( page.locator( 'th#date' ) ).toHaveCount( 1 );
		} );
	}

	test( 'a post archived by anonymous WP-CLI is attributed to "system"', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Column system' ),
			status: 'publish',
		} );
		created.push( { id: post.id, type: 'posts' } );

		// No --user, so the archive user is recorded as 0.
		const cli = await wpCli( [ 'post', 'archive', String( post.id ) ] );
		expect( cli.exitCode ).toBe( 0 );

		const state = await postState( requestUtils, post.id );
		expect( state.post_status ).toBe( ARCHIVED_STATUS_SLUG );
		expect( state.meta.archive_user ).toBe( 0 );
		expect( state.meta.archive_date ).toBeGreaterThan( 0 );

		await admin.visitAdminPage( 'edit.php', ARCHIVED_VIEW );

		const cell = rowLocator( page, post.id ).locator(
			`td.column-${ COLUMN_KEY }`
		);

		await expect( cell ).toContainText(
			strings.attribution_template.replace(
				'%1$s',
				strings.system_attribution
			)
		);
		await expect( cell.locator( '.aps-archive-datetime' ) ).not.toBeEmpty();
	} );

	test( 'a post archived by a user whose account was later deleted is attributed to "Unknown"', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Column deleted user' ),
			status: 'publish',
		} );
		created.push( { id: post.id, type: 'posts' } );

		const username = uniqueUsername( 'aps_e2e_doomed' );
		const doomed = await requestUtils.createUser( {
			username,
			email: `${ username }@example.com`,
			password: 'aps-e2e-doomed-password',
			roles: [ 'administrator' ],
		} );
		createdUsers.push( doomed.id );

		const cli = await wpCli( [
			`--user=${ doomed.id }`,
			'post',
			'archive',
			String( post.id ),
		] );
		expect( cli.exitCode ).toBe( 0 );

		const archived = await postState( requestUtils, post.id );
		expect( archived.post_status ).toBe( ARCHIVED_STATUS_SLUG );
		expect( archived.meta.archive_user ).toBe( doomed.id );

		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/users/${ doomed.id }`,
			params: { force: true, reassign: 1 },
		} );

		await admin.visitAdminPage( 'edit.php', ARCHIVED_VIEW );

		const cell = rowLocator( page, post.id ).locator(
			`td.column-${ COLUMN_KEY }`
		);

		await expect( cell ).toContainText(
			strings.attribution_template.replace(
				'%1$s',
				strings.unknown_attribution
			)
		);
		await expect( cell.locator( '.aps-archive-datetime' ) ).not.toBeEmpty();
	} );

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: the column sorts by archive date and the order flips on a second click`, async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const older = await seedPost( requestUtils, {
				title: uniqueTitle( `Column sort older ${ postType.key }` ),
				status: 'publish',
				type: postType.restBase,
			} );
			const newer = await seedPost( requestUtils, {
				title: uniqueTitle( `Column sort newer ${ postType.key }` ),
				status: 'publish',
				type: postType.restBase,
			} );
			created.push(
				{ id: older.id, type: postType.restBase },
				{ id: newer.id, type: postType.restBase }
			);

			await archivePost( requestUtils, older.id );
			await archivePost( requestUtils, newer.id );

			await setArchiveMeta( requestUtils, older.id, {
				archive_date: FIXED_TIMESTAMP,
			} );
			await setArchiveMeta( requestUtils, newer.id, {
				archive_date: FIXED_TIMESTAMP + 3600,
			} );

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( {
					postType: postType.queryArg,
					postStatus: ARCHIVED_STATUS_SLUG,
				} )
			);

			const rowIds = async () =>
				page
					.locator( '#the-list tr' )
					.evaluateAll( ( rows ) => rows.map( ( row ) => row.id ) );

			const sortLink = page.locator( `th#${ COLUMN_KEY } a` );

			await Promise.all( [
				page.waitForURL( /orderby=aps_archived/ ),
				sortLink.click(),
			] );
			expect( await rowIds() ).toEqual( [
				`post-${ older.id }`,
				`post-${ newer.id }`,
			] );

			await Promise.all( [
				page.waitForURL( /order=desc/ ),
				page.locator( `th#${ COLUMN_KEY } a` ).click(),
			] );
			expect( await rowIds() ).toEqual( [
				`post-${ newer.id }`,
				`post-${ older.id }`,
			] );
		} );
	}
} );
