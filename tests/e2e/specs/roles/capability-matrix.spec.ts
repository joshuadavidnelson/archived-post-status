/**
 * What each role can do with its own posts, other people's posts, and with the
 * capability filters on.
 */

/**
 * External dependencies
 */
import type { Page } from '@playwright/test';

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import {
	ARCHIVED_STATUS_SLUG,
	ROLE_USERS,
	storageStatePath,
} from '../../config/roles';
import {
	editUrl,
	POST_TITLE,
	postListQuery,
	rowActionLocator,
	rowCheckboxLocator,
	rowLocator,
} from '../../config/admin';
import {
	FIXTURE_TOGGLES,
	resetFixtures,
	setFixtures,
} from '../../config/fixtures';
import {
	archivePost,
	deletePosts,
	POST_TYPES,
	roleUserIds,
	seedPost,
	uniqueTitle,
} from '../../config/seed';
import type { PostTypeUnderTest } from '../../config/seed';
import { pluginStrings } from '../../config/strings';

let READ_ONLY_MESSAGE: string;

/** Core's own denial from `post.php`. */
const CORE_EDIT_DENIED = 'Sorry, you are not allowed to edit this item.';

test.beforeAll( async ( { requestUtils } ) => {
	( { read_only_message: READ_ONLY_MESSAGE } =
		await pluginStrings( requestUtils ) );
} );

/** Expected answers for a post the role authored itself. */
const MATRIX = {
	administrator: { canArchive: true, listsPosts: true },
	editor: { canArchive: true, listsPosts: true },
	author: { canArchive: true, listsPosts: true },
	subscriber: { canArchive: false, listsPosts: false },
} as const;

type MatrixRole = keyof typeof MATRIX;

interface MatrixExpectation {
	canArchive: boolean;
	listsPosts: boolean;
}

/**
 * Core's Author role has no Page capabilities, so it is treated as a subscriber
 * there.
 * @param role
 * @param postType
 */
function expectedFor(
	role: MatrixRole,
	postType: PostTypeUnderTest
): MatrixExpectation {
	if ( 'author' === role && 'page' === postType.key ) {
		return { canArchive: false, listsPosts: false };
	}

	return MATRIX[ role ];
}

/**
 * An author passes core's menu check for `page` through their Posts menu, then
 * fails the `edit.php` check, which has its own message.
 * @param role
 * @param postType
 */
function deniedScreenMessage(
	role: MatrixRole,
	postType: PostTypeUnderTest
): string {
	if ( 'author' === role && 'page' === postType.key ) {
		return 'Sorry, you are not allowed to edit posts in this post type.';
	}

	return 'Sorry, you are not allowed to access this page.';
}

/**
 * An author cannot reach the Pages list, so tests that need it are skipped.
 * @param postType
 */
function authorUnreachableReason( postType: PostTypeUnderTest ): string {
	return (
		'the stock Author role holds no Page capability at all, so the ' +
		'author cannot reach ' +
		`edit.php?post_type=${ postType.queryArg } in the first place — ` +
		"that blanket denial is already pinned by the MATRIX role loop's " +
		'author x page case.'
	);
}

/**
 * Each role authors its own seeded posts.
 * @param requestUtils
 * @param role
 */
async function authorIdFor(
	requestUtils: Parameters< typeof roleUserIds >[ 0 ],
	role: MatrixRole
): Promise< number > {
	if ( 'administrator' === role ) {
		return 1;
	}

	const users = await roleUserIds( requestUtils );

	return users[ ROLE_USERS[ role ].username ];
}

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

