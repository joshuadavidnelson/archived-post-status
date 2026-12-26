/**
 * With read-only mode on (the default), an archived post cannot be opened in
 * the editor, but can still be unarchived.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { ARCHIVED_STATUS_SLUG, storageStatePath } from '../../config/roles';
import {
	editUrl,
	postListQuery,
	rowActionLocator,
	rowLocator,
} from '../../config/admin';
import {
	archivePost,
	deletePosts,
	POST_TYPES,
	postState,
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

test.describe( 'editor: read-only guard', () => {
	const created: CreatedPost[] = [];
	let READ_ONLY_MESSAGE: string;

	test.beforeAll( async ( { requestUtils } ) => {
		( { read_only_message: READ_ONLY_MESSAGE } = await pluginStrings(
			requestUtils
		) );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deleteCreated( requestUtils, created.splice( 0 ) );
	} );

	test( 'opening an archived post in the editor is blocked with the exact message', async ( {
		page,
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Read only blocked' ),
			status: 'publish',
		} );
		created.push( { id: post.id, type: 'posts' } );
		await archivePost( requestUtils, post.id );

		const response = await page.goto( editUrl( post.id ) );

		expect( response?.status() ).toBe( 500 );
		await expect( page.locator( 'body' ) ).toContainText(
			READ_ONLY_MESSAGE
		);
	} );

	test( 'a non-archived post still opens in the editor', async ( {
		page,
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Read only allowed' ),
			status: 'draft',
		} );
		created.push( { id: post.id, type: 'posts' } );

		const response = await page.goto( editUrl( post.id ) );

		expect( response?.status() ).toBe( 200 );
		await expect( page.locator( 'body' ) ).not.toContainText(
			READ_ONLY_MESSAGE
		);
	} );

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: the post-save round trip lands on the list table`, async ( {
			page,
			requestUtils,
		} ) => {
			const post = await seedPost( requestUtils, {
				title: uniqueTitle( `Read only save ${ postType.key }` ),
				status: 'publish',
				type: postType.restBase,
			} );
			created.push( { id: post.id, type: postType.restBase } );
			await archivePost( requestUtils, post.id );

			// Where WordPress redirects after a save.
			await page.goto( `${ editUrl( post.id ) }&message=1` );

			const url = new URL( page.url() );
			expect( url.pathname ).toContain( '/wp-admin/edit.php' );
			expect( url.searchParams.get( 'post_type' ) ).toBe(
				'post' === postType.key ? null : postType.queryArg
			);
			await expect( page.locator( 'body' ) ).not.toContainText(
				READ_ONLY_MESSAGE
			);
		} );
	}

	test( 'action=unarchive is never blocked by the guard', async ( {
		page,
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Read only unarchive' ),
			status: 'publish',
		} );
		created.push( { id: post.id, type: 'posts' } );
		await archivePost( requestUtils, post.id );

		// Past the guard, the missing nonce fails core's own check.
		await page.goto( editUrl( post.id, 'unarchive' ) );
		await expect( page.locator( 'body' ) ).not.toContainText(
			READ_ONLY_MESSAGE
		);
		expect( ( await postState( requestUtils, post.id ) ).post_status ).toBe(
			ARCHIVED_STATUS_SLUG
		);

		await page.goto(
			`/wp-admin/edit.php?${ postListQuery( {
				postStatus: ARCHIVED_STATUS_SLUG,
			} ) }`
		);
		await rowLocator( page, post.id ).hover();
		const href = await rowActionLocator(
			page,
			post.id,
			'unarchive'
		).getAttribute( 'href' );

		await page.goto( href as string );

		await expect( page.locator( 'body' ) ).not.toContainText(
			READ_ONLY_MESSAGE
		);
		expect( ( await postState( requestUtils, post.id ) ).post_status ).toBe(
			'publish'
		);
	} );

	test.describe( 'as a user who cannot view the post', () => {
		test.use( { storageState: storageStatePath( 'subscriber' ) } );

		test( 'opening an archived post in the editor shows core\'s denial, not the read-only message', async ( {
			page,
			requestUtils,
		} ) => {
			const post = await seedPost( requestUtils, {
				title: uniqueTitle( 'Read only non-disclosure' ),
				status: 'publish',
			} );
			created.push( { id: post.id, type: 'posts' } );
			await archivePost( requestUtils, post.id );

			await page.goto( editUrl( post.id ) );

			await expect( page.locator( 'body' ) ).toContainText(
				'Sorry, you are not allowed to edit this item.'
			);
			await expect( page.locator( 'body' ) ).not.toContainText(
				READ_ONLY_MESSAGE
			);
		} );
	} );
} );
