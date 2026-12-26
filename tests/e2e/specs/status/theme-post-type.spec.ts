/**
 * Pins support for a post type registered by the theme.
 *
 * A theme registers its types after the plugin has registered the archived
 * status, so a supported-types list built then and kept would never hold them.
 *
 * @see tests/e2e/fixtures/aps-cpt-theme.php
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import {
	applyBulkAction,
	postListQuery,
	rowActionLocator,
	rowLocator,
	selectRows,
} from '../../config/admin';
import { ARCHIVED_STATUS_SLUG } from '../../config/roles';
import {
	deletePosts,
	postState,
	seedPost,
	uniqueTitle,
} from '../../config/seed';

test.describe( 'status: theme-registered post type', () => {
	const created: number[] = [];

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, created.splice( 0 ), 'aps_portfolio' );
	} );

	test( 'archives from the row action and unarchives in bulk', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const { id } = await seedPost( requestUtils, {
			title: uniqueTitle( 'Theme type' ),
			status: 'publish',
			type: 'aps_portfolio',
		} );
		created.push( id );

		await admin.visitAdminPage(
			'edit.php',
			postListQuery( { postType: 'aps_portfolio' } )
		);
		await rowLocator( page, id ).hover();
		await rowActionLocator( page, id, 'archive' ).click();
		await page.waitForURL( /edit\.php/ );
		expect( ( await postState( requestUtils, id ) ).post_status ).toBe(
			ARCHIVED_STATUS_SLUG
		);

		await admin.visitAdminPage(
			'edit.php',
			postListQuery( {
				postType: 'aps_portfolio',
				postStatus: ARCHIVED_STATUS_SLUG,
			} )
		);
		await selectRows( page, [ id ] );
		await applyBulkAction( page, 'unarchive' );
		expect( ( await postState( requestUtils, id ) ).post_status ).toBe(
			'publish'
		);
	} );
} );
