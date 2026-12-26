/**
 * Seeding and inspection helpers, run as admin whatever role the browser has.
 * Archiving goes through the plugin's own API.
 *
 * @see tests/e2e/fixtures/aps-test-api.php
 */

/**
 * External dependencies
 */
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

export interface PostState {
	id: number;
	post_status: string;
	comment_status: string;
	ping_status: string;
	post_title: string;
	post_password: string;
	link: string;
	meta: {
		previous_status: string;
		archive_date: number;
		archive_user: number;
		comment_status: string;
		ping_status: string;
	};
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

/**
 * REST bases the seeding helpers accept. The two extra types each serve one
 * spec, so they stay out of {@link POST_TYPES}.
 */
export type RestBase =
	| PostTypeUnderTest[ 'restBase' ]
	| 'aps_portfolio'
	| 'aps_internal_doc';

export interface SeedPayload {
	title: string;
	status?: string;
	content?: string;
	comment_status?: 'open' | 'closed';
	ping_status?: 'open' | 'closed';
	author?: number;
	password?: string;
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

export async function archivePost(
	requestUtils: RequestUtils,
	id: number
): Promise< PostState > {
	return requestUtils.rest< PostState >( {
		method: 'POST',
		path: `/aps-test/v1/archive/${ id }`,
	} );
}

export async function unarchivePost(
	requestUtils: RequestUtils,
	id: number
): Promise< PostState > {
	return requestUtils.rest< PostState >( {
		method: 'POST',
		path: `/aps-test/v1/unarchive/${ id }`,
	} );
}

/** Post status plus the archive meta, which the core controller omits. */
export async function postState(
	requestUtils: RequestUtils,
	id: number
): Promise< PostState > {
	return requestUtils.rest< PostState >( {
		method: 'GET',
		path: `/aps-test/v1/post/${ id }`,
	} );
}

/** Set the status with a bare `wp_update_post()`, bypassing the plugin API. */
export async function rawStatusUpdate(
	requestUtils: RequestUtils,
	id: number,
	data: {
		post_status: string;
		comment_status: 'open' | 'closed';
		ping_status: 'open' | 'closed';
	}
): Promise< PostState > {
	return requestUtils.rest< PostState >( {
		method: 'POST',
		path: `/aps-test/v1/post/${ id }/raw-status`,
		data,
	} );
}

/** Hold the post-edit lock as another user; 0 releases it. */
export async function lockPost(
	requestUtils: RequestUtils,
	id: number,
	userId: number
): Promise< void > {
	await requestUtils.rest( {
		method: 'POST',
		path: `/aps-test/v1/post/${ id }/lock`,
		data: { user_id: userId },
	} );
}

/** Overwrite the archive date and user, so sort order does not depend on timing. */
export async function setArchiveMeta(
	requestUtils: RequestUtils,
	id: number,
	meta: { archive_date?: number; archive_user?: number }
): Promise< PostState > {
	return requestUtils.rest< PostState >( {
		method: 'POST',
		path: `/aps-test/v1/post/${ id }/archive-meta`,
		data: meta,
	} );
}

/** Write `aps_settings` directly, not through `Settings\Store`. */
export async function setPluginSettings(
	requestUtils: RequestUtils,
	isReadOnly: boolean
): Promise< { is_read_only: boolean } > {
	return requestUtils.rest( {
		method: 'POST',
		path: '/aps-test/v1/settings',
		data: { is_read_only: isReadOnly },
	} );
}

export async function resetPluginSettings(
	requestUtils: RequestUtils
): Promise< void > {
	await requestUtils.rest( {
		method: 'POST',
		path: '/aps-test/v1/settings',
		data: { reset: true },
	} );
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
