/**
 * The scan in the browser (SPEC F3, F7): one frame at a time, one page of this site at a time.
 * Loaded on our screen only, after admin.js; talks to our REST routes and to nothing else.
 */
( function () {
	'use strict';

	const admin = window.perfa11yAdmin;
	if ( ! admin ) {
		return;
	}
	const { cfg, text, $, notice, say, show, lock, fill, request, call } =
		admin;
	const progress = $( 'progress' );
	let cancelled = false;
	let abortFrame = null;

	// F7: the running line's figures change in place; the header is redrawn when the scan ends.
	function figures( phase, template, values ) {
		const span = document.querySelector( '[data-perfa11y-progress]' );
		if ( span && span.dataset.phase === phase ) {
			span.textContent = fill( template, values );
		}
	}

	const stored = ( page ) =>
		stop( fill( text.store, [ page.url.split( '?' )[ 0 ] ] ), true );

	function stop( message, resumable ) {
		say( progress, '' );
		say( notice, message );
		show( 'resume', resumable );
		show( 'cancel', true );
	}

	function fail( error ) {
		if ( error && error.lost !== undefined ) {
			stop( fill( text.lost, [ error.lost ] ), true );
		} else if (
			error &&
			( error.status === 401 ||
				( error.status === 403 &&
					String( error.code ).indexOf( 'perfa11y_' ) !== 0 ) )
		) {
			stop( text.session, false );
		} else if ( error && error.status === 409 ) {
			window.location.reload();
		} else {
			stop(
				fill( text.lost, [
					String( ( error && error.code ) || error ),
				] ),
				true
			);
		}
	}

	// One frame, off-screen, removed when its page has answered or the timer has run out.
	function runFrame( page ) {
		const phone = page.width === 390;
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
				abortFrame = null;
				frame.remove();
				resolve( message );
			};
			const onMessage = ( event ) => {
				const data = event.data;
				if (
					event.source === frame.contentWindow &&
					event.origin === cfg.origin &&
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
			abortFrame = () => done( null );
			frame.src = page.url;
			document.body.appendChild( frame );
		} );
	}

	// Scan one handed-out page ({ id, url, token }) and store its result: `ok`, `again` (new token) or `stop`.
	async function scanPage( page ) {
		const message = await runFrame( page );
		if ( cancelled || ! message ) {
			return 'stop';
		}
		const body = Object.assign( {}, message, {
			id: page.id,
			width: page.width,
		} );
		try {
			await call( '/scan/result', body );
			return 'ok';
		} catch ( error ) {
			if ( error.status === 404 ) {
				return 'ok';
			}
			if ( error.status === 403 && error.code === 'perfa11y_bad_token' ) {
				return 'again';
			}
			if ( error.status === 400 || error.status === 413 ) {
				return sendFailed( page, error.code );
			}
			fail( error );
			return 'stop';
		}
	}

	async function sendFailed( page, code ) {
		try {
			await call( '/scan/result', {
				id: page.id,
				token: page.token,
				outcome: 'failed',
				message: String( code ),
			} );
			return 'ok';
		} catch ( error ) {
			if ( error.status === 404 ) {
				return 'ok';
			}
			if ( [ 400, 403, 413 ].includes( error.status ) ) {
				stored( page );
			} else {
				fail( error );
			}
			return 'stop';
		}
	}

	// A step that is not a page to scan: the end, or the inventory still reading. True when the loop goes on.
	function afterStep( step ) {
		if ( step.phase === 'finished' ) {
			if ( step.nothing_changed ) {
				say( progress, text.nothing );
				show( 'cancel', false );
				lock( false );
			} else {
				window.location.reload();
			}
			return false;
		}
		say( progress, fill( text.listing, [ step.inventory_done ] ) );
		figures( 'inventory', text.read, [ step.inventory_done ] );
		return true;
	}

	async function loop() {
		lock( true );
		show( 'resume', false );
		show( 'cancel', true );
		say( notice, '' );
		let badToken = 0;
		while ( ! cancelled ) {
			let step;
			try {
				step = await call( '/scan/step' );
			} catch ( error ) {
				if ( ! cancelled ) {
					fail( error );
				}
				return;
			}
			if ( step.phase === 'finished' ) {
				afterStep( step );
				return;
			}
			if ( step.phase === 'inventory' || ! step.page ) {
				afterStep( step );
				continue;
			}
			say( progress, fill( text.progress, [ step.done, step.total ] ) );
			figures( 'scanning', text.progress, [ step.done, step.total ] );
			const outcome = await scanPage( step.page );
			if ( outcome === 'stop' ) {
				return;
			}
			if ( outcome === 'again' ) {
				if ( badToken === step.page.id ) {
					stored( step.page );
					return;
				}
				badToken = step.page.id;
			} else {
				badToken = 0;
			}
		}
	}

	async function launch( path, data ) {
		cancelled = false;
		try {
			await call( path, data );
		} catch ( error ) {
			fail( error );
			return;
		}
		loop();
	}

	// F11: the width chosen on the screen; 1280 when the control is absent.
	const chosenWidth = () => {
		const radio = document.querySelector(
			'[data-perfa11y="scan-width"]:checked'
		);
		return radio ? parseInt( radio.value, 10 ) : 1280;
	};
	const begin = ( scope ) => {
		lock( true );
		say( progress, '' );
		return launch( '/scan', { scope, width: chosenWidth() } );
	};
	const resume = () => launch( '/scan/resume' );

	async function cancel() {
		cancelled = true;
		if ( abortFrame ) {
			abortFrame();
		}
		try {
			await call( '/scan/cancel' );
		} catch {
			// Reload anyway; the screen shows what the server holds.
		}
		window.location.reload();
	}

	async function scanOne( id, link ) {
		link.setAttribute( 'aria-disabled', 'true' );
		try {
			const page = await call( '/scan/page', {
				id,
				width: chosenWidth(),
			} );
			const outcome = await scanPage( page );
			if ( outcome === 'ok' ) {
				window.location.reload();
				return;
			}
		} catch ( error ) {
			fail( error );
		}
		link.removeAttribute( 'aria-disabled' );
	}

	document.addEventListener( 'click', ( event ) => {
		const link = event.target.closest( '.perfa11y-scan-page' );
		if ( link ) {
			event.preventDefault();
			if ( ! link.hasAttribute( 'aria-disabled' ) ) {
				scanOne( parseInt( link.dataset.id, 10 ), link );
			}
		}
	} );
	const wire = ( name, fn ) => {
		const el = $( name );
		if ( el ) {
			el.addEventListener( 'click', fn );
		}
	};
	wire( 'scan-all', () => begin( 'all' ) );
	wire( 'scan-changed', () => begin( 'changed' ) );
	wire( 'cancel', cancel );
	wire( 'resume', resume );

	// F7: another administrator's running scan; its figures follow GET /status, and the screen reloads when it ends.
	function watch() {
		const timer = setInterval( async () => {
			try {
				const s = await request( '/status', 'GET' );
				if ( s.phase !== 'inventory' && s.phase !== 'scanning' ) {
					clearInterval( timer );
					window.location.reload();
				} else if ( s.phase === 'inventory' ) {
					figures( 'inventory', text.read, [ s.inventory_done ] );
				} else {
					figures( 'scanning', text.progress, [ s.done, s.total ] );
				}
			} catch {
				// Try again at the next tick.
			}
		}, cfg.retryDelay );
	}

	const state = cfg.state;
	if ( state.running && state.mine ) {
		loop();
	} else if ( state.running && state.stopped ) {
		show( 'resume', true );
	} else if ( state.running ) {
		watch();
	}
} )();
