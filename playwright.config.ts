/**
 * External dependencies
 */
import path from 'node:path';
import { defineConfig, devices } from '@playwright/test';
import type { PlaywrightTestConfig } from '@playwright/test';

/**
 * Internal dependencies
 */
import { ADMIN_STORAGE_STATE } from './tests/e2e/config/roles';

/** Port of the wp-env tests site; keep in sync with `.wp-env.json`. */
const TESTS_PORT = 8889;

// Read by the shared `@wordpress/scripts` config when it loads.
process.env.WP_ARTIFACTS_PATH ??= path.join( __dirname, 'artifacts' );
process.env.STORAGE_STATE_PATH ??= ADMIN_STORAGE_STATE;

// eslint-disable-next-line @typescript-eslint/no-var-requires -- deliberately loaded after the env vars above.
const baseConfig: PlaywrightTestConfig = require( '@wordpress/scripts/config/playwright.config.js' );

export default defineConfig( {
	...baseConfig,

	testDir: path.join( __dirname, 'tests', 'e2e' ),

	globalSetup: './tests/e2e/config/global-setup.ts',

	// Every spec shares one site, so they cannot run in parallel.
	workers: 1,

	use: {
		...baseConfig.use,
		storageState: ADMIN_STORAGE_STATE,
		trace: 'retain-on-failure',
	},

	webServer: {
		command: 'npm run env:start',
		port: TESTS_PORT,
		timeout: 600_000,
		reuseExistingServer: true,
	},

	projects: [
		{
			name: 'chromium',
			use: {
				...devices[ 'Desktop Chrome' ],
				// Specs opt into another role with `test.use()`.
				storageState: ADMIN_STORAGE_STATE,
			},
			testMatch: /.*\.spec\.ts$/,
			dependencies: [ 'auth' ],
		},
		{
			name: 'auth',
			testMatch: /auth\.setup\.ts$/,
		},
	],
} );
