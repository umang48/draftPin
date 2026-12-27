/**
 * DraftPin admin & Classic Editor metabox interactions.
 * Vanilla JavaScript using native fetch and the WordPress REST API nonce.
 */
( function () {
	'use strict';

	const config = window.draftpinAdminConfig || {
		restUrl: '',
		nonce: '',
		strings: {},
	};

	function restRequest( path, method, body ) {
		const options = {
			method: method || 'GET',
			headers: {
				'X-WP-Nonce': config.nonce,
				'Content-Type': 'application/json',
			},
			credentials: 'same-origin',
		};
		if ( body !== undefined ) {
			options.body = JSON.stringify( body );
		}
		return fetch( config.restUrl + path, options ).then( function ( res ) {
			return res.json().then( function ( data ) {
				if ( ! res.ok ) {
					throw new Error( ( data && data.message ) || config.strings.errorGeneric || 'Request failed.' );
				}
				return data;
			} );
		} );
	}

	function setMessage( container, text, isError ) {
		const el = container.querySelector( '.draftpin-metabox-message' );
		if ( ! el ) {
			return;
		}
		el.textContent = text;
		el.style.color = isError ? '#dc2626' : '#16a34a';
	}

	function initDeleteConfirmations() {
		document.querySelectorAll( '[data-draftpin-confirm="delete"]' ).forEach( function ( link ) {
			link.addEventListener( 'click', function ( event ) {
				const msg = config.strings.confirmDelete || 'Permanently delete this feedback item?';
				if ( ! window.confirm( msg ) ) {
					event.preventDefault();
				}
			} );
		} );
	}

	function initMetabox() {
		const metabox = document.querySelector( '.draftpin-metabox' );
		if ( ! metabox ) {
			return;
		}

		const postId = parseInt( metabox.getAttribute( 'data-draftpin-post-id' ) || '0', 10 );
		if ( ! postId ) {
			return;
		}

		const generateBtn = metabox.querySelector( '.draftpin-btn-generate' );
		const revokeBtn = metabox.querySelector( '.draftpin-btn-revoke' );
		const copyBtn = metabox.querySelector( '.draftpin-btn-copy' );
		const urlBox = metabox.querySelector( '.draftpin-generated-url' );
		const urlInput = metabox.querySelector( '.draftpin-url-input' );
		const expirySelect = metabox.querySelector( '.draftpin-expiry-select' );
		const statusText = metabox.querySelector( '.draftpin-link-status-text' );
		const expiresText = metabox.querySelector( '.draftpin-link-expires-text' );

		if ( generateBtn ) {
			generateBtn.addEventListener( 'click', function () {
				const expiry = expirySelect ? expirySelect.value : '7d';
				generateBtn.disabled = true;
				restRequest( '/posts/' + postId + '/link', 'POST', { expires_option: expiry } )
					.then( function ( data ) {
						const link = data.link || {};
						if ( urlBox && urlInput && link.preview_url ) {
							urlInput.value = link.preview_url;
							urlBox.hidden = false;
						}
						if ( statusText ) {
							statusText.textContent = 'Active';
						}
						if ( expiresText && link.expires_label ) {
							expiresText.textContent = link.expires_label;
						}
						if ( revokeBtn ) {
							revokeBtn.hidden = false;
						}
						generateBtn.textContent = 'Regenerate Link';
						setMessage( metabox, data.message || 'Preview link generated.', false );
					} )
					.catch( function ( err ) {
						setMessage( metabox, err.message, true );
					} )
					.finally( function () {
						generateBtn.disabled = false;
					} );
			} );
		}

		if ( copyBtn && urlInput ) {
			copyBtn.addEventListener( 'click', function () {
				urlInput.select();
				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					navigator.clipboard.writeText( urlInput.value ).then( function () {
						setMessage( metabox, config.strings.copied || 'Link copied.', false );
					} );
				} else {
					document.execCommand( 'copy' );
					setMessage( metabox, config.strings.copied || 'Link copied.', false );
				}
			} );
		}

		if ( revokeBtn ) {
			revokeBtn.addEventListener( 'click', function () {
				if ( ! window.confirm( config.strings.confirmRevoke || 'Revoke this link?' ) ) {
					return;
				}
				revokeBtn.disabled = true;
				restRequest( '/posts/' + postId + '/link', 'DELETE' )
					.then( function ( data ) {
						if ( statusText ) {
							statusText.textContent = 'Revoked';
						}
						if ( urlBox && urlInput ) {
							urlInput.value = '';
							urlBox.hidden = true;
						}
						revokeBtn.hidden = true;
						if ( generateBtn ) {
							generateBtn.textContent = 'Generate Preview Link';
						}
						setMessage( metabox, data.message || 'Preview link revoked.', false );
					} )
					.catch( function ( err ) {
						setMessage( metabox, err.message, true );
					} )
					.finally( function () {
						revokeBtn.disabled = false;
					} );
			} );
		}

		// Filter buttons.
		metabox.querySelectorAll( '[data-dp-filter]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				const filter = btn.getAttribute( 'data-dp-filter' ) || 'all';
				metabox.querySelectorAll( '[data-dp-filter]' ).forEach( function ( b ) {
					b.classList.toggle( 'is-active', b === btn );
				} );
				metabox.querySelectorAll( '.draftpin-fb-card' ).forEach( function ( card ) {
					const cardStatus = card.getAttribute( 'data-dp-status' );
					card.hidden = filter !== 'all' && cardStatus !== filter;
				} );
			} );
		} );

		// Feedback item actions.
		metabox.addEventListener( 'click', function ( event ) {
			const target = event.target;
			const card = target.closest( '.draftpin-fb-card' );
			if ( ! card ) {
				return;
			}
			const feedbackId = parseInt( card.getAttribute( 'data-dp-feedback-id' ) || '0', 10 );
			if ( ! feedbackId ) {
				return;
			}

			if ( target.classList.contains( 'draftpin-fb-toggle' ) ) {
				const nextStatus = target.getAttribute( 'data-dp-next-status' ) || 'resolved';
				target.disabled = true;
				restRequest( '/feedback/' + feedbackId, 'PATCH', { status: nextStatus } )
					.then( function () {
						card.setAttribute( 'data-dp-status', nextStatus );
						const label = card.querySelector( '.draftpin-status-label' );
						if ( label ) {
							label.textContent = nextStatus === 'open' ? 'Open' : 'Resolved';
							label.className = 'draftpin-status-label draftpin-status-' + nextStatus;
						}
						target.setAttribute( 'data-dp-next-status', nextStatus === 'open' ? 'resolved' : 'open' );
						target.textContent = nextStatus === 'open' ? 'Mark Resolved' : 'Reopen';
					} )
					.catch( function ( err ) {
						setMessage( metabox, err.message, true );
					} )
					.finally( function () {
						target.disabled = false;
					} );
			}

			if ( target.classList.contains( 'draftpin-fb-reply-toggle' ) ) {
				const form = card.querySelector( '.draftpin-reply-form' );
				if ( form ) {
					form.hidden = ! form.hidden;
				}
			}

			if ( target.classList.contains( 'draftpin-reply-submit' ) ) {
				const input = card.querySelector( '.draftpin-reply-input' );
				const msg = input ? input.value.trim() : '';
				if ( ! msg ) {
					return;
				}
				target.disabled = true;
				restRequest( '/feedback/' + feedbackId + '/replies', 'POST', { message: msg } )
					.then( function ( data ) {
						const reply = data.reply;
						let repliesWrap = card.querySelector( '.draftpin-fb-replies' );
						if ( ! repliesWrap ) {
							repliesWrap = document.createElement( 'div' );
							repliesWrap.className = 'draftpin-fb-replies';
							const actions = card.querySelector( '.draftpin-fb-actions' );
							card.insertBefore( repliesWrap, actions );
						}
						const row = document.createElement( 'div' );
						row.className = 'draftpin-fb-reply';
						const strong = document.createElement( 'strong' );
						strong.textContent = ( reply.author_name || 'Editor' ) + ': ';
						row.appendChild( strong );
						row.appendChild( document.createTextNode( reply.message || msg ) );
						repliesWrap.appendChild( row );
						if ( input ) {
							input.value = '';
						}
						const form = card.querySelector( '.draftpin-reply-form' );
						if ( form ) {
							form.hidden = true;
						}
					} )
					.catch( function ( err ) {
						setMessage( metabox, err.message, true );
					} )
					.finally( function () {
						target.disabled = false;
					} );
			}

			if ( target.classList.contains( 'draftpin-fb-delete' ) ) {
				if ( ! window.confirm( config.strings.confirmDelete || 'Delete this feedback?' ) ) {
					return;
				}
				target.disabled = true;
				restRequest( '/feedback/' + feedbackId, 'DELETE' )
					.then( function () {
						card.remove();
					} )
					.catch( function ( err ) {
						setMessage( metabox, err.message, true );
						target.disabled = false;
					} );
			}
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		initDeleteConfirmations();
		initMetabox();
	} );
} )();
