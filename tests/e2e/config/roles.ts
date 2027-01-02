/**
 * External dependencies
 */
import path from 'node:path';

/** Signed-in browser state per role. Git-ignored: it holds live session cookies. */
export const AUTH_DIR = path.join( __dirname, '..', '..', '..', 'playwright', '.auth' );

export const ROLES = [ 'administrator', 'editor', 'author', 'contributor', 'subscriber' ] as const;

export type Role = ( typeof ROLES )[ number ];

/** Non-admin users created by `auth.setup.ts`, for a throwaway local site. */
export const ROLE_USERS: Record<
	Exclude< Role, 'administrator' >,
	{ username: string; email: string; password: string }
> = {
	editor: {
		username: 'aps_editor',
		email: 'aps_editor@example.com',
		password: 'aps-editor-password',
	},
	author: {
		username: 'aps_author',
		email: 'aps_author@example.com',
		password: 'aps-author-password',
	},
	contributor: {
		username: 'aps_contributor',
		email: 'aps_contributor@example.com',
		password: 'aps-contributor-password',
	},
	subscriber: {
		username: 'aps_subscriber',
		email: 'aps_subscriber@example.com',
		password: 'aps-subscriber-password',
	},
};

export function storageStatePath( role: Role ): string {
	return path.join( AUTH_DIR, `${ role }.json` );
}

export const ADMIN_STORAGE_STATE = storageStatePath( 'administrator' );

/** As `RequestUtils.activatePlugin()` keys it. */
export const PLUGIN_SLUG = 'archived-post-status';

/** @see src/Status/PostStatusValue.php */
export const ARCHIVED_STATUS_SLUG = 'archive';

/** @see src/Status/PostStatusValue.php */
export const ARCHIVED_STATUS_LABEL = 'Archived';