for ( const role of Object.keys( MATRIX ) as MatrixRole[] ) {
	test.describe( `roles: ${ role }`, () => {
		test.use( { storageState: storageStatePath( role ) } );

		const created: CreatedPost[] = [];

		test.afterEach( async ( { requestUtils } ) => {
			await deleteCreated( requestUtils, created.splice( 0 ) );
		} );

		for ( const postType of POST_TYPES ) {
			const expected = expectedFor( role, postType );

			// As in core, every author can read their own post.
			test( `${ postType.label }: can view an archived post on the front end`, async ( {
				page,
				requestUtils,
			} ) => {
				const title = uniqueTitle(
					`Matrix view ${ role } ${ postType.key }`
				);
				const post = await seedPost( requestUtils, {
					title,
					status: 'publish',
					type: postType.restBase,
					author: await authorIdFor( requestUtils, role ),
				} );
				created.push( { id: post.id, type: postType.restBase } );

				const archived = await archivePost( requestUtils, post.id );
				const response = await page.goto( archived.link );

				expect( response?.status() ).toBe( 200 );
				await expect( page.locator( POST_TITLE ) ).toContainText(
					title
				);
			} );

			test( `${ postType.label }: ${
				expected.canArchive ? 'sees' : 'does not see'
			} the Archive row action`, async ( { page, requestUtils } ) => {
				const post = await seedPost( requestUtils, {
					title: uniqueTitle(
						`Matrix archive ${ role } ${ postType.key }`
					),
					status: 'publish',
					type: postType.restBase,
					author: await authorIdFor( requestUtils, role ),
				} );
				created.push( { id: post.id, type: postType.restBase } );

				await page.goto(
					`/wp-admin/edit.php?${ postListQuery( {
						postType: postType.queryArg,
					} ) }`
				);

				if ( ! expected.listsPosts ) {
					// Core refuses the screen before the plugin runs.
					await expect( page.locator( 'body' ) ).toContainText(
						deniedScreenMessage( role, postType )
					);
					return;
				}

				// Proves the row rendered.
				await expect( rowLocator( page, post.id ) ).toBeVisible();
				await expect(
					rowActionLocator( page, post.id, 'archive' )
				).toHaveCount( expected.canArchive ? 1 : 0 );
			} );

			test( `${ postType.label }: ${
				expected.canArchive ? 'sees' : 'does not see'
			} the Unarchive row action`, async ( { page, requestUtils } ) => {
				const post = await seedPost( requestUtils, {
					title: uniqueTitle(
						`Matrix unarchive ${ role } ${ postType.key }`
					),
					status: 'publish',
					type: postType.restBase,
					author: await authorIdFor( requestUtils, role ),
				} );
				created.push( { id: post.id, type: postType.restBase } );
				await archivePost( requestUtils, post.id );

				await page.goto(
					`/wp-admin/edit.php?${ postListQuery( {
						postType: postType.queryArg,
						postStatus: ARCHIVED_STATUS_SLUG,
					} ) }`
				);

				if ( ! expected.listsPosts ) {
					await expect( page.locator( 'body' ) ).toContainText(
						deniedScreenMessage( role, postType )
					);
					return;
				}

				await expect( rowLocator( page, post.id ) ).toBeVisible();
				await expect(
					rowActionLocator( page, post.id, 'unarchive' )
				).toHaveCount( expected.canArchive ? 1 : 0 );
			} );
		}

		test( 'cannot open an archived post in the editor and is told why', async ( {
			page,
			requestUtils,
		} ) => {
			const post = await seedPost( requestUtils, {
				title: uniqueTitle( `Matrix edit ${ role }` ),
				status: 'publish',
				author: await authorIdFor( requestUtils, role ),
			} );
			created.push( { id: post.id, type: 'posts' } );
			await archivePost( requestUtils, post.id );

			const response = await page.goto( editUrl( post.id ) );

			await expect( page.locator( '#editor' ) ).toHaveCount( 0 );
			expect( response?.status() ).toBe( 500 );
			await expect( page.locator( 'body' ) ).toContainText(
				READ_ONLY_MESSAGE
			);
		} );
	} );
}

for ( const role of [ 'author', 'subscriber' ] as const ) {
	test.describe( `roles: ${ role }, another author's post`, () => {
		test.use( { storageState: storageStatePath( role ) } );

		const created: number[] = [];

		test.afterEach( async ( { requestUtils } ) => {
			await deletePosts( requestUtils, created.splice( 0 ) );
		} );

		test( 'cannot view it on the front end, and the editor does not say it is archived', async ( {
			page,
			requestUtils,
		} ) => {
			const title = uniqueTitle( `Matrix others ${ role }` );
			const post = await seedPost( requestUtils, {
				title,
				status: 'publish',
			} );
			created.push( post.id );

			const archived = await archivePost( requestUtils, post.id );
			const view = await page.goto( archived.link );

			expect( view?.status() ).toBe( 404 );
			await expect( page.getByText( title ) ).toHaveCount( 0 );

			const edit = await page.goto( editUrl( post.id ) );

			expect( edit?.status() ).toBe( 403 );
			await expect( page.locator( 'body' ) ).toContainText(
				CORE_EDIT_DENIED
			);
			await expect( page.locator( 'body' ) ).not.toContainText(
				READ_ONLY_MESSAGE
			);
		} );
	} );
}

