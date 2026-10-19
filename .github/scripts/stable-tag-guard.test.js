'use strict';

const { spawnSync } = require( 'child_process' );
const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );

const { stableTag, decide } = require( './stable-tag-guard' );

const SCRIPT = path.resolve( __dirname, 'stable-tag-guard.js' );

/**
 * Builds a readme.txt header with the given Stable tag line.
 *
 * @param {string|null} tagLine The full "Stable tag" line, or null to omit it.
 * @param {string}      eol     Line ending.
 * @return {string} Readme content.
 */
const readme = ( tagLine, eol = '\n' ) =>
	[ '=== Archived Post Status ===', 'Requires PHP:      8.1', ...( tagLine === null ? [] : [ tagLine ] ), 'License:           GPL-2.0+', '' ].join( eol );

describe( 'stableTag', () => {
	it( 'returns the trimmed value of the Stable tag line', () => {
		expect( stableTag( readme( 'Stable tag:        0.4.0' ) ) ).toBe( '0.4.0' );
	} );

	it( 'tolerates CRLF line endings', () => {
		expect( stableTag( readme( 'Stable tag:        0.4.0', '\r\n' ) ) ).toBe( '0.4.0' );
	} );

	it( 'tolerates case and surrounding whitespace', () => {
		expect( stableTag( readme( '  Stable Tag :  0.4.0  \t' ) ) ).toBe( '0.4.0' );
		expect( stableTag( readme( 'STABLE TAG: 1.0' ) ) ).toBe( '1.0' );
	} );

	it( 'returns null when there is no Stable tag line or its value is blank', () => {
		expect( stableTag( readme( null ) ) ).toBeNull();
		expect( stableTag( readme( 'Stable tag:   ' ) ) ).toBeNull();
		expect( stableTag( '' ) ).toBeNull();
	} );

	it( 'reads the header line when a later line also starts with Stable tag', () => {
		expect( stableTag( `${ readme( 'Stable tag: 0.4.0' ) }== Changelog ==\nStable tag: 0.3.12\n` ) ).toBe( '0.4.0' );
	} );
} );

describe( 'decide', () => {
	it( 'deploys when the Stable tag is unchanged', () => {
		const before = readme( 'Stable tag: 0.4.0' );
		const after = `${ readme( 'Stable tag: 0.4.0' ) }== Description ==\nEdited.\n`;

		expect( decide( before, after ) ).toEqual( { skip: false, reason: expect.any( String ) } );
	} );

	it( 'skips when the Stable tag changed, because the tag-driven deploy owns that release', () => {
		const result = decide( readme( 'Stable tag: 0.4.0' ), readme( 'Stable tag: 0.4.1' ) );

		expect( result.skip ).toBe( true );
		expect( result.reason ).toContain( '0.4.0' );
		expect( result.reason ).toContain( '0.4.1' );
	} );

	it( 'compares values, not formatting: CRLF, case and padding do not count as a change', () => {
		const before = readme( 'Stable tag:        0.4.0', '\r\n' );
		const after = readme( '  stable TAG: 0.4.0 ', '\n' );

		expect( decide( before, after ).skip ).toBe( false );
	} );

	it( 'skips with a reason when the before content is unavailable', () => {
		const result = decide( '', readme( 'Stable tag: 0.4.0' ) );

		expect( result.skip ).toBe( true );
		expect( result.reason ).toMatch( /before/i );
	} );

	it( 'skips with a reason when either side has no Stable tag line', () => {
		const withTag = readme( 'Stable tag: 0.4.0' );
		const withoutTag = readme( null );

		const noAfter = decide( withTag, withoutTag );
		expect( noAfter.skip ).toBe( true );
		expect( noAfter.reason ).toMatch( /stable tag/i );

		const noBefore = decide( withoutTag, withTag );
		expect( noBefore.skip ).toBe( true );
		expect( noBefore.reason ).toMatch( /stable tag/i );
	} );

	it( 'skips when neither side has a Stable tag line', () => {
		expect( decide( readme( null ), readme( null ) ).skip ).toBe( true );
	} );
} );

