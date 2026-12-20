/**
 * The scan in the browser (SPEC F3, F7): one frame at a time, one page of this site at a time.
 * Loaded on our screen only; talks to our REST routes and to nothing else.
 */
( function () {
	'use strict';

	const cfg = window.perfa11yScan;
	const apiFetch = window.wp && window.wp.apiFetch;
	if ( ! cfg || ! apiFetch ) {
		return;
	}
	const text = cfg.text;
	const $ = ( name ) =>
		document.querySelector( '[data-perfa11y="' + name + '"]' );
	const progress = $( 'progress' );
	const notice = $( 'notice' );
	let cancelled = false;
	let abortFrame = null;

	const sleep = ( ms ) =>
		new Promise( ( resolve ) => setTimeout( resolve, ms ) );
	const say = ( el, message ) => {
		if ( el ) {
			el.textContent = message;
		}
	};
	const show = ( name, visible ) => {
		const el = $( name );
		if ( el ) {
			el.hidden = ! visible;
		}
	};
	const lock = ( locked ) => {
		document
			.querySelectorAll( '[data-perfa11y^="scan-"]' )
			.forEach( ( b ) => ( b.disabled = locked ) );
	};
	const fill = ( template, values ) =>
		template.replace( /\{(\d)\}/g, ( m, i ) => values[ i - 1 ] );

	function request( path, method, data ) {
		return apiFetch( {
			path: '/' + cfg.namespace + path,
			method,
			data,
		} );
	}

	// F3 "When a call fails": no answer or 5xx -> the same call after 5 seconds, three times at most.
	async function call( path, data ) {
		let lastError;
		for ( let attempt = 0; attempt < 4; attempt++ ) {
			if ( attempt ) {
				await sleep( cfg.retryDelay );
			}
			try {
				return await request( path, 'POST', data );
			} catch ( error ) {
				const status = error && error.data && error.data.status;
				if ( status && status < 500 ) {
					throw { status, code: error.code };
				}
				lastError = error;
			}
		}
		throw {
			lost: String(
				( lastError && ( lastError.message || lastError.code ) ) || ''
			),
		};
	}

	// F7: the running line's figures change in place; the header is redrawn when the scan ends.
	function figures( phase, template, values ) {
		const span = document.querySelector( '[data-perfa11y-progress]' );
		if ( span && span.dataset.phase === phase ) {
			span.textContent = fill( template, values );
		}
	}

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
		return new Promise( ( resolve ) => {
			const frame = document.createElement( 'iframe' );
			frame.title = 'Scan frame';
			frame.setAttribute( 'aria-hidden', 'true' );
			frame.tabIndex = -1;
			frame.style.cssText =
				'position:absolute;left:-10000px;top:0;width:1280px;height:800px;border:0';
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

	/**
	 * Scan one handed-out page and store its result.
	 *
	 * @param {Object} page The handout: id, url and token.
	 * @return {Promise<string>} `ok`, `again` (take a new token), or `stop` (stopped with a line).
	 */
	async function scanPage( page ) {
		const message = await runFrame( page );
		if ( cancelled || ! message ) {
			return 'stop';
		}
		const body = Object.assign( {}, message, { id: page.id } );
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
				stop(
					fill( text.store, [ page.url.split( '?' )[ 0 ] ] ),
					true
				);
			} else {
				fail( error );
			}
			return 'stop';
		}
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
				if ( step.nothing_changed ) {
					say( progress, text.nothing );
					show( 'cancel', false );
					lock( false );
				} else {
					window.location.reload();
				}
				return;
			}
			if ( step.phase === 'inventory' || ! step.page ) {
				say( progress, fill( text.listing, [ step.inventory_done ] ) );
				figures( 'inventory', text.read, [ step.inventory_done ] );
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
					stop(
						fill( text.store, [ step.page.url.split( '?' )[ 0 ] ] ),
						true
					);
					return;
				}
				badToken = step.page.id;
			} else {
				badToken = 0;
			}
		}
	}

	async function begin( scope ) {
		cancelled = false;
		lock( true );
		say( progress, '' );
		try {
			await call( '/scan', { scope } );
		} catch ( error ) {
			fail( error );
			return;
		}
		loop();
	}

	async function resume() {
		cancelled = false;
		try {
			await call( '/scan/resume' );
		} catch ( error ) {
			fail( error );
			return;
		}
		loop();
	}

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
			const page = await call( '/scan/page', { id } );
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

	// F4: Ignore everywhere / Stop ignoring. Reload on success; show the route's message otherwise.
	async function ignoreRule( button ) {
		button.disabled = true;
		say( notice, '' );
		try {
			await request( '/rules/ignore', 'POST', {
				rule: button.dataset.rule,
				on: button.dataset.on === '1',
			} );
			window.location.reload();
		} catch ( error ) {
			say(
				notice,
				String( ( error && ( error.message || error.code ) ) || error )
			);
			button.disabled = false;
		}
	}

	// F4: Ignore on this page / Stop ignoring, for one finding.
	async function ignoreFinding( button ) {
		button.disabled = true;
		say( notice, '' );
		try {
			await request( '/findings/ignore', 'POST', {
				id: parseInt( button.dataset.id, 10 ),
				on: button.dataset.on === '1',
			} );
			window.location.reload();
		} catch ( error ) {
			say(
				notice,
				String( ( error && ( error.message || error.code ) ) || error )
			);
			button.disabled = false;
		}
	}

	document.addEventListener( 'click', ( event ) => {
		const one = event.target.closest( '.perfa11y-ignore-finding' );
		if ( one ) {
			ignoreFinding( one );
			return;
		}
		const ignore = event.target.closest( '.perfa11y-ignore-rule' );
		if ( ignore ) {
			ignoreRule( ignore );
			return;
		}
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

	// F5 the Alt text tab: Save, Undo and Decorative update the row in place.
	const altForm = $( 'alt-form' );
	if ( altForm ) {
		const live = $( 'alt-live' );
		const rowOf = ( el ) => el.closest( 'tr[data-id]' );
		const setCounts = ( counts ) => {
			Object.keys( counts ).forEach( ( key ) => {
				const span = document.querySelector(
					'[data-perfa11y-count="' + key + '"]'
				);
				if ( span ) {
					span.textContent = '(' + counts[ key ] + ')';
				}
			} );
		};
		const oops = ( error ) =>
			say(
				live,
				fill( text.altError, [
					( error && ( error.message || error.code ) ) || '',
				] )
			);
		const focusNext = ( next ) => {
			const target = next
				? next.querySelector( 'input[type="text"], button' )
				: null;
			if ( target ) {
				target.focus();
			}
		};
		const leave = ( rows, answer ) => {
			const done = answer.done || [];
			let next = null;
			rows.forEach( ( row ) => {
				if ( done.indexOf( Number( row.dataset.id ) ) > -1 ) {
					next = row.nextElementSibling || row.previousElementSibling;
					row.remove();
				}
			} );
			setCounts( answer.counts );
			const names = ( answer.skipped || [] ).map( ( skip ) => {
				const row = rows.find(
					( r ) => Number( r.dataset.id ) === skip.id
				);
				return row ? row.dataset.name : '#' + skip.id;
			} );
			const parts = [ fill( text.marked, [ done.length ] ) ];
			if ( names.length ) {
				parts.push( fill( text.skipped, [ names.join( ', ' ) ] ) );
			}
			say( live, parts.join( ' ' ) );
			focusNext( next );
		};
		const mark = async ( rows, on ) => {
			try {
				leave(
					rows,
					await request( '/alt/decorative', 'POST', {
						ids: rows.map( ( r ) => Number( r.dataset.id ) ),
						on,
					} )
				);
			} catch ( error ) {
				oops( error );
			}
		};
		const save = async ( row ) => {
			const field = row.querySelector( '[data-perfa11y-field]' );
			const controls = row.querySelector( '.perfa11y-alt-controls' );
			try {
				const answer = await request( '/alt', 'POST', {
					id: Number( row.dataset.id ),
					alt: field.value,
				} );
				setCounts( answer.counts );
				const saved = document.createElement( 'span' );
				saved.className = 'perfa11y-saved';
				saved.textContent = text.saved + ' ';
				const undo = document.createElement( 'button' );
				undo.type = 'button';
				undo.className = 'button';
				undo.textContent = text.undo;
				undo.addEventListener( 'click', async () => {
					try {
						setCounts(
							(
								await request(
									'/alt/' + row.dataset.id,
									'DELETE'
								)
							).counts
						);
						saved.remove();
						field.value = '';
						controls.hidden = false;
						say( live, fill( text.undone, [ row.dataset.name ] ) );
						field.focus();
					} catch ( error ) {
						oops( error );
					}
				} );
				saved.appendChild( undo );
				controls.hidden = true;
				controls.parentNode.appendChild( saved );
				say( live, fill( text.savedFor, [ row.dataset.name ] ) );
				undo.focus();
			} catch ( error ) {
				oops( error );
			}
		};
		altForm.addEventListener( 'click', ( event ) => {
			const button = event.target.closest( '[data-perfa11y-act]' );
			if ( ! button ) {
				return;
			}
			const row = rowOf( button );
			const act = button.dataset.perfa11yAct;
			if ( act === 'save' ) {
				save( row );
			} else {
				mark( [ row ], act === 'decorative' );
			}
		} );
		altForm.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			const choice = [ 'action', 'action2' ]
				.map( ( name ) => altForm.elements[ name ] )
				.find( ( el ) => el && el.value !== '-1' );
			if ( ! choice ) {
				return;
			}
			const rows = Array.from(
				altForm.querySelectorAll( 'tbody input[name="ids[]"]:checked' )
			).map( rowOf );
			if ( ! rows.length ) {
				say( live, text.ticked );
				return;
			}
			mark( rows, choice.value === 'decorative' );
		} );
	}

	// F6 the Fixes tab: the switch, then a reload of the tab without the preview.
	const fixError = ( error ) => {
		const status = error && error.data && error.data.status;
		const code = String( ( error && error.code ) || '' );
		if (
			status === 401 ||
			( status === 403 && ! code.startsWith( 'perfa11y_' ) )
		) {
			return text.ended;
		}
		return fill( text.fixError, [ ( error && error.message ) || code ] );
	};
	const switchFix = async ( button ) => {
		button.disabled = true;
		try {
			await request( '/fixes', 'POST', {
				fix: button.dataset.fix,
				on: button.dataset.on === '1',
			} );
			const url = new URL( window.location.href );
			url.searchParams.delete( 'preview' );
			window.location.assign( url.toString() );
		} catch ( error ) {
			button.disabled = false;
			say( $( 'fix-error' ), fixError( error ) );
		}
	};
	document
		.querySelectorAll( '[data-perfa11y="fix-switch"]' )
		.forEach( ( button ) =>
			button.addEventListener( 'click', () => switchFix( button ) )
		);

	// F7 the foot: Keep data, and Copy diagnostics.
	const keepBox = $( 'keep-data' );
	if ( keepBox ) {
		keepBox.addEventListener( 'change', async () => {
			const wanted = keepBox.checked;
			const live = $( 'foot-live' );
			try {
				await request( '/settings', 'POST', { keep_data: wanted } );
				say( live, text.saved );
			} catch ( error ) {
				keepBox.checked = ! wanted;
				say(
					live,
					fill( text.keepError, [ ( error && error.message ) || '' ] )
				);
			}
		} );
	}
	const copyButton = $( 'copy-diagnostics' );
	if ( copyButton ) {
		copyButton.addEventListener( 'click', async () => {
			const box = document.getElementById( 'perfa11y-diagnostics' );
			const live = $( 'foot-live' );
			try {
				await window.navigator.clipboard.writeText( box.value );
				say( live, text.copied );
			} catch {
				box.focus();
				box.select();
				say( live, text.copyKeys );
			}
		} );
	}

	const state = cfg.state;
	if ( state.running ) {
		if ( state.mine ) {
			loop();
		} else if ( state.stopped ) {
			show( 'resume', true );
		} else {
			watch();
		}
	}
} )();
