/**
 * `aps_archive_post()` refuses statuses outside `aps_archivable_statuses`.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import {
	FIXTURE_TOGGLES,
	resetFixtures,
	setFixtures,
} from '../../config/fixtures';
import {
	deletePosts,
	postState,
	seedPost,
	uniqueTitle,
} from '../../config/seed';
import { wpCliOk } from '../../config/wp-cli';

async function archiveViaApi(
	id: number
): Promise< { archived: boolean; status: string } > {
	const output = await wpCliOk( [
		'eval',
		`$result = aps_archive_post( ${ id } );` +
			`clean_post_cache( ${ id } );` +
			'echo wp_json_encode( array( "archived" => (bool) $result, ' +
			`"status" => get_post_status( ${ id } ) ) );`,
	] );

	return JSON.parse( output );
}

async function trash( requestUtils: RequestUtils, id: number ): Promise< void > {
	await requestUtils.rest( {
		method: 'DELETE',
		path: `/wp/v2/posts/${ id }`,
	} );
}

test.describe( 'archivable statuses', () => {
	const created: number[] = [];

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, created.splice( 0 ) );
		await resetFixtures( requestUtils, [
			FIXTURE_TOGGLES.restrictStatuses,
		] );
	} );

	test( 'a trashed post is not archived and stays in the trash', async ( {
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Archivable trashed' ),
			status: 'publish',
		} );
		created.push( post.id );
		await trash( requestUtils, post.id );

		const outcome = await archiveViaApi( post.id );

		expect( outcome ).toEqual( { archived: false, status: 'trash' } );
		expect(
			( await postState( requestUtils, post.id ) ).meta.previous_status
		).toBe( '' );
	} );

	test( 'a status removed through aps_archivable_statuses is not archived', async ( {
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Archivable restricted' ),
			status: 'draft',
		} );
		created.push( post.id );
		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.restrictStatuses ]: true,
		} );

		const outcome = await archiveViaApi( post.id );

		expect( outcome ).toEqual( { archived: false, status: 'draft' } );
		expect(
			( await postState( requestUtils, post.id ) ).meta.previous_status
		).toBe( '' );
	} );
} );