describe( 'the CLI wrapper', () => {
	let dir;
	let output;

	beforeEach( () => {
		dir = fs.mkdtempSync( path.join( os.tmpdir(), 'stable-tag-guard-' ) );
		output = path.join( dir, 'github-output' );
	} );

	afterEach( () => {
		fs.rmSync( dir, { recursive: true, force: true } );
	} );

	/**
	 * Writes a file in the temp dir.
	 *
	 * @param {string} name    File name.
	 * @param {string} content File content.
	 * @return {string} The path.
	 */
	const write = ( name, content ) => {
		const file = path.join( dir, name );
		fs.writeFileSync( file, content );
		return file;
	};

	/**
	 * Runs the script the way deploy-readme.yml does.
	 *
	 * @param {string[]}    args       CLI arguments.
	 * @param {string|null} outputPath GITHUB_OUTPUT, or null to leave it unset.
	 * @return {Object} The spawn result.
	 */
	const run = ( args, outputPath = output ) => {
		const env = { ...process.env };
		delete env.GITHUB_OUTPUT;
		if ( outputPath !== null ) {
			env.GITHUB_OUTPUT = outputPath;
		}
		return spawnSync( process.execPath, [ SCRIPT, ...args ], { encoding: 'utf8', env } );
	};

	it( 'appends skip=false and a reason when the tag is unchanged, without a notice', () => {
		const before = write( 'before.txt', readme( 'Stable tag: 0.4.0', '\r\n' ) );
		const after = write( 'after.txt', readme( 'Stable tag: 0.4.0', '\r\n' ) );

		const result = run( [ before, after ] );

		expect( result.status ).toBe( 0 );
		expect( result.stdout ).not.toContain( '::notice::' );
		const lines = fs.readFileSync( output, 'utf8' ).trim().split( '\n' );
		expect( lines[ 0 ] ).toBe( 'skip=false' );
		expect( lines[ 1 ] ).toMatch( /^reason=.+/ );
	} );

	it( 'appends skip=true and prints a notice when the tag changed, exiting 0', () => {
		const before = write( 'before.txt', readme( 'Stable tag: 0.4.0' ) );
		const after = write( 'after.txt', readme( 'Stable tag: 0.4.1' ) );

		const result = run( [ before, after ] );

		expect( result.status ).toBe( 0 );
		expect( result.stdout ).toMatch( /^::notice::.*0\.4\.1/m );
		const written = fs.readFileSync( output, 'utf8' );
		expect( written ).toContain( 'skip=true\n' );
		expect( written ).toMatch( /reason=.*0\.4\.0.*0\.4\.1/ );
	} );

	it( 'skips when the before file is empty', () => {
		const before = write( 'before.txt', '' );
		const after = write( 'after.txt', readme( 'Stable tag: 0.4.0' ) );

		const result = run( [ before, after ] );

		expect( result.status ).toBe( 0 );
		expect( fs.readFileSync( output, 'utf8' ) ).toContain( 'skip=true\n' );
	} );

	it( 'skips when the before file does not exist', () => {
		const after = write( 'after.txt', readme( 'Stable tag: 0.4.0' ) );

		const result = run( [ path.join( dir, 'missing.txt' ), after ] );

		expect( result.status ).toBe( 0 );
		expect( fs.readFileSync( output, 'utf8' ) ).toContain( 'skip=true\n' );
	} );

	it( 'appends to an existing GITHUB_OUTPUT file rather than replacing it', () => {
		fs.writeFileSync( output, 'earlier=1\n' );
		const before = write( 'before.txt', readme( 'Stable tag: 0.4.0' ) );
		const after = write( 'after.txt', readme( 'Stable tag: 0.4.0' ) );

		run( [ before, after ] );

		expect( fs.readFileSync( output, 'utf8' ).startsWith( 'earlier=1\n' ) ).toBe( true );
	} );

	it( 'still decides and prints the notice when GITHUB_OUTPUT is unset', () => {
		const before = write( 'before.txt', readme( 'Stable tag: 0.4.0' ) );
		const after = write( 'after.txt', readme( 'Stable tag: 0.4.1' ) );

		const result = run( [ before, after ], null );

		expect( result.status ).toBe( 0 );
		expect( result.stdout ).toMatch( /^::notice::/m );
		expect( fs.readdirSync( dir ).sort() ).toEqual( [ 'after.txt', 'before.txt' ] );
	} );

	it( 'exits non-zero with an error annotation when GITHUB_OUTPUT cannot be written', () => {
		const before = write( 'before.txt', readme( 'Stable tag: 0.4.0' ) );
		const after = write( 'after.txt', readme( 'Stable tag: 0.4.0' ) );

		const result = run( [ before, after ], path.join( dir, 'missing-dir', 'github-output' ) );

		expect( result.status ).toBe( 1 );
		expect( result.stderr ).toMatch( /^::error::/m );
	} );

	it( 'exits non-zero when an argument is missing', () => {
		const before = write( 'before.txt', readme( 'Stable tag: 0.4.0' ) );

		const result = run( [ before ] );

		expect( result.status ).not.toBe( 0 );
		expect( fs.existsSync( output ) ).toBe( false );
	} );

	it( 'exits non-zero when the after file is unreadable', () => {
		const before = write( 'before.txt', readme( 'Stable tag: 0.4.0' ) );

		const result = run( [ before, path.join( dir, 'missing.txt' ) ] );

		expect( result.status ).not.toBe( 0 );
		expect( fs.existsSync( output ) ).toBe( false );
	} );
} );
