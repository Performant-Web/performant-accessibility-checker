/**
 * "Show on page" (SPEC F4): the page in a visible frame on our screen, each stored sample's element outlined.
 * Uses POST /scan/page for the address and token and never posts a result, so nothing is stored.
 */
( function () {
	'use strict';

	const admin = window.perfa11yAdmin;
	const button = admin && admin.$( 'show-page' );
	const panel = admin && admin.$( 'show-panel' );
	if ( ! button || ! panel ) {
		return;
	}
	const { text, notice, say, fill, call } = admin;
	const el = ( tag, content ) => {
		const node = document.createElement( tag );
		node.textContent = content || '';
		return node;
	};

	function close() {
		panel.hidden = true;
		panel.textContent = '';
	}

	// The targets of the samples of findings that are not ignored.
	function targets() {
		const list = [];
		document
			.querySelectorAll( 'div.perfa11y-sample[data-perfa11y-target]' )
			.forEach( ( sample ) => {
				if ( ! sample.closest( 'details.perfa11y-ignored' ) ) {
					list.push( sample.dataset.perfa11yTarget );
				}
			} );
		return list;
	}

	function outline( frame, report ) {
		let doc = null;
		try {
			doc = frame.contentDocument;
		} catch {
			doc = null;
		}
		if ( ! doc ) {
			close();
			say( notice, text.showFail );
			return;
		}
		const missing = [];
		let first = null;
		const list = targets();
		list.forEach( ( target ) => {
			let found = [];
			try {
				found = Array.from( doc.querySelectorAll( target ) );
			} catch {
				found = [];
			}
			if ( ! found.length ) {
				missing.push( target );
			}
			found.forEach( ( node ) => {
				node.style.outline = '3px solid #d63638';
				node.style.outlineOffset = '2px';
				first = first || node;
			} );
		} );
		if ( first ) {
			first.scrollIntoView( { block: 'center' } );
		}
		report.textContent = fill( text.outlined, [
			list.length - missing.length,
			list.length,
		] );
		if ( missing.length ) {
			const heading = el( 'p', text.notFound );
			const items = el( 'ul' );
			missing.forEach( ( target ) =>
				items.appendChild( el( 'li', target ) )
			);
			report.append( heading, items );
		}
	}

	button.addEventListener( 'click', async () => {
		say( notice, '' );
		let page;
		try {
			page = await call( '/scan/page', {
				id: Number( button.dataset.id ),
				width: Number( button.dataset.width ),
			} );
		} catch ( error ) {
			say( notice, error.status === 404 ? text.showGone : text.showBusy );
			return;
		}
		panel.textContent = '';
		const closer = el( 'button', text.close );
		closer.type = 'button';
		closer.className = 'button';
		closer.addEventListener( 'click', close );
		const scroller = el( 'div' );
		scroller.className = 'perfa11y-show-frame';
		const frame = el( 'iframe' );
		frame.title = button.textContent;
		frame.style.cssText =
			'width:' +
			Number( page.width ) +
			'px;height:' +
			( page.width === 390 ? 844 : 800 ) +
			'px;border:1px solid #c3c4c7;background:#fff';
		const report = el( 'div' );
		report.setAttribute( 'role', 'status' );
		frame.addEventListener( 'load', () => outline( frame, report ) );
		frame.src = page.url;
		scroller.appendChild( frame );
		panel.append( closer, scroller, report );
		panel.hidden = false;
	} );
} )();
