/**
 * External dependencies
 */
import { request } from '@playwright/test';
import type { FullConfig } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { resetFixtures } from './fixtures';
import {
	ADMIN_STORAGE_STATE,
	ARCHIVED_STATUS_SLUG,
	PLUGIN_SLUG,
} from './roles';
import { POST_TYPES, resetPluginSettings } from './seed';

/** Stops the sweep if a delete never takes effect. */
const MAX_SWEEP_PAGES = 50;

/**
 * Force-delete archived posts, which upstream's `deleteAllPosts()` and
 * `deleteAllPages()` skip.
 */
async function deleteAllArchived(
	requestUtils: RequestUtils,
	postType: string
): Promise< void > {
	for ( let page = 0; page < MAX_SWEEP_PAGES; page++ ) {
		const archived: Array< { id: number } > = await requestUtils.rest( {
			path: `/wp/v2/${ postType }`,
			params: {
				status: ARCHIVED_STATUS_SLUG,
				per_page: 100,
				context: 'edit',
			},
		} );

		if ( ! archived.length ) {
			return;
		}

		await Promise.all(
			archived.map( ( post ) =>
				requestUtils.rest( {
					method: 'DELETE',
					path: `/wp/v2/${ postType }/${ post.id }`,
					params: { force: true },
				} )
			)
		);
	}

	throw new Error(
		`Failed to clear "${ ARCHIVED_STATUS_SLUG }" ${ postType } after ${ MAX_SWEEP_PAGES } passes.`
	);
}

/**
 * Sign in as admin, activate the plugin, and clear content, settings and
 * fixture toggles left by an earlier run.
 */
async function globalSetup( config: FullConfig ): Promise< void > {
	const { baseURL } = config.projects[ 0 ].use;

	const requestContext = await request.newContext( { baseURL } );
	const requestUtils = new RequestUtils( requestContext, {
		baseURL,
		storageStatePath: ADMIN_STORAGE_STATE,
	} );

	await requestUtils.setupRest();

	// Before the sweep: the archived status only exists while the plugin runs.
	await requestUtils.activatePlugin( PLUGIN_SLUG );

	await requestUtils.deleteAllPosts();
	await requestUtils.deleteAllPages();
	for ( const { restBase } of POST_TYPES ) {
		await deleteAllArchived( requestUtils, restBase );
	}

	await resetPluginSettings( requestUtils );
	await resetFixtures( requestUtils );

	await requestContext.dispose();
}

export default globalSetup;
