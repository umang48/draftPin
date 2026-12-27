/**
 * DraftPin Gutenberg Editor Sidebar.
 * Built directly with WordPress native wp.* globals (no external build step required).
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.plugins || ! wp.element || ! window.draftpinEditorData ) {
		return;
	}

	const el = wp.element.createElement;
	const useState = wp.element.useState;
	const Fragment = wp.element.Fragment;
	const registerPlugin = wp.plugins.registerPlugin;
	const PluginSidebar = ( wp.editor && wp.editor.PluginSidebar ) || ( wp.editPost && wp.editPost.PluginSidebar );
	const PluginSidebarMoreMenuItem = ( wp.editor && wp.editor.PluginSidebarMoreMenuItem ) || ( wp.editPost && wp.editPost.PluginSidebarMoreMenuItem );
	const components = wp.components || {};
	const Button = components.Button;
	const SelectControl = components.SelectControl;
	const TextControl = components.TextControl;
	const TextareaControl = components.TextareaControl;
	const Notice = components.Notice;
	const apiFetch = wp.apiFetch;
	const dispatch = wp.data ? wp.data.dispatch : null;
	const select = wp.data ? wp.data.select : null;
	const __ = wp.i18n ? wp.i18n.__ : function ( text ) { return text; };

	if ( ! PluginSidebar ) {
		return;
	}

	const cfg = window.draftpinEditorData;

	function findMatchingBlockClientId( item ) {
		if ( ! select ) {
			return null;
		}
		const blockEditor = select( 'core/block-editor' );
		if ( ! blockEditor || ! blockEditor.getBlocks ) {
			return null;
		}

		const needle = ( item.content_excerpt || '' ).trim().toLowerCase().slice( 0, 48 );
		const targetBlockName = item.block_identifier || '';

		function walk( blocks ) {
			for ( let i = 0; i < blocks.length; i += 1 ) {
				const b = blocks[ i ];
				const attrs = b.attributes || {};
				const rawText = String( attrs.content || attrs.citation || attrs.caption || attrs.alt || attrs.text || '' )
					.replace( /<[^>]+>/g, '' )
					.trim()
					.toLowerCase();

				if ( targetBlockName && b.name && targetBlockName.indexOf( b.name.replace( '/', '-' ) ) !== -1 && needle && rawText.indexOf( needle.slice( 0, 24 ) ) !== -1 ) {
					return b.clientId;
				}
				if ( needle && rawText && ( rawText.indexOf( needle ) !== -1 || needle.indexOf( rawText.slice( 0, 24 ) ) !== -1 ) ) {
					return b.clientId;
				}
				if ( b.innerBlocks && b.innerBlocks.length ) {
					const found = walk( b.innerBlocks );
					if ( found ) {
						return found;
					}
				}
			}
			return null;
		}

		return walk( blockEditor.getBlocks() );
	}

	function DraftPinSidebar() {
		const [ link, setLink ] = useState( cfg.initialLink || { exists: false, status: 'none' } );
		const [ generatedUrl, setGeneratedUrl ] = useState( '' );
		const [ expiry, setExpiry ] = useState( ( cfg.initialLink && cfg.initialLink.expires_option ) || cfg.defaultExpiration || '7d' );
		const [ feedback, setFeedback ] = useState( cfg.initialFeedback || [] );
		const [ counts, setCounts ] = useState( cfg.initialCounts || { total: 0, open: 0, resolved: 0 } );
		const [ filter, setFilter ] = useState( 'all' );
		const [ notice, setNotice ] = useState( null );
		const [ busy, setBusy ] = useState( false );
		const [ locateNotice, setLocateNotice ] = useState( {} );
		const [ replyOpenId, setReplyOpenId ] = useState( null );
		const [ replyDraft, setReplyDraft ] = useState( '' );

		const expiryOptions = Object.keys( cfg.expirationLabels || {} )
			.filter( function ( key ) {
				return key !== 'never' || cfg.allowNeverExpire;
			} )
			.map( function ( key ) {
				return { value: key, label: cfg.expirationLabels[ key ] };
			} );

		function handleGenerate() {
			setBusy( true );
			setNotice( null );
			apiFetch( {
				path: '/' + cfg.restBase + '/posts/' + cfg.postId + '/link',
				method: 'POST',
				data: { expires_option: expiry },
			} )
				.then( function ( res ) {
					setLink( res.link );
					setGeneratedUrl( res.link.preview_url || '' );
					setNotice( { status: 'success', text: res.message || __( 'Preview link created.', 'draftpin' ) } );
				} )
				.catch( function ( err ) {
					setNotice( { status: 'error', text: err.message || __( 'Could not generate link.', 'draftpin' ) } );
				} )
				.finally( function () {
					setBusy( false );
				} );
		}

		function handleRevoke() {
			if ( ! window.confirm( __( 'Revoke this preview link immediately? Existing feedback stays safe.', 'draftpin' ) ) ) {
				return;
			}
			setBusy( true );
			apiFetch( {
				path: '/' + cfg.restBase + '/posts/' + cfg.postId + '/link',
				method: 'DELETE',
			} )
				.then( function ( res ) {
					setLink( res.link );
					setGeneratedUrl( '' );
					setNotice( { status: 'warning', text: res.message || __( 'Preview link revoked.', 'draftpin' ) } );
				} )
				.catch( function ( err ) {
					setNotice( { status: 'error', text: err.message || __( 'Could not revoke link.', 'draftpin' ) } );
				} )
				.finally( function () {
					setBusy( false );
				} );
		}

		function handleCopy() {
			if ( ! generatedUrl ) {
				return;
			}
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( generatedUrl ).then( function () {
					setNotice( { status: 'success', text: __( 'Preview link copied to clipboard.', 'draftpin' ) } );
				} );
			}
		}

		function handleRefresh() {
			setBusy( true );
			apiFetch( {
				path: '/' + cfg.restBase + '/posts/' + cfg.postId + '/feedback',
				method: 'GET',
			} )
				.then( function ( res ) {
					setFeedback( res.items || [] );
					setCounts( res.counts || counts );
				} )
				.finally( function () {
					setBusy( false );
				} );
		}

		function handleToggleStatus( item ) {
			const nextStatus = item.status === 'open' ? 'resolved' : 'open';
			apiFetch( {
				path: '/' + cfg.restBase + '/feedback/' + item.id,
				method: 'PATCH',
				data: { status: nextStatus },
			} )
				.then( function ( res ) {
					setFeedback( feedback.map( function ( f ) { return f.id === item.id ? res.item : f; } ) );
					setCounts( res.counts || counts );
				} )
				.catch( function ( err ) {
					setNotice( { status: 'error', text: err.message || __( 'Update failed.', 'draftpin' ) } );
				} );
		}

		function handleDelete( item ) {
			if ( ! window.confirm( __( 'Permanently delete this feedback item?', 'draftpin' ) ) ) {
				return;
			}
			apiFetch( {
				path: '/' + cfg.restBase + '/feedback/' + item.id,
				method: 'DELETE',
			} )
				.then( function ( res ) {
					setFeedback( feedback.filter( function ( f ) { return f.id !== item.id; } ) );
					setCounts( res.counts || counts );
				} )
				.catch( function ( err ) {
					setNotice( { status: 'error', text: err.message || __( 'Delete failed.', 'draftpin' ) } );
				} );
		}

		function handleReplySubmit( item ) {
			const trimmed = replyDraft.trim();
			if ( ! trimmed ) {
				return;
			}
			apiFetch( {
				path: '/' + cfg.restBase + '/feedback/' + item.id + '/replies',
				method: 'POST',
				data: { message: trimmed },
			} )
				.then( function ( res ) {
					setFeedback( feedback.map( function ( f ) {
						if ( f.id !== item.id ) {
							return f;
						}
						return Object.assign( {}, f, { replies: ( f.replies || [] ).concat( [ res.reply ] ) } );
					} ) );
					setReplyDraft( '' );
					setReplyOpenId( null );
				} )
				.catch( function ( err ) {
					setNotice( { status: 'error', text: err.message || __( 'Reply failed.', 'draftpin' ) } );
				} );
		}

		function handleLocate( item ) {
			const clientId = findMatchingBlockClientId( item );
			if ( ! clientId ) {
				const updated = Object.assign( {}, locateNotice );
				updated[ item.id ] = __( 'Original block could not be located. Showing saved excerpt instead.', 'draftpin' );
				setLocateNotice( updated );
				return;
			}

			const updated = Object.assign( {}, locateNotice );
			delete updated[ item.id ];
			setLocateNotice( updated );

			if ( dispatch && dispatch( 'core/block-editor' ) ) {
				dispatch( 'core/block-editor' ).selectBlock( clientId );
			}
			const blockEl = document.querySelector( '[data-block="' + clientId + '"]' );
			if ( blockEl ) {
				blockEl.scrollIntoView( { behavior: 'smooth', block: 'center' } );
				blockEl.classList.add( 'dp-block-highlight' );
				window.setTimeout( function () {
					blockEl.classList.remove( 'dp-block-highlight' );
				}, 2400 );
			}
		}

		const visibleFeedback = feedback.filter( function ( item ) {
			return filter === 'all' || item.status === filter;
		} );

		return el(
			Fragment,
			null,
			PluginSidebarMoreMenuItem
				? el( PluginSidebarMoreMenuItem, { target: 'draftpin-sidebar' }, __( 'DraftPin Feedback', 'draftpin' ) )
				: null,
			el(
				PluginSidebar,
				{
					name: 'draftpin-sidebar',
					title: __( 'DraftPin', 'draftpin' ),
					icon: 'location',
				},
				el(
					'div',
					{ className: 'dp-sidebar-section' },
					el( 'h3', { className: 'dp-sidebar-title' }, __( 'Guest Preview Link', 'draftpin' ) ),
					notice
						? el( Notice, { status: notice.status, isDismissible: true, onRemove: function () { setNotice( null ); } }, notice.text )
						: null,
					! cfg.isPreviewable
						? el( 'p', { className: 'dp-sidebar-meta' }, __( 'Only unpublished posts (draft, pending, scheduled, or private) can generate DraftPin guest preview links.', 'draftpin' ) )
						: el(
							Fragment,
							null,
							el( SelectControl, {
								label: __( 'Link expiration', 'draftpin' ),
								value: expiry,
								options: expiryOptions,
								onChange: setExpiry,
							} ),
							el(
								'div',
								{ className: 'dp-sidebar-actions' },
								el(
									Button,
									{ variant: 'primary', isBusy: busy, disabled: busy, onClick: handleGenerate },
									link.status === 'active' ? __( 'Regenerate Link', 'draftpin' ) : __( 'Generate Link', 'draftpin' )
								),
								link.status === 'active'
									? el( Button, { variant: 'secondary', isDestructive: true, disabled: busy, onClick: handleRevoke }, __( 'Revoke', 'draftpin' ) )
									: null
							),
							generatedUrl
								? el(
									'div',
									{ className: 'dp-sidebar-url-box' },
									el( TextControl, { label: __( 'Preview URL (shown once)', 'draftpin' ), value: generatedUrl, readOnly: true, onChange: function () {} } ),
									el( Button, { variant: 'secondary', onClick: handleCopy }, __( 'Copy Link', 'draftpin' ) )
								)
								: null,
							el(
								'p',
								{ className: 'dp-sidebar-meta' },
								__( 'Status: ', 'draftpin' ) + ( link.status || 'none' )
									+ ( link.expires_label ? ' · ' + __( 'Expires: ', 'draftpin' ) + link.expires_label : '' )
							)
						)
				),
				el(
					'div',
					{ className: 'dp-sidebar-section' },
					el(
						'div',
						{ className: 'dp-sidebar-card-head' },
						el( 'h3', { className: 'dp-sidebar-title', style: { margin: 0 } }, __( 'Feedback', 'draftpin' ) + ' (' + counts.total + ')' ),
						el( Button, { variant: 'link', onClick: handleRefresh }, __( 'Refresh', 'draftpin' ) )
					),
					el( 'p', { className: 'dp-sidebar-meta' }, counts.open + ' ' + __( 'open', 'draftpin' ) + ' · ' + counts.resolved + ' ' + __( 'resolved', 'draftpin' ) ),
					el(
						'div',
						{ className: 'dp-sidebar-filters' },
						[ 'all', 'open', 'resolved' ].map( function ( key ) {
							return el(
								'button',
								{
									key: key,
									type: 'button',
									className: 'dp-sidebar-filter-btn' + ( filter === key ? ' is-active' : '' ),
									onClick: function () { setFilter( key ); },
								},
								key === 'all' ? __( 'All', 'draftpin' ) : ( key === 'open' ? __( 'Open', 'draftpin' ) : __( 'Resolved', 'draftpin' ) )
							);
						} )
					),
					visibleFeedback.length === 0
						? el( 'p', { className: 'dp-sidebar-meta' }, __( 'No feedback items in this view.', 'draftpin' ) )
						: visibleFeedback.map( function ( item ) {
							return el(
								'div',
								{ key: item.id, className: 'dp-sidebar-card' },
								el(
									'div',
									{ className: 'dp-sidebar-card-head' },
									el( 'strong', null, '#' + item.pin_number + ' · ' + item.reviewer_name ),
									el(
										'span',
										{ className: 'draftpin-status-label draftpin-status-' + item.status },
										item.status === 'open' ? __( 'Open', 'draftpin' ) : __( 'Resolved', 'draftpin' )
									)
								),
								el( 'p', { className: 'dp-sidebar-meta' }, item.element_type + ' · ' + item.created_label ),
								el( 'p', null, item.feedback_message ),
								item.content_excerpt
									? el( 'div', { className: 'dp-sidebar-excerpt' }, '"' + item.content_excerpt + '"' )
									: null,
								locateNotice[ item.id ]
									? el( 'p', { className: 'dp-sidebar-notice' }, locateNotice[ item.id ] )
									: null,
								( item.replies || [] ).map( function ( reply ) {
									return el(
										'p',
										{ key: reply.id, className: 'dp-sidebar-meta' },
										el( 'strong', null, reply.author_name + ': ' ),
										reply.message
									);
								} ),
								el(
									'div',
									{ className: 'dp-sidebar-actions' },
									el( Button, { isSmall: true, variant: 'secondary', onClick: function () { handleLocate( item ); } }, __( 'Locate', 'draftpin' ) ),
									el( Button, { isSmall: true, variant: 'secondary', onClick: function () { handleToggleStatus( item ); } }, item.status === 'open' ? __( 'Resolve', 'draftpin' ) : __( 'Reopen', 'draftpin' ) ),
									el( Button, { isSmall: true, variant: 'link', onClick: function () { setReplyOpenId( replyOpenId === item.id ? null : item.id ); } }, __( 'Reply', 'draftpin' ) ),
									el( Button, { isSmall: true, variant: 'link', isDestructive: true, onClick: function () { handleDelete( item ); } }, __( 'Delete', 'draftpin' ) )
								),
								replyOpenId === item.id
									? el(
										'div',
										{ style: { marginTop: '8px' } },
										el( TextareaControl, {
											label: __( 'Internal reply', 'draftpin' ),
											value: replyDraft,
											onChange: setReplyDraft,
											rows: 2,
										} ),
										el( Button, { isSmall: true, variant: 'primary', onClick: function () { handleReplySubmit( item ); } }, __( 'Save Reply', 'draftpin' ) )
									)
									: null
							);
						} )
				)
			)
		);
	}

	registerPlugin( 'draftpin', {
		render: DraftPinSidebar,
		icon: 'location',
	} );
} )( window.wp );
