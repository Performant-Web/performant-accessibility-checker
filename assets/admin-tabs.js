/**
 * The tabs' own actions (SPEC F5, F6, F7): the Alt text tab, the Fixes switch, the foot.
 * Loaded on our screen only, after admin.js; talks to our REST routes and to nothing else.
 */
( function () {
	'use strict';

	const admin = window.perfa11yAdmin;
	if ( ! admin ) {
		return;
	}
	const { text, $, say, fill, request } = admin;

	// F5 the Alt text tab: Save, Undo and Decorative update the row in place.
	function altTab( altForm ) {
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
		const undoSave = async ( row, saved, controls ) => {
			const field = row.querySelector( '[data-perfa11y-field]' );
			try {
				const path = '/alt/' + row.dataset.id;
				setCounts( ( await request( path, 'DELETE' ) ).counts );
				saved.remove();
				field.value = '';
				controls.hidden = false;
				say( live, fill( text.undone, [ row.dataset.name ] ) );
				field.focus();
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
				undo.addEventListener( 'click', () =>
					undoSave( row, saved, controls )
				);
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
	const altForm = $( 'alt-form' );
	if ( altForm ) {
		altTab( altForm );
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
			say(
				button.parentElement.querySelector(
					'[data-perfa11y="fix-error"]'
				),
				fixError( error )
			);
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
} )();
