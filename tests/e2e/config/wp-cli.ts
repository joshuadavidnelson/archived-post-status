/**
 * WP-CLI bridge to the tests site, for specs where the CLI itself is under
 * test. Seed over REST instead: each call here costs about a second.
 */

/**
 * External dependencies
 */
import { execFile } from 'node:child_process';
import path from 'node:path';
import { promisify } from 'node:util';

const execFileAsync = promisify( execFile );

/** `wp-env` resolves `.wp-env.json` from the cwd. */
const REPO_ROOT = path.join( __dirname, '..', '..', '..' );

/** Called directly because `npx` is slower. */
const WP_ENV_BIN = path.join( REPO_ROOT, 'node_modules', '.bin', 'wp-env' );

export const CLI_CONTAINER = 'tests-cli';

export interface WpCliResult {
	exitCode: number;
	stdout: string;
	stderr: string;
}

/** Run a `wp` command. A non-zero exit is returned, not thrown. */
export async function wpCli( args: string[] ): Promise< WpCliResult > {
	try {
		const { stdout, stderr } = await execFileAsync(
			WP_ENV_BIN,
			[ 'run', CLI_CONTAINER, '--', 'wp', ...args ],
			{ cwd: REPO_ROOT, maxBuffer: 10 * 1024 * 1024 }
		);

		return { exitCode: 0, stdout: stdout.trim(), stderr: stderr.trim() };
	} catch ( error ) {
		const failure = error as {
			code?: number;
			stdout?: string;
			stderr?: string;
		};

		return {
			exitCode: failure.code ?? 1,
			stdout: ( failure.stdout ?? '' ).trim(),
			stderr: ( failure.stderr ?? '' ).trim(),
		};
	}
}

/** Run a `wp` command, throw if it fails, and return its trimmed stdout. */
export async function wpCliOk( args: string[] ): Promise< string > {
	const result = await wpCli( args );

	if ( 0 !== result.exitCode ) {
		throw new Error(
			`wp ${ args.join( ' ' ) } exited ${ result.exitCode }\n${
				result.stderr
			}`
		);
	}

	return result.stdout;
}
