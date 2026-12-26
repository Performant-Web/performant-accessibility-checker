/**
 * One single-page scan from an editor screen (SPEC F9, F3): POST /scan/page, one off-screen frame,
 * POST /scan/result. Shared by editor-classic.js and the block editor panel. Talks to our REST routes only.
 */
( function () {
	'use strict';

	const cfg = window.perfa11yEditor;
	const apiFetch = window.wp && window.wp.apiFetch;
	if ( ! cfg || ! apiFetch ) {
		return;
	}
	const NS = '/performant-a11y/v1';

	const send = ( path, data ) =>
		apiFetch( { path: NS + path, method: 'POST', data } );

	function runFrame( page, width ) {
		const phone = width === 390;
		return new Promise( ( resolve ) => {
			const frame = document.createElement( 'iframe' );
			frame.title = 'Scan frame';
			frame.setAttribute( 'aria-hidden', 'true' );
			frame.tabIndex = -1;
			frame.style.cssText =
				'position:absolute;left:-10000px;top:0;width:' +
				( phone ? '390px;height:844px' : '1280px;height:800px' ) +
				';border:0';
			const done = ( message ) => {
				clearTimeout( timer );
				window.removeEventListener( 'message', onMessage );
				frame.remove();
				resolve( message );
			};
			const onMessage = ( event ) => {
				const data = event.data;
				if (
					event.source === frame.contentWindow &&
					event.origin === cfg.homeOrigin &&
					data &&
					data.token === page.token
				) {
					done( data );
				}
			};
			window.addEventListener( 'message', onMessage );
			const timer = setTimeout(
				() => done( { token: page.token, outcome: 'timeout' } ),
				cfg.timeout
			);
			frame.src = page.url;
			document.body.appendChild( frame );
		} );
	}

	/**
	 * Scan one page row. Resolves { busy: true } on 409; rejects with the route's error otherwise.
	 *
	 * @param {number} id The page row id.
	 */
	async function scanPage( id ) {
		const width = cfg.width;
		let page;
		try {
			page = await send( '/scan/page', { id, width } );
		} catch ( error ) {
			if ( error && error.data && error.data.status === 409 ) {
				return { busy: true };
			}
			throw error;
		}
		const message = await runFrame( page, width );
		await send(
			'/scan/result',
			Object.assign( {}, message, { id, width } )
		);
		return { busy: false };
	}

	window.perfa11yEditorScan = { scanPage };
} )();
