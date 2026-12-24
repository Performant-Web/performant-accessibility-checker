/**
 * The helpers our screen's scripts share, and the ignore buttons (SPEC F4).
 * Loaded on our screen only; talks to our REST routes and to nothing else.
 * admin-scan.js and admin-tabs.js read `window.perfa11yAdmin`.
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
	const notice = $( 'notice' );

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

	window.perfa11yAdmin = {
		cfg,
		text,
		$,
		notice,
		sleep,
		say,
		show,
		lock,
		fill,
		request,
		call,
	};

	// F4: Ignore everywhere / Stop ignoring, and Ignore on this page, for one finding.
	// Reload on success; show the route's message otherwise.
	async function ignore( button, path, data ) {
		button.disabled = true;
		say( notice, '' );
		try {
			await request( path, 'POST', data );
			window.location.reload();
		} catch ( error ) {
			say(
				notice,
				String( ( error && ( error.message || error.code ) ) || error )
			);
			button.disabled = false;
		}
	}

	const ignoreRule = ( button ) =>
		ignore( button, '/rules/ignore', {
			rule: button.dataset.rule,
			on: button.dataset.on === '1',
		} );

	const ignoreFinding = ( button ) =>
		ignore( button, '/findings/ignore', {
			id: parseInt( button.dataset.id, 10 ),
			on: button.dataset.on === '1',
		} );

	document.addEventListener( 'click', ( event ) => {
		const one = event.target.closest( '.perfa11y-ignore-finding' );
		if ( one ) {
			ignoreFinding( one );
			return;
		}
		const rule = event.target.closest( '.perfa11y-ignore-rule' );
		if ( rule ) {
			ignoreRule( rule );
		}
	} );
} )();
