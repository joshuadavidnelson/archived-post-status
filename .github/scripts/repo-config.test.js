'use strict';

const fs = require( 'fs' );
const path = require( 'path' );
const yaml = require( 'js-yaml' );

const ROOT = path.resolve( __dirname, '../..' );

describe( 'deploy-readme.yml', () => {
	const workflow = yaml.load( fs.readFileSync( path.join( ROOT, '.github/workflows/deploy-readme.yml' ), 'utf8' ) );
	const steps = workflow.jobs.trunk.steps;

	it( 'runs on pushes to stable that touch the readme or assets', () => {
		expect( workflow.on ).toEqual( { push: { branches: [ 'stable' ], paths: [ 'readme.txt', '.wordpress-org/**' ] } } );
	} );

	it( 'checks out full history so the guard can read the before readme', () => {
		const checkout = steps.find( ( step ) => String( step.uses ).startsWith( 'actions/checkout@' ) );
		expect( checkout.with[ 'fetch-depth' ] ).toBe( 0 );
	} );

	it( 'runs the Stable tag guard against the push before SHA', () => {
		const guard = steps.find( ( step ) => step.id === 'guard' );
		expect( guard.env.BEFORE ).toBe( '${{ github.event.before }}' );
		expect( guard.run ).toContain( '.github/scripts/stable-tag-guard.js' );
	} );

	it( 'uploads only on an explicit skip=false from the guard', () => {
		const upload = steps.find( ( step ) => String( step.uses ).startsWith( '10up/action-wordpress-plugin-asset-update@' ) );
		expect( upload.if ).toBe( "steps.guard.outputs.skip == 'false'" );
	} );
} );
