/**
 * Decides whether the readme/asset fallback deploy may run for a push.
 *
 * A push that changes readme.txt's `Stable tag` is a release: the tag-driven
 * deploy.yml ships code, readme and assets together. Syncing that readme to
 * trunk first would point WordPress.org's Stable tag at a tag that does not
 * exist yet. So the fallback in deploy-readme.yml skips those pushes and
 * runs only when this script answers `skip=false`; a missing answer never
 * deploys.
 *
 * Called by deploy-readme.yml with the readme.txt content before and after
 * the push. Kept out of the workflow so it can be unit tested — see
 * stable-tag-guard.test.js.
 */

'use strict';

/**
 * Reads the Stable tag value from readme.txt content.
 *
 * @param {string} text readme.txt content, any line ending.
 * @return {string|null} The trimmed value, or null when there is no usable line.
 */
function stableTag( text ) {
	const found = /^[ \t]*stable[ \t]+tag[ \t]*:[ \t]*(\S.*?)[ \t]*$/im.exec( text );
	return found ? found[ 1 ] : null;
}

/**
 * Decides whether the fallback deploy may run. Anything that cannot be
 * compared skips: a missed readme-only sync is fixed by pushing again.
 *
 * @param {string} beforeText readme.txt before the push; empty when unavailable.
 * @param {string} afterText  readme.txt after the push.
 * @return {{skip: boolean, reason: string}} The decision and why.
 */
function decide( beforeText, afterText ) {
	if ( beforeText.trim() === '' ) {
		return { skip: true, reason: 'readme.txt before the push is unavailable, so a release cannot be ruled out.' };
	}

	const before = stableTag( beforeText );
	const after = stableTag( afterText );

	if ( before === null || after === null ) {
		return { skip: true, reason: 'readme.txt has no Stable tag line on one side of the push, so a release cannot be ruled out.' };
	}

	if ( before !== after ) {
		return { skip: true, reason: `Stable tag changed from ${ before } to ${ after }; the tag-driven deploy ships this release.` };
	}

	return { skip: false, reason: `Stable tag is unchanged at ${ after }.` };
}

module.exports = { stableTag, decide };

/* istanbul ignore next -- CLI wiring, exercised by the integration test. */
if ( require.main === module ) {
	const fs = require( 'fs' );

	const [ beforePath, afterPath ] = process.argv.slice( 2 );

	if ( ! beforePath || ! afterPath ) {
		console.error( '::error::Usage: stable-tag-guard.js <before-readme> <after-readme>' );
		process.exit( 1 );
	}

	let afterText;
	try {
		afterText = fs.readFileSync( afterPath, 'utf8' );
	} catch ( error ) {
		console.error( `::error::Cannot read ${ afterPath }: ${ error.message }` );
		process.exit( 1 );
	}

	// An unreadable "before" is the same case as an empty one: no history.
	let beforeText = '';
	try {
		beforeText = fs.readFileSync( beforePath, 'utf8' );
	} catch ( error ) {
		// Falls through to the empty-before skip.
	}

	const { skip, reason } = decide( beforeText, afterText );

	if ( process.env.GITHUB_OUTPUT ) {
		try {
			fs.appendFileSync( process.env.GITHUB_OUTPUT, `skip=${ skip }\nreason=${ reason }\n` );
		} catch ( error ) {
			console.error( `::error::Cannot write ${ process.env.GITHUB_OUTPUT }: ${ error.message }` );
			process.exit( 1 );
		}
	}
	if ( skip ) {
		console.log( `::notice::Skipping the readme/asset deploy: ${ reason }` );
	}
}
