/**
 * Runs axe-core once on this page and reports to the admin window (SPEC F2).
 * Printed only in a scan request. Stores nothing and makes no request.
 */
( function () {
	'use strict';

	const settings = document.currentScript.dataset;
	const IMPACT = { minor: 1, moderate: 2, serious: 3, critical: 4 };
	const OPTIONS = {
		runOnly: {
			type: 'tag',
			values: [
				'wcag2a',
				'wcag2aa',
				'wcag21a',
				'wcag21aa',
				'wcag22aa',
				'best-practice',
			],
		},
		rules: { 'target-size': { enabled: true } },
		resultTypes: [ 'violations', 'incomplete' ],
		iframes: false,
	};

	function send( message ) {
		window.parent.postMessage(
			Object.assign( { token: settings.token }, message ),
			settings.origin
		);
	}

	// axe-core gives a nested array for a node inside shadow DOM.
	function flatten( target ) {
		return Array.isArray( target )
			? target.map( flatten ).join( ' ' )
			: String( target );
	}

	function sample( node ) {
		return {
			target: flatten( node.target ).slice( 0, 255 ),
			html: String( node.html || '' ).slice( 0, 300 ),
			summary: String( node.failureSummary || '' ).slice( 0, 300 ),
		};
	}

	function findings( results, kind ) {
		return results.map( ( result ) => ( {
			rule: result.id,
			kind,
			impact: IMPACT[ result.impact ] || 0,
			elements: result.nodes.length,
			samples: result.nodes.slice( 0, 5 ).map( sample ),
		} ) );
	}

	async function run() {
		try {
			const axe = window.axe;
			if ( ! axe ) {
				throw new Error( 'axe-core is not loaded' );
			}
			const results = await axe.run( document, OPTIONS );
			send( {
				outcome: 'ok',
				axe: axe.version,
				findings: findings( results.violations, 'issue' ).concat(
					findings( results.incomplete, 'review' )
				),
			} );
		} catch ( error ) {
			send( {
				outcome: 'failed',
				message: String( ( error && error.message ) || error ).slice(
					0,
					255
				),
			} );
		}
	}

	if ( document.readyState === 'complete' ) {
		run();
	} else {
		window.addEventListener( 'load', run );
	}
} )();
