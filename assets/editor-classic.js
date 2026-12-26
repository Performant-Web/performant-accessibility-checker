/**
 * The classic editor's Accessibility Checker box (SPEC F9). Text is set with textContent only.
 */
( function () {
	'use strict';

	const cfg = window.perfa11yEditor;
	const scan = window.perfa11yEditorScan;
	const apiFetch = window.wp && window.wp.apiFetch;
	const root = document.querySelector( '[data-perfa11y-editor]' );
	if ( ! cfg || ! scan || ! apiFetch || ! root ) {
		return;
	}
	const { __, _n, sprintf } = window.wp.i18n;

	// Each string is a literal here so the translation tools can find it.
	const T = [
		__(
			'The automated checks found nothing on this page.',
			'performant-accessibility-checker'
		),
		__(
			'Open in Accessibility Checker',
			'performant-accessibility-checker'
		),
		__( 'Changed since scan', 'performant-accessibility-checker' ),
		__(
			'Every image in this post has alt text.',
			'performant-accessibility-checker'
		),
		__(
			'Images without alt text in this post',
			'performant-accessibility-checker'
		),
		__(
			'Publish this post to scan it.',
			'performant-accessibility-checker'
		),
		__( 'Scan this page', 'performant-accessibility-checker' ),
		__(
			'Run Scan site once on Tools → Accessibility Checker to add this page to the list.',
			'performant-accessibility-checker'
		),
		__( 'A scan is running', 'performant-accessibility-checker' ),
		__(
			'The published page is scanned, not unsaved changes.',
			'performant-accessibility-checker'
		),
		__(
			'This page has not been scanned.',
			'performant-accessibility-checker'
		),
		__( 'Retry', 'performant-accessibility-checker' ),
	];

	const el = ( tag, text, attrs ) => {
		const node = document.createElement( tag );
		if ( text ) {
			node.textContent = text;
		}
		Object.keys( attrs || {} ).forEach( ( k ) =>
			node.setAttribute( k, attrs[ k ] )
		);
		return node;
	};

	const message = ( error ) =>
		String( ( error && ( error.message || error.code ) ) || error );

	const load = () =>
		apiFetch( {
			path: '/performant-a11y/v1/editor/' + cfg.postId,
		} );

	function findings( data ) {
		const box = el( 'div' );
		const page = data.page;
		const line = [ page.label ];
		if ( page.scanned ) {
			line.push( new Date( page.scanned ).toLocaleString() );
		}
		box.appendChild( el( 'p', line.join( ' · ' ) ) );
		if ( page.scan_status === 'ok' && ! data.findings.length ) {
			box.appendChild( el( 'p', T[ 0 ] ) );
		}
		if ( data.findings.length ) {
			const list = el( 'ul' );
			data.findings.forEach( ( f ) => {
				list.appendChild(
					el(
						'li',
						sprintf(
							/* translators: 1: a check's title, 2: its impact, 3: the number of elements. */
							_n(
								'%1$s (%2$s, %3$d element)',
								'%1$s (%2$s, %3$d elements)',
								f.elements,
								'performant-accessibility-checker'
							),
							f.title,
							f.impact_label,
							f.elements
						)
					)
				);
			} );
			box.appendChild( list );
		}
		const open = el( 'p' );
		open.appendChild(
			el( 'a', T[ 1 ], {
				href: page.view_url,
			} )
		);
		box.appendChild( open );
		if ( page.changed ) {
			box.appendChild( el( 'p', T[ 2 ] ) );
		}
		return box;
	}

	function images( data ) {
		const box = el( 'div' );
		if ( ! data.images.length ) {
			box.appendChild( el( 'p', T[ 3 ] ) );
			return box;
		}
		box.appendChild( el( 'h4', T[ 4 ] ) );
		const list = el( 'ul' );
		data.images.forEach( ( image ) => {
			const item = el( 'li' );
			if ( image.alt_tab_url ) {
				item.appendChild(
					el( 'a', image.src, { href: image.alt_tab_url } )
				);
			} else {
				item.textContent = image.src;
			}
			list.appendChild( item );
		} );
		box.appendChild( list );
		return box;
	}

	function scanControl( data, status ) {
		const box = el( 'div' );
		if ( ! data.public ) {
			box.appendChild( el( 'p', T[ 5 ] ) );
			return box;
		}
		const button = el( 'button', T[ 6 ], {
			type: 'button',
			class: 'button',
		} );
		const note = el( 'p', '', { role: 'status' } );
		if ( ! data.page ) {
			button.disabled = true;
			note.textContent = T[ 7 ];
		} else if ( cfg.running ) {
			button.disabled = true;
			button.textContent = T[ 8 ];
		} else {
			button.addEventListener( 'click', async () => {
				button.disabled = true;
				note.textContent = '';
				try {
					const out = await scan.scanPage( data.page.id );
					if ( out.busy ) {
						button.textContent = T[ 8 ];
						return;
					}
					draw();
					return;
				} catch ( error ) {
					note.textContent = sprintf(
						/* translators: %s: the error. */
						__(
							'The scan did not finish: %s',
							'performant-accessibility-checker'
						),
						message( error )
					);
				}
				button.disabled = false;
			} );
		}
		box.appendChild( button );
		box.appendChild( el( 'p', T[ 9 ] ) );
		box.appendChild( note );
		status.appendChild( box );
		return box;
	}

	function show( data ) {
		root.replaceChildren();
		if ( data.page ) {
			root.appendChild( findings( data ) );
		} else if ( data.public ) {
			root.appendChild( el( 'p', T[ 10 ] ) );
		}
		root.appendChild( el( 'p', cfg.limits ) );
		const control = el( 'div' );
		scanControl( data, control );
		root.appendChild( control );
		root.appendChild( images( data ) );
	}

	async function draw() {
		try {
			show( await load() );
		} catch ( error ) {
			root.replaceChildren();
			root.appendChild(
				el(
					'p',
					sprintf(
						/* translators: %s: the error. */
						__(
							'The results could not be loaded: %s',
							'performant-accessibility-checker'
						),
						message( error )
					)
				)
			);
			const retry = el( 'button', T[ 11 ], {
				type: 'button',
				class: 'button',
			} );
			retry.addEventListener( 'click', draw );
			root.appendChild( retry );
		}
	}

	draw();
} )();
