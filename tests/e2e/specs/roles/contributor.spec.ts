/**
 * Pins what a user who cannot publish may archive and unarchive.
 *
 * Archiving a live post takes it down and unarchiving can publish one, so both
 * need the capability WordPress asks for elsewhere: `edit_published_posts` and
 * `publish_posts`. A contributor holds neither, but works freely with drafts of
 * their own.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import {
	postListQuery,
	rowActionLocator,
	rowCheckboxLocator,
	rowLocator,
} from '../../config/admin';
import {
	ARCHIVED_STATUS_SLUG,
	ROLE_USERS,
	storageStatePath,
} from '../../config/roles';
import {
	archivePost,
	deletePosts,
	postState,
	roleUserIds,
	seedPost,
	uniqueTitle,
} from '../../config/seed';
import { wpCli } from '../../config/wp-cli';

test.describe( 'roles: contributor', () => {
	test.use( { storageState: storageStatePath( 'contributor' ) } );

	const { username } = ROLE_USERS.contributor;
	const created: number[] = [];
	let author: number;

	test.beforeAll( async ( { requestUtils } ) => {
		author = ( await roleUserIds( requestUtils ) )[ username ];
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, created.splice( 0 ) );
	} );

	test( 'cannot archive their own live post', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id } = await seedPost( requestUtils, {
			title: uniqueTitle( 'Contributor live' ),
			status: 'publish',
			author,
		} );
		created.push( id );

		await admin.visitAdminPage( 'edit.php', postListQuery() );
		await expect( rowLocator( page, id ) ).toBeVisible();
		await expect( rowActionLocator( page, id, 'archive' ) ).toHaveCount(
			0
		);

		const result = await wpCli( [
			`--user=${ username }`,
			'post',
			'archive',
			String( id ),
		] );
		expect( result.exitCode ).not.toBe( 0 );
		expect( ( await postState( requestUtils, id ) ).post_status ).toBe(
			'publish'
		);
	} );

	test( 'cannot put their own post back live after it was taken down', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id } = await seedPost( requestUtils, {
			title: uniqueTitle( 'Contributor taken down' ),
			status: 'publish',
			author,
		} );
		created.push( id );
		await archivePost( requestUtils, id );

		await admin.visitAdminPage(
			'edit.php',
			postListQuery( { postStatus: ARCHIVED_STATUS_SLUG } )
		);
		await expect( rowLocator( page, id ) ).toBeVisible();
		await expect( rowActionLocator( page, id, 'unarchive' ) ).toHaveCount(
			0
		);
		await expect( rowCheckboxLocator( page, id ) ).toHaveCount( 0 );

		const result = await wpCli( [
			`--user=${ username }`,
			'post',
			'unarchive',
			String( id ),
		] );
		expect( result.exitCode ).not.toBe( 0 );
		expect( ( await postState( requestUtils, id ) ).post_status ).toBe(
			ARCHIVED_STATUS_SLUG
		);
	} );

	test( 'archives and unarchives their own draft', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id } = await seedPost( requestUtils, {
			title: uniqueTitle( 'Contributor draft' ),
			author,
		} );
		created.push( id );

		await admin.visitAdminPage( 'edit.php', postListQuery() );
		await rowLocator( page, id ).hover();
		await rowActionLocator( page, id, 'archive' ).click();
		await page.waitForURL( /edit\.php/ );
		expect( ( await postState( requestUtils, id ) ).post_status ).toBe(
			ARCHIVED_STATUS_SLUG
		);

		await admin.visitAdminPage(
			'edit.php',
			postListQuery( { postStatus: ARCHIVED_STATUS_SLUG } )
		);
		await rowLocator( page, id ).hover();
		await rowActionLocator( page, id, 'unarchive' ).click();
		await page.waitForURL( /edit\.php/ );
		expect( ( await postState( requestUtils, id ) ).post_status ).toBe(
			'draft'
		);
	} );

	test( 'cannot publish an archived draft with wp post unarchive --status', async ( {
		requestUtils,
	} ) => {
		const { id } = await seedPost( requestUtils, {
			title: uniqueTitle( 'Contributor draft to publish' ),
			author,
		} );
		created.push( id );
		await archivePost( requestUtils, id );

		const result = await wpCli( [
			`--user=${ username }`,
			'post',
			'unarchive',
			String( id ),
			'--status=publish',
		] );
		expect( result.exitCode ).not.toBe( 0 );
		expect( ( await postState( requestUtils, id ) ).post_status ).toBe(
			ARCHIVED_STATUS_SLUG
		);
	} );
} );