test.describe( 'roles: anonymous', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	const created: number[] = [];

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, created.splice( 0 ) );
	} );

	test( 'cannot view an archived post on the front end', async ( {
		page,
		requestUtils,
	} ) => {
		const title = uniqueTitle( 'Matrix view anonymous' );
		const post = await seedPost( requestUtils, {
			title,
			status: 'publish',
		} );
		created.push( post.id );

		const archived = await archivePost( requestUtils, post.id );
		const response = await page.goto( archived.link );

		expect( response?.status() ).toBe( 404 );
		await expect( page.getByText( title ) ).toHaveCount( 0 );
	} );
} );

test.describe( "roles: author on another author's content", () => {
	test.use( { storageState: storageStatePath( 'author' ) } );

	const created: CreatedPost[] = [];

	test.afterEach( async ( { requestUtils } ) => {
		await deleteCreated( requestUtils, created.splice( 0 ) );
	} );

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: cannot view another author's archived post on the front end`, async ( {
			page,
			requestUtils,
		} ) => {
			const title = uniqueTitle(
				`Matrix other-author view ${ postType.key }`
			);
			const post = await seedPost( requestUtils, {
				title,
				status: 'publish',
				type: postType.restBase,
				author: 1,
			} );
			created.push( { id: post.id, type: postType.restBase } );

			const archived = await archivePost( requestUtils, post.id );
			const response = await page.goto( archived.link );

			expect( response?.status() ).toBe( 404 );
			await expect( page.getByText( title ) ).toHaveCount( 0 );
		} );
	}

	test( "does not learn that another author's post is archived by opening it in the editor", async ( {
		page,
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'Matrix other-author edit' ),
			status: 'publish',
			author: 1,
		} );
		created.push( { id: post.id, type: 'posts' } );
		await archivePost( requestUtils, post.id );

		await page.goto( editUrl( post.id ) );

		await expect( page.locator( 'body' ) ).toContainText(
			CORE_EDIT_DENIED
		);
		await expect( page.locator( 'body' ) ).not.toContainText(
			READ_ONLY_MESSAGE
		);
	} );

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: sees no Archive row action or archived row for another author's posts`, async ( {
			page,
			requestUtils,
		} ) => {
			test.skip(
				'page' === postType.key,
				authorUnreachableReason( postType )
			);

			const active = await seedPost( requestUtils, {
				title: uniqueTitle(
					`Matrix other-author archive ${ postType.key }`
				),
				status: 'publish',
				type: postType.restBase,
				author: 1,
			} );
			created.push( { id: active.id, type: postType.restBase } );

			const archivedSeed = await seedPost( requestUtils, {
				title: uniqueTitle(
					`Matrix other-author unarchive ${ postType.key }`
				),
				status: 'publish',
				type: postType.restBase,
				author: 1,
			} );
			created.push( { id: archivedSeed.id, type: postType.restBase } );
			await archivePost( requestUtils, archivedSeed.id );

			await page.goto(
				`/wp-admin/edit.php?${ postListQuery( {
					postType: postType.queryArg,
				} ) }`
			);
			await expect( rowLocator( page, active.id ) ).toBeVisible();
			await expect(
				rowActionLocator( page, active.id, 'archive' )
			).toHaveCount( 0 );

			await page.goto(
				`/wp-admin/edit.php?${ postListQuery( {
					postType: postType.queryArg,
					postStatus: ARCHIVED_STATUS_SLUG,
				} ) }`
			);
			await expect( rowLocator( page, archivedSeed.id ) ).toHaveCount(
				0
			);
		} );
	}

	for ( const postType of POST_TYPES ) {
		test( `${ postType.label }: finds and can select only their own posts under the Archived filter`, async ( {
			page,
			requestUtils,
		} ) => {
			test.skip(
				'page' === postType.key,
				authorUnreachableReason( postType )
			);

			const foreign = await seedPost( requestUtils, {
				title: uniqueTitle(
					`Matrix other-author checkbox foreign ${ postType.key }`
				),
				status: 'publish',
				type: postType.restBase,
				author: 1,
			} );
			created.push( { id: foreign.id, type: postType.restBase } );
			await archivePost( requestUtils, foreign.id );

			const own = await seedPost( requestUtils, {
				title: uniqueTitle(
					`Matrix other-author checkbox own ${ postType.key }`
				),
				status: 'publish',
				type: postType.restBase,
				author: await authorIdFor( requestUtils, 'author' ),
			} );
			created.push( { id: own.id, type: postType.restBase } );
			await archivePost( requestUtils, own.id );

			await page.goto(
				`/wp-admin/edit.php?${ postListQuery( {
					postType: postType.queryArg,
				} ) }`
			);
			const filter = page.locator(
				`.subsubsub .${ ARCHIVED_STATUS_SLUG } a`
			);
			await expect( filter ).toContainText( '(1)' );
			await filter.click();

			await expect( rowLocator( page, own.id ) ).toBeVisible();
			await expect( rowLocator( page, foreign.id ) ).toHaveCount( 0 );
			await expect( rowCheckboxLocator( page, own.id ) ).toHaveCount( 1 );
		} );
	}
} );

