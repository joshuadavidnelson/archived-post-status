/**
 * External dependencies
 */
import { test as setup, expect } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { ADMIN_STORAGE_STATE, ROLE_USERS, storageStatePath } from './roles';
import type { Role } from './roles';

interface UserRecord {
	username?: string;
}

function isExistingUserError( error: unknown ): boolean {
	return (
		typeof error === 'object' &&
		error !== null &&
		( error as { code?: string } ).code === 'existing_user_login'
	);
}

/**
 * Create the non-admin users and save a signed-in browser state for each. Users
 * left by an earlier run are reused.
 */
setup( 'create role users and store their authenticated state', async ( {
	baseURL,
} ) => {
	const admin = await RequestUtils.setup( {
		baseURL,
		storageStatePath: ADMIN_STORAGE_STATE,
	} );
	await admin.setupRest();

	const existingUsers: UserRecord[] = await admin.rest( {
		path: '/wp/v2/users',
		params: { per_page: 100, context: 'edit', search: 'aps_' },
	} );
	const existingLogins = new Set(
		existingUsers.map( ( user ) => user.username )
	);

	for ( const [ role, user ] of Object.entries( ROLE_USERS ) ) {
		if ( ! existingLogins.has( user.username ) ) {
			try {
				await admin.createUser( {
					username: user.username,
					email: user.email,
					password: user.password,
					roles: [ role ],
				} );
			} catch ( error ) {
				// The listing missed an existing user.
				if ( ! isExistingUserError( error ) ) {
					throw error;
				}
			}
		}

		const roleUtils = await RequestUtils.setup( {
			baseURL,
			user: { username: user.username, password: user.password },
			storageStatePath: storageStatePath( role as Role ),
		} );

		const storageState = await roleUtils.setupRest();

		// Without session cookies the login silently failed.
		expect( storageState.cookies.length ).toBeGreaterThan( 0 );

		await roleUtils.request.dispose();
	}

	await admin.request.dispose();
} );
