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

/** Shown when an archived post is opened in the editor. */
export const READ_ONLY_MESSAGE =
	"You can't edit this item because it has been Archived. Please change the post status and try again.";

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

/** Open Quick Edit on a row and return its form. */
export async function openQuickEdit(
	page: Page,
	id: number
): Promise< Locator > {
	await rowLocator( page, id ).hover();
	await rowLocator( page, id ).locator( 'button.editinline' ).click();

	return page.locator( `#edit-${ id }` );
}