test.describe( 'roles: aps_default_*_capability moves the boundary', () => {
	const created: number[] = [];

	test.beforeEach( async ( { requestUtils } ) => {
		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.capFilter ]: true,
		} );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, created.splice( 0 ) );
		await resetFixtures( requestUtils, [ FIXTURE_TOGGLES.capFilter ] );
	} );

	test.describe( 'as the editor', () => {
		test.use( { storageState: storageStatePath( 'editor' ) } );

		test( 'loses both row actions', async ( { page, requestUtils } ) => {
			const archivable = await seedPost( requestUtils, {
				title: uniqueTitle( 'Filtered cap editor archivable' ),
				status: 'publish',
			} );
			const archived = await seedPost( requestUtils, {
				title: uniqueTitle( 'Filtered cap editor archived' ),
				status: 'publish',
			} );
			created.push( archivable.id, archived.id );
			await archivePost( requestUtils, archived.id );

			await page.goto( `/wp-admin/edit.php?${ postListQuery() }` );
			// Proves both rows rendered.
			await expect( rowLocator( page, archivable.id ) ).toBeVisible();
			await expect(
				rowActionLocator( page, archivable.id, 'archive' )
			).toHaveCount( 0 );

			await page.goto(
				`/wp-admin/edit.php?${ postListQuery( {
					postStatus: ARCHIVED_STATUS_SLUG,
				} ) }`
			);
			await expect( rowLocator( page, archived.id ) ).toBeVisible();
			await expect(
				rowActionLocator( page, archived.id, 'unarchive' )
			).toHaveCount( 0 );
		} );
	} );

	test.describe( 'as the administrator', () => {
		test( 'keeps both row actions', async ( { page, requestUtils } ) => {
			const archivable = await seedPost( requestUtils, {
				title: uniqueTitle( 'Filtered cap admin archivable' ),
				status: 'publish',
			} );
			const archived = await seedPost( requestUtils, {
				title: uniqueTitle( 'Filtered cap admin archived' ),
				status: 'publish',
			} );
			created.push( archivable.id, archived.id );
			await archivePost( requestUtils, archived.id );

			await page.goto( `/wp-admin/edit.php?${ postListQuery() }` );
			await expect(
				rowActionLocator( page, archivable.id, 'archive' )
			).toHaveCount( 1 );

			await page.goto(
				`/wp-admin/edit.php?${ postListQuery( {
					postStatus: ARCHIVED_STATUS_SLUG,
				} ) }`
			);
			await expect(
				rowActionLocator( page, archived.id, 'unarchive' )
			).toHaveCount( 1 );
		} );
	} );
} );

// Works whatever the site's permalink structure is.
function restPostUrl( id: number ): string {
	return `/index.php?rest_route=/wp/v2/posts/${ id }`;
}

async function restNonce( page: Page ): Promise< string > {
	const response = await page.request.get(
		'/wp-admin/admin-ajax.php?action=rest-nonce'
	);
	return response.text();
}

test.describe( 'roles: REST reads as the editor', () => {
	test.use( { storageState: storageStatePath( 'editor' ) } );

	const created: number[] = [];

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, created.splice( 0 ) );
	} );

	test( 'needs a nonce to read an archived post', async ( {
		page,
		requestUtils,
	} ) => {
		const post = await seedPost( requestUtils, {
			title: uniqueTitle( 'REST nonce' ),
			status: 'publish',
		} );
		created.push( post.id );
		await archivePost( requestUtils, post.id );

		const withoutNonce = await page.request.get( restPostUrl( post.id ) );
		expect( withoutNonce.status() ).toBe( 401 );

		const nonce = await restNonce( page );
		const withNonce = await page.request.get( restPostUrl( post.id ), {
			headers: { 'X-WP-Nonce': nonce },
		} );
		expect( withNonce.status() ).toBe( 200 );
	} );
} );

