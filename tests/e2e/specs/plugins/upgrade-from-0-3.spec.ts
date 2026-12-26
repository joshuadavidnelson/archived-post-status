/**
 * Pins what a site sees when it updates from 0.3.13 to this version.
 *
 * Each test archives content while the real 0.3.13 code is running, switches to
 * the plugin under test, and then works with that content. Seeding "legacy"
 * posts from this version instead would only prove that it can read its own
 * idea of what 0.3.13 wrote.
 *
 * The recurring risk is a lockout: 0.3.13 could archive more post types than
 * this version and recorded no archive metadata, so an archived post could end
 * up neither editable nor restorable.
 *
 * @see tests/e2e/fixtures/aps-legacy-release.php
 */

/**
 * External dependencies
 */
import type { Admin, RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import {
	editUrl,
	noticeWith,
	postListQuery,
	rowActionLocator,
	rowLocator,
} from '../../config/admin';
import {
	FIXTURE_TOGGLES,
	resetFixtures,
	setFixtures,
} from '../../config/fixtures';
import { ARCHIVED_STATUS_SLUG } from '../../config/roles';
import {
	deletePosts,
	postState,
	resetPluginSettings,
	seedPost,
	uniqueTitle,
} from '../../config/seed';
import type { RestBase } from '../../config/seed';
import { pluginStrings } from '../../config/strings';
import { wpCliOk } from '../../config/wp-cli';

/**
 * Post types archivable on 0.3.13. Only `aps_internal_doc` stops being
 * archivable with this version, so only it is left editable while archived.
 */
const TYPES: Array< {
	restBase: RestBase;
	postType: string;
	label: string;
	locked: boolean;
} > = [
	{ restBase: 'posts', postType: 'post', label: 'Post', locked: true },
	{
		restBase: 'aps_portfolio',
		postType: 'aps_portfolio',
		label: 'Theme post type',
		locked: true,
	},
	{
		restBase: 'aps_internal_doc',
		postType: 'aps_internal_doc',
		label: 'Non-public post type',
		locked: false,
	},
];

/**
 * Archive a post the way a 0.3.13 user does: "Archived" in Quick Edit's status
 * dropdown.
 *
 * @param admin    Admin utils.
 * @param page     Page under test.
 * @param id       Post id.
 * @param postType Post type slug.
 */
async function archiveWithQuickEdit(
	admin: Admin,
	page: Page,
	id: number,
	postType: string
): Promise< void > {
	await admin.visitAdminPage( 'edit.php', postListQuery( { postType } ) );
	await rowLocator( page, id ).hover();
	await rowLocator( page, id ).locator( 'button.editinline' ).click();

	const form = page.locator( `#edit-${ id }` );
	await form
		.locator( 'select[name="_status"]' )
		.selectOption( ARCHIVED_STATUS_SLUG );
	await form.locator( 'button.save' ).click();

	await expect( rowLocator( page, id ) ).toHaveClass( /status-archive/ );
}

/**
 * Switch the site to 0.3.13, forgetting that a newer version ever ran.
 *
 * @param requestUtils Admin request utils.
 */
async function installLegacyRelease(
	requestUtils: RequestUtils
): Promise< void > {
	await setFixtures( requestUtils, {
		[ FIXTURE_TOGGLES.legacyRelease ]: true,
	} );
	await wpCliOk( [
		'eval',
		"delete_option( 'archived_post_status_version' ); delete_option( 'archived_post_status_previous_version' ); echo ARCHIVED_POST_STATUS_VERSION;",
	] ).then( ( version ) => expect( version ).toBe( '0.3.13' ) );
}

/**
 * Update the site to the plugin under test.
 *
 * @param requestUtils Admin request utils.
 */
async function upgrade( requestUtils: RequestUtils ): Promise< void > {
	await resetFixtures( requestUtils, [ FIXTURE_TOGGLES.legacyRelease ] );
}

test.describe( 'plugin: upgrading from 0.3.13', () => {
	let created: Array< { id: number; type: RestBase } > = [];

	/**
	 * Publish a post on 0.3.13, archive it there, and update.
	 *
	 * @param fixtures              Test fixtures.
	 * @param fixtures.admin        Admin utils.
	 * @param fixtures.page         Page under test.
	 * @param fixtures.requestUtils Admin request utils.
	 * @param type                  Post type to archive.
	 */
	async function upgradeWithArchived(
		{
			admin,
			page,
			requestUtils,
		}: { admin: Admin; page: Page; requestUtils: RequestUtils },
		type: ( typeof TYPES )[ number ]
	): Promise< number > {
		await installLegacyRelease( requestUtils );

		const { id } = await seedPost( requestUtils, {
			title: uniqueTitle( `Archived on 0.3.13 ${ type.label }` ),
			status: 'publish',
			type: type.restBase,
		} );
		created.push( { id, type: type.restBase } );
		await archiveWithQuickEdit( admin, page, id, type.postType );

		await upgrade( requestUtils );

		return id;
	}

	test.afterEach( async ( { requestUtils } ) => {
		await resetFixtures( requestUtils, [
			FIXTURE_TOGGLES.legacyRelease,
			FIXTURE_TOGGLES.readOnlyFilter,
		] );
		await resetPluginSettings( requestUtils );
		for ( const { id, type } of created ) {
			await deletePosts( requestUtils, [ id ], type );
		}
		created = [];
	} );

	for ( const type of TYPES ) {
		test( `${ type.label }: archived on 0.3.13, is ${
			type.locked ? 'locked' : 'editable'
		} and can be unarchived`, async ( { admin, page, requestUtils } ) => {
			const id = await upgradeWithArchived(
				{ admin, page, requestUtils },
				type
			);

			const response = await page.goto( editUrl( id ) );
			expect( response?.status() ).toBe( type.locked ? 500 : 200 );

			await admin.visitAdminPage(
				'edit.php',
				postListQuery( {
					postType: type.postType,
					postStatus: ARCHIVED_STATUS_SLUG,
				} )
			);
			await expect( rowActionLocator( page, id, 'edit' ) ).toHaveCount(
				type.locked ? 0 : 1
			);
			await rowLocator( page, id ).hover();
			await rowActionLocator( page, id, 'unarchive' ).click();

			const { unarchived_notice_one: notice } =
				await pluginStrings( requestUtils );
			await expect( noticeWith( page, notice ) ).toBeVisible();

			// 0.3.13 recorded no previous status to go back to.
			expect( ( await postState( requestUtils, id ) ).post_status ).toBe(
				'draft'
			);
		} );
	}

	test( 'a post archived on 0.3.13 reads "Archived" in the Archived column', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const id = await upgradeWithArchived(
			{ admin, page, requestUtils },
			TYPES[ 0 ]
		);
		const { archived_column_label: label } =
			await pluginStrings( requestUtils );

		await admin.visitAdminPage(
			'edit.php',
			postListQuery( { postStatus: ARCHIVED_STATUS_SLUG } )
		);

		await expect(
			rowLocator( page, id ).locator( '.column-aps_archived' )
		).toHaveText( label );
	} );

	test( 'a post archived on 0.3.13 stays hidden from visitors', async ( {
		admin,
		browser,
		page,
		requestUtils,
	} ) => {
		const id = await upgradeWithArchived(
			{ admin, page, requestUtils },
			TYPES[ 0 ]
		);

		const visitor = await browser.newContext( {
			storageState: { cookies: [], origins: [] },
		} );
		const response = await visitor.request.get(
			new URL( `/?p=${ id }`, page.url() ).href
		);
		expect( response.status() ).toBe( 404 );
		await visitor.close();
	} );

	test( 'a site that turned read-only off on 0.3.13 can still edit its archived posts', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		// The filter 0.3.x documented, at the default priority.
		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.readOnlyFilter ]: 1,
		} );
		const id = await upgradeWithArchived(
			{ admin, page, requestUtils },
			TYPES[ 0 ]
		);

		const response = await page.goto( editUrl( id ) );
		expect( response?.status() ).toBe( 200 );

		await admin.visitAdminPage(
			'edit.php',
			postListQuery( { postStatus: ARCHIVED_STATUS_SLUG } )
		);
		await expect( rowActionLocator( page, id, 'edit' ) ).toHaveCount( 1 );
	} );

	test( 'the first admin request after updating records where the site came from', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await upgradeWithArchived( { admin, page, requestUtils }, TYPES[ 0 ] );

		await admin.visitAdminPage( 'index.php' );

		expect(
			await wpCliOk( [
				'option',
				'get',
				'archived_post_status_previous_version',
			] )
		).toBe( 'pre-0.4.0' );
	} );
} );
