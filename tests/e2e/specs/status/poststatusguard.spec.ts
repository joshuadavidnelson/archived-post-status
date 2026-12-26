/**
 * `PostStatusGuard` corrects discussion settings when the archived status is
 * set or removed without the plugin API.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { ARCHIVED_STATUS_SLUG } from '../../config/roles';
import {
	archivePost,
	deletePosts,
	POST_TYPES,
	postState,
	rawStatusUpdate,
	seedPost,
	unarchivePost,
	uniqueTitle,
} from '../../config/seed';
import type { PostTypeUnderTest } from '../../config/seed';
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

test.describe( 'status: PostStatusGuard corrects direct status writes', () => {
	const created: CreatedPost[] = [];

	test.afterEach( async ( { requestUtils } ) => {
		await deleteCreated( requestUtils, created.splice( 0 ) );
	} );

	test( 'a bare wp_update_post() through WP-CLI gets comments and pings closed', async ( {
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Guard cli' ),
			status: 'publish',
			comment_status: 'open',
			ping_status: 'open',
		} );
		created.push( { id: post.id, type: 'posts' } );

		// A raw status write, not `wp post archive`.
		const result = await wpCli( [
			'eval',
			`wp_update_post( array( "ID" => ${ post.id }, "post_status" => "${ ARCHIVED_STATUS_SLUG }", ` +
				'"comment_status" => "open", "ping_status" => "open" ) );' +
				`clean_post_cache( ${ post.id } );` +
				`$post = get_post( ${ post.id } );` +
				'echo wp_json_encode( array( "status" => $post->post_status, ' +
				'"comment" => $post->comment_status, "ping" => $post->ping_status ) );',
		] );

		expect( result.exitCode ).toBe( 0 );
		expect( JSON.parse( result.stdout ) ).toEqual( {
			status: ARCHIVED_STATUS_SLUG,
			comment: 'closed',
			ping: 'closed',
		} );
	} );

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: a bare wp_update_post() through a web request gets the same treatment`, async ( {
			requestUtils,
		} ) => {
			const post = await seedPost( requestUtils, {
				title: uniqueTitle( `Guard web ${ postType.key }` ),
				status: 'publish',
				comment_status: 'open',
				ping_status: 'open',
				type: postType.restBase,
			} );
			created.push( { id: post.id, type: postType.restBase } );

			const after = await rawStatusUpdate( requestUtils, post.id, {
				post_status: ARCHIVED_STATUS_SLUG,
				comment_status: 'open',
				ping_status: 'open',
			} );

			expect( after.post_status ).toBe( ARCHIVED_STATUS_SLUG );
			expect( after.comment_status ).toBe( 'closed' );
			expect( after.ping_status ).toBe( 'closed' );
		} );
	}

	test( 'the bypass path writes no archive meta', async ( {
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Guard meta' ),
			status: 'publish',
			comment_status: 'open',
			ping_status: 'open',
		} );
		created.push( { id: post.id, type: 'posts' } );

		const after = await rawStatusUpdate( requestUtils, post.id, {
			post_status: ARCHIVED_STATUS_SLUG,
			comment_status: 'open',
			ping_status: 'open',
		} );

		// So unarchiving later falls back to draft with discussion closed.
		expect( after.meta.previous_status ).toBe( '' );
		expect( after.meta.archive_date ).toBe( 0 );
		expect( after.meta.archive_user ).toBe( 0 );
	} );

	test( 'a direct write to another status is left alone', async ( {
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Guard scope' ),
			status: 'publish',
			comment_status: 'open',
			ping_status: 'open',
		} );
		created.push( { id: post.id, type: 'posts' } );

		await rawStatusUpdate( requestUtils, post.id, {
			post_status: 'draft',
			comment_status: 'open',
			ping_status: 'open',
		} );

		const after = await postState( requestUtils, post.id );

		expect( after.post_status ).toBe( 'draft' );
		expect( after.comment_status ).toBe( 'open' );
		expect( after.ping_status ).toBe( 'open' );
	} );

	test( 'a legacy meta-less archived post unarchives to the draft fallback', async ( {
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Legacy fallback' ),
			status: 'publish',
			comment_status: 'open',
			ping_status: 'open',
		} );
		created.push( { id: post.id, type: 'posts' } );

		// A pre-0.4.0 archive: no archive meta.
		await rawStatusUpdate( requestUtils, post.id, {
			post_status: ARCHIVED_STATUS_SLUG,
			comment_status: 'closed',
			ping_status: 'closed',
		} );

		await unarchivePost( requestUtils, post.id );
		const after = await postState( requestUtils, post.id );

		expect( after.post_status ).toBe( 'draft' );
		expect( after.comment_status ).toBe( 'closed' );
		expect( after.ping_status ).toBe( 'closed' );
	} );

	test( 'the aps_unarchive_post_status filter moves the meta-less fallback', async ( {
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Legacy fallback filter' ),
			status: 'publish',
			comment_status: 'open',
			ping_status: 'open',
		} );
		created.push( { id: post.id, type: 'posts' } );

		await rawStatusUpdate( requestUtils, post.id, {
			post_status: ARCHIVED_STATUS_SLUG,
			comment_status: 'closed',
			ping_status: 'closed',
		} );

		// `--status` uses the `aps_unarchive_post_status` filter.
		const result = await wpCli( [
			'post',
			'unarchive',
			String( post.id ),
			'--status=pending',
		] );
		expect( result.exitCode ).toBe( 0 );

		const after = await postState( requestUtils, post.id );
		expect( after.post_status ).toBe( 'pending' );
	} );

	test( 'a trash round-trip defers the exit, then untrash concludes it cleanly', async ( {
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Guard trash round-trip' ),
			status: 'publish',
			comment_status: 'open',
			ping_status: 'open',
		} );
		created.push( { id: post.id, type: 'posts' } );

		await archivePost( requestUtils, post.id );

		// Trashing keeps the meta and leaves discussion closed.
		const trashResult = await wpCli( [
			'post',
			'delete',
			String( post.id ),
		] );
		expect( trashResult.exitCode ).toBe( 0 );
		const trashed = await postState( requestUtils, post.id );
		expect( trashed.post_status ).toBe( 'trash' );
		expect( trashed.comment_status ).toBe( 'closed' );
		expect( trashed.meta.previous_status ).toBe( 'publish' );

		// Core untrashes to draft, which ends the archive: discussion is
		// restored and the meta removed.
		const untrashResult = await wpCli( [
			'eval',
			`wp_untrash_post( ${ post.id } );`,
		] );
		expect( untrashResult.exitCode ).toBe( 0 );

		const untrashed = await postState( requestUtils, post.id );
		expect( untrashed.post_status ).toBe( 'draft' );
		expect( untrashed.comment_status ).toBe( 'open' );
		expect( untrashed.ping_status ).toBe( 'open' );
		expect( untrashed.meta.previous_status ).toBe( '' );
		expect( untrashed.meta.archive_date ).toBe( 0 );
	} );

	test( 'an out-of-band exit from the archived status restores state and clears meta', async ( {
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Guard exit' ),
			status: 'publish',
			comment_status: 'open',
			ping_status: 'open',
		} );
		created.push( { id: post.id, type: 'posts' } );

		await archivePost( requestUtils, post.id );
		const archived = await postState( requestUtils, post.id );
		expect( archived.meta.previous_status ).toBe( 'publish' );
		expect( archived.comment_status ).toBe( 'closed' );

		// A direct status write, as Bulk Edit does.
		const result = await wpCli( [
			'post',
			'update',
			String( post.id ),
			'--post_status=publish',
		] );
		expect( result.exitCode ).toBe( 0 );

		const after = await postState( requestUtils, post.id );

		expect( after.post_status ).toBe( 'publish' );
		expect( after.comment_status ).toBe( 'open' );
		expect( after.ping_status ).toBe( 'open' );
		expect( after.meta.previous_status ).toBe( '' );
		expect( after.meta.archive_date ).toBe( 0 );
		expect( after.meta.archive_user ).toBe( 0 );
	} );
} );