test.describe( 'roles: aps_default_read_capability moves the boundary', () => {
	const created: number[] = [];

	test.beforeEach( async ( { requestUtils } ) => {
		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.readCapFilter ]: true,
		} );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await deletePosts( requestUtils, created.splice( 0 ) );
		await resetFixtures( requestUtils, [ FIXTURE_TOGGLES.readCapFilter ] );
	} );

	test.describe( 'as the editor', () => {
		test.use( { storageState: storageStatePath( 'editor' ) } );

		test( 'loses front-end view access to an archived post', async ( {
			page,
			requestUtils,
		} ) => {
			const title = uniqueTitle( 'Filtered read cap editor view' );
			// Another author's post, so ownership does not grant access.
			const post = await seedPost( requestUtils, {
				title,
				status: 'publish',
			} );
			created.push( post.id );
			const archived = await archivePost( requestUtils, post.id );

			const response = await page.goto( archived.link );

			expect( response?.status() ).toBe( 404 );
			await expect( page.getByText( title ) ).toHaveCount( 0 );
		} );

		test( 'loses an archived post in REST and front-end lists', async ( {
			page,
			requestUtils,
		} ) => {
			const title = uniqueTitle( 'Filtered read cap editor lists' );
			const post = await seedPost( requestUtils, {
				title,
				status: 'publish',
			} );
			created.push( post.id );
			await archivePost( requestUtils, post.id );

			const nonce = await restNonce( page );
			const response = await page.request.get( restPostUrl( post.id ), {
				headers: { 'X-WP-Nonce': nonce },
			} );
			expect( response.status() ).toBe( 403 );

			await page.goto( `/?s=${ encodeURIComponent( title ) }` );
			await expect(
				page.getByRole( 'link', { name: title } )
			).toHaveCount( 0 );
		} );

		test( 'loses the View row action but keeps Unarchive', async ( {
			page,
			requestUtils,
		} ) => {
			const post = await seedPost( requestUtils, {
				title: uniqueTitle( 'Filtered read cap editor row action' ),
				status: 'publish',
			} );
			created.push( post.id );
			await archivePost( requestUtils, post.id );

			await page.goto(
				`/wp-admin/edit.php?${ postListQuery( {
					postStatus: ARCHIVED_STATUS_SLUG,
				} ) }`
			);

			await expect( rowLocator( page, post.id ) ).toBeVisible();
			await expect(
				rowActionLocator( page, post.id, 'unarchive' )
			).toHaveCount( 1 );
			await expect(
				rowActionLocator( page, post.id, 'view' )
			).toHaveCount( 0 );
		} );
	} );

	test.describe( 'as the administrator', () => {
		test( 'keeps front-end view access to an archived post', async ( {
			page,
			requestUtils,
		} ) => {
			const title = uniqueTitle( 'Filtered read cap admin view' );
			const post = await seedPost( requestUtils, {
				title,
				status: 'publish',
			} );
			created.push( post.id );
			const archived = await archivePost( requestUtils, post.id );

			const response = await page.goto( archived.link );

			expect( response?.status() ).toBe( 200 );
			await expect( page.locator( POST_TITLE ) ).toContainText( title );
		} );

		test( 'keeps the View row action alongside Unarchive', async ( {
			page,
			requestUtils,
		} ) => {
			const post = await seedPost( requestUtils, {
				title: uniqueTitle( 'Filtered read cap admin row action' ),
				status: 'publish',
			} );
			created.push( post.id );
			await archivePost( requestUtils, post.id );

			await page.goto(
				`/wp-admin/edit.php?${ postListQuery( {
					postStatus: ARCHIVED_STATUS_SLUG,
				} ) }`
			);

			await expect( rowLocator( page, post.id ) ).toBeVisible();
			await expect(
				rowActionLocator( page, post.id, 'unarchive' )
			).toHaveCount( 1 );
			await expect(
				rowActionLocator( page, post.id, 'view' )
			).toHaveCount( 1 );
		} );
	} );
} );
