/** Seeding helpers, run as admin whatever role the browser has. */

/**
 * External dependencies
 */
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { ARCHIVED_STATUS_SLUG } from './roles';

export interface ArchivedPost {
	id: number;
	link: string;
	status: string;
	comment_status: string;
	ping_status: string;
}

export interface SeededPost {
	id: number;
	title: string;
	link: string;
}

export interface PostTypeUnderTest {
	key: 'post' | 'page' | 'book';
	/** The `/wp/v2/<restBase>` path segment. */
	restBase: 'posts' | 'pages' | 'aps_book';
	/** The `post_type` query arg. */
	queryArg: 'post' | 'page' | 'aps_book';
	label: string;
}

/**
 * Every post type the suite runs against. `aps_book` has its own capability
 * primitives; see tests/e2e/fixtures/aps-cpt.php.
 */
export const POST_TYPES: readonly PostTypeUnderTest[] = [
	{ key: 'post', restBase: 'posts', queryArg: 'post', label: 'Post' },
	{ key: 'page', restBase: 'pages', queryArg: 'page', label: 'Page' },
	{ key: 'book', restBase: 'aps_book', queryArg: 'aps_book', label: 'Book' },
];

export type RestBase = PostTypeUnderTest[ 'restBase' ];

export interface SeedPayload {
	title: string;
	status?: string;
	comment_status?: 'open' | 'closed';
	ping_status?: 'open' | 'closed';
	author?: number;
	type?: RestBase;
}

let titleCounter = 0;

/** A title unique across specs, runs and workers. */
export function uniqueTitle( prefix: string ): string {
	titleCounter += 1;

	return `${ prefix } ${ Date.now().toString( 36 ) }-${ titleCounter }`;
}

export async function seedPost(
	requestUtils: RequestUtils,
	payload: SeedPayload
): Promise< SeededPost > {
	const { type = 'posts', ...data } = payload;

	const post = await requestUtils.rest< { id: number; link: string } >( {
		method: 'POST',
		path: `/wp/v2/${ type }`,
		data: { status: 'draft', ...data },
	} );

	return { id: post.id, title: payload.title, link: post.link };
}

/** Force-delete posts, ignoring ids that are already gone. */
export async function deletePosts(
	requestUtils: RequestUtils,
	ids: number[],
	type: RestBase = 'posts'
): Promise< void > {
	await Promise.all(
		ids.map( async ( id ) => {
			try {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `/wp/v2/${ type }/${ id }`,
					params: { force: true },
				} );
			} catch {
			}
		} )
	);
}

/** Set the archived status over core's REST API, as admin. */
export async function archivePost(
	requestUtils: RequestUtils,
	id: number,
	type: RestBase = 'posts'
): Promise< ArchivedPost > {
	return requestUtils.rest< ArchivedPost >( {
		method: 'POST',
		path: `/wp/v2/${ type }/${ id }`,
		data: { status: ARCHIVED_STATUS_SLUG },
	} );
}

export async function postStatus(
	requestUtils: RequestUtils,
	id: number
): Promise< string > {
	const { status } = await requestUtils.rest< { status: string } >( {
		path: `/wp/v2/posts/${ id }`,
		params: { context: 'edit' },
	} );

	return status;
}

/** User ids keyed by login. */
export async function roleUserIds(
	requestUtils: RequestUtils
): Promise< Record< string, number > > {
	const users = await requestUtils.rest<
		Array< { id: number; username: string } >
	>( {
		path: '/wp/v2/users',
		params: { per_page: 100, context: 'edit', search: 'aps_' },
	} );

	return Object.fromEntries(
		users.map( ( user ) => [ user.username, user.id ] )
	);
}
