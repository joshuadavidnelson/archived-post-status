/** Locators and URL builders for the post list table screen (`edit.php`). */

/**
 * External dependencies
 */
import type { Locator, Page } from '@playwright/test';

/**
 * The front-end post title. Scoped to `h1`: the related-posts headings share
 * the class.
 */
export const POST_TITLE = 'h1.wp-block-post-title';

export function editUrl( id: number, action = 'edit' ): string {
	return `/wp-admin/post.php?post=${ id }&action=${ action }`;
}

/** Query string for the post list table, filtered to a status when given. */
export function postListQuery(
	options: {
		postType?: string;
		postStatus?: string;
	} = {}
): string {
	const { postType = 'post', postStatus } = options;
	const params = new URLSearchParams( { post_type: postType } );

	if ( postStatus ) {
		params.set( 'post_status', postStatus );
	}

	return params.toString();
}

/**
 * Every admin notice on the screen. Core can render its own `id="message"`
 * notice too, so prefer {@link noticeWith}.
 */
export function noticeLocator( page: Page ): Locator {
	return page.locator( '#message' );
}

export function noticeWith( page: Page, text: string | RegExp ): Locator {
	return noticeLocator( page ).filter( { hasText: text } );
}

export function rowLocator( page: Page, id: number ): Locator {
	return page.locator( `#post-${ id }` );
}

export function rowActionLocator(
	page: Page,
	id: number,
	action: string
): Locator {
	return rowLocator( page, id ).locator( `.row-actions .${ action } a` );
}

export function rowCheckboxLocator( page: Page, id: number ): Locator {
	return rowLocator( page, id ).locator( 'input[name="post[]"]' );
}

export async function selectRows( page: Page, ids: number[] ): Promise< void > {
	for ( const id of ids ) {
		await rowCheckboxLocator( page, id ).check();
	}
}

/**
 * Apply a bulk action and return the counters from the redirect `Location`
 * header. The admin strips them from the visible URL
 * (`wp_removable_query_args()`).
 */
export async function applyBulkAction(
	page: Page,
	action: string
): Promise< URLSearchParams > {
	await page.locator( '#bulk-action-selector-top' ).selectOption( action );

	const [ redirect ] = await Promise.all( [
		page.waitForResponse(
			( response ) =>
				'document' === response.request().resourceType() &&
				response.status() >= 300 &&
				response.status() < 400
		),
		page.waitForURL( /edit\.php/ ),
		page.locator( '#doaction' ).click(),
	] );

	const location = redirect.headers().location;

	if ( ! location ) {
		throw new Error(
			'The bulk action redirect carried no Location header.'
		);
	}

	return new URL( location, page.url() ).searchParams;
}

/**
 * The `bulk-posts` nonce from the list table form, for requests the screen has
 * no checkbox for.
 */
export async function readBulkNonce( page: Page ): Promise< string > {
	const nonce = await page
		.locator( '#posts-filter input[name="_wpnonce"]' )
		.first()
		.inputValue();

	if ( ! nonce ) {
		throw new Error( 'Could not read the bulk-posts nonce from edit.php.' );
	}

	return nonce;
}
