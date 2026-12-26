/**
 * The block editor's Accessibility Checker panel (SPEC F9). Plain JavaScript on the wp.* globals, no build step.
 * Nothing is requested until the panel is first opened; after a save it loads again.
 */
( function () {
	'use strict';

	const wp = window.wp;
	const cfg = window.perfa11yEditor;
	const scan = window.perfa11yEditorScan;
	if ( ! cfg || ! scan || ! wp.plugins ) {
		return;
	}
	const { createElement: h, useState, useEffect, useRef } = wp.element;
	const { Button, Notice } = wp.components;
	const { useSelect, select, subscribe } = wp.data;
	const { __, _n, sprintf } = wp.i18n;
	const Panel =
		wp.editor.PluginDocumentSettingPanel ||
		( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	const NAME = 'perfa11y-panel';
	const FULL = 'perfa11y-editor/' + NAME;
	const store = () =>
		select( 'core/editor' ).isEditorPanelOpened
			? 'core/editor'
			: 'core/edit-post';

	const msg = ( e ) => String( ( e && ( e.message || e.code ) ) || e );
	const p = ( text ) => h( 'p', null, text );

	function Findings( { data } ) {
		const page = data.page;
		const line = [ page.label ];
		if ( page.scanned ) {
			line.push( new Date( page.scanned ).toLocaleString() );
		}
		return h(
			'div',
			null,
			p( line.join( ' · ' ) ),
			page.scan_status === 'ok' && ! data.findings.length
				? p(
						__(
							'The automated checks found nothing on this page.',
							'performant-accessibility-checker'
						)
					)
				: null,
			data.findings.length
				? h(
						'ul',
						null,
						data.findings.map( ( f, i ) =>
							h(
								'li',
								{ key: i },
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
						)
					)
				: null,
			h(
				'p',
				null,
				h(
					'a',
					{ href: page.view_url },
					__(
						'Open in Accessibility Checker',
						'performant-accessibility-checker'
					)
				)
			),
			page.changed
				? p(
						__(
							'Changed since scan',
							'performant-accessibility-checker'
						)
					)
				: null
		);
	}

	function Images( { data } ) {
		if ( ! data.images.length ) {
			return p(
				__(
					'Every image in this post has alt text.',
					'performant-accessibility-checker'
				)
			);
		}
		return h(
			'div',
			null,
			h(
				'h4',
				null,
				__(
					'Images without alt text in this post',
					'performant-accessibility-checker'
				)
			),
			h(
				'ul',
				null,
				data.images.map( ( image, i ) =>
					h(
						'li',
						{ key: i },
						image.alt_tab_url
							? h( 'a', { href: image.alt_tab_url }, image.src )
							: image.src
					)
				)
			)
		);
	}

	function Control( { data, reload } ) {
		const [ busy, setBusy ] = useState( !! cfg.running );
		const [ note, setNote ] = useState( '' );
		if ( ! data.public ) {
			return p(
				__(
					'Publish this post to scan it.',
					'performant-accessibility-checker'
				)
			);
		}
		const press = async () => {
			setBusy( true );
			setNote( '' );
			try {
				const out = await scan.scanPage( data.page.id );
				if ( ! out.busy ) {
					setBusy( false );
					reload();
				}
			} catch ( e ) {
				setBusy( false );
				setNote(
					sprintf(
						/* translators: %s: the error. */
						__(
							'The scan did not finish: %s',
							'performant-accessibility-checker'
						),
						msg( e )
					)
				);
			}
		};
		return h(
			'div',
			null,
			h(
				Button,
				{
					variant: 'secondary',
					onClick: press,
					disabled: busy || ! data.page,
					accessibleWhenDisabled: true,
				},
				busy
					? __(
							'A scan is running',
							'performant-accessibility-checker'
						)
					: __( 'Scan this page', 'performant-accessibility-checker' )
			),
			data.page
				? null
				: p(
						__(
							'Run Scan site once on Tools → Accessibility Checker to add this page to the list.',
							'performant-accessibility-checker'
						)
					),
			p(
				__(
					'The published page is scanned, not unsaved changes.',
					'performant-accessibility-checker'
				)
			),
			note
				? h( Notice, { status: 'error', isDismissible: false }, note )
				: null
		);
	}

	function Body() {
		const opened = useSelect(
			( s ) => s( store() ).isEditorPanelOpened( FULL ),
			[]
		);
		const [ data, setData ] = useState( null );
		const [ error, setError ] = useState( '' );
		const loaded = useRef( false );
		const started = useRef( false );
		const load = () =>
			wp
				.apiFetch( {
					path: '/performant-a11y/v1/editor/' + cfg.postId,
				} )
				.then(
					( d ) => {
						loaded.current = true;
						setError( '' );
						setData( d );
					},
					( e ) => setError( msg( e ) )
				);
		useEffect( () => {
			// The ref, not the state, guards the first request: effects can run twice (React's strict mode).
			if ( opened && ! started.current ) {
				started.current = true;
				load();
			}
		}, [ opened ] );
		useEffect( () => {
			const ed = () => select( 'core/editor' );
			let was = false;
			return subscribe( () => {
				const saving = ed().isSavingPost() && ! ed().isAutosavingPost();
				if ( was && ! saving && loaded.current ) {
					load();
				}
				was = saving;
			} );
		}, [] );
		if ( error ) {
			return h(
				'div',
				null,
				p(
					sprintf(
						/* translators: %s: the error. */
						__(
							'The results could not be loaded: %s',
							'performant-accessibility-checker'
						),
						error
					)
				),
				h(
					Button,
					{ variant: 'secondary', onClick: load },
					__( 'Retry', 'performant-accessibility-checker' )
				)
			);
		}
		if ( ! data ) {
			return null;
		}
		let summary = null;
		if ( data.page ) {
			summary = h( Findings, { data } );
		} else if ( data.public ) {
			summary = p(
				__(
					'This page has not been scanned.',
					'performant-accessibility-checker'
				)
			);
		}
		return h(
			'div',
			null,
			summary,
			p( cfg.limits ),
			h( Control, { data, reload: load } ),
			h( Images, { data } )
		);
	}

	wp.plugins.registerPlugin( 'perfa11y-editor', {
		render: () =>
			h(
				Panel,
				{
					name: NAME,
					title: __(
						'Accessibility Checker',
						'performant-accessibility-checker'
					),
				},
				h( Body )
			),
	} );
} )();
