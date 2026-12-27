/**
 * DraftPin guest preview interactive visual feedback engine.
 * Safe DOM rendering only (no innerHTML for user-submitted values).
 */
( function () {
	'use strict';

	const cfg = window.draftpinPreviewData;
	if ( ! cfg ) {
		return;
	}

	const SELECTABLE_SELECTOR = 'p, h1, h2, h3, h4, h5, h6, figure, img, blockquote, ul, ol, table, a, button, [data-draftpin-block]';

	const state = {
		reviewMode: Boolean( cfg.settings && cfg.settings.default_review_mode ),
		feedback: Array.isArray( cfg.initialFeedback ) ? cfg.initialFeedback.slice() : [],
		selectedEl: null,
		popupEl: null,
		drawerEl: null,
	};

	const articleEl = document.querySelector( '.draftpin-article' );
	const pinsLayer = document.getElementById( 'draftpin-pins-layer' );
	const reviewToggleBtn = document.getElementById( 'dp-toggle-review' );
	const addGeneralBtn = document.getElementById( 'dp-add-general' );
	const drawerToggleBtn = document.getElementById( 'dp-toggle-drawer' );
	const helpBtn = document.getElementById( 'dp-help-btn' );
	const countEl = document.getElementById( 'dp-feedback-count' );
	const toolbarNameInput = document.getElementById( 'dp-toolbar-name' );
	const toastEl = document.getElementById( 'draftpin-toast' );

	function showToast( text, type ) {
		if ( ! toastEl ) {
			return;
		}
		toastEl.textContent = text;
		toastEl.className = 'draftpin-toast' + ( type ? ' is-' + type : '' );
		toastEl.hidden = false;
		window.clearTimeout( showToast._timer );
		showToast._timer = window.setTimeout( function () {
			toastEl.hidden = true;
		}, 3600 );
	}

	function detectElementType( el ) {
		const explicit = el.getAttribute( 'data-draftpin-target' );
		if ( explicit ) {
			return explicit;
		}
		const tag = el.tagName.toLowerCase();
		if ( tag === 'p' ) { return 'paragraph'; }
		if ( /^h[1-6]$/.test( tag ) ) { return 'heading'; }
		if ( tag === 'img' || tag === 'figure' ) { return 'image'; }
		if ( tag === 'button' ) { return 'button'; }
		if ( tag === 'a' ) { return 'link'; }
		if ( tag === 'ul' || tag === 'ol' ) { return 'list'; }
		if ( tag === 'blockquote' ) { return 'quote'; }
		if ( tag === 'table' ) { return 'table'; }
		if ( el.hasAttribute( 'data-draftpin-block' ) ) { return 'block'; }
		return 'general';
	}

	function buildStableSelector( el ) {
		if ( ! el || ! articleEl ) {
			return '';
		}
		const parts = [];
		let cur = el;
		while ( cur && cur !== articleEl && parts.length < 5 ) {
			let seg = cur.tagName.toLowerCase();
			if ( cur.id ) {
				parts.unshift( '#' + cur.id );
				break;
			}
			const parent = cur.parentElement;
			if ( parent ) {
				const siblings = Array.prototype.filter.call( parent.children, function ( child ) {
					return child.tagName === cur.tagName;
				} );
				if ( siblings.length > 1 ) {
					seg += ':nth-of-type(' + ( siblings.indexOf( cur ) + 1 ) + ')';
				}
			}
			parts.unshift( seg );
			cur = parent;
		}
		return parts.join( ' > ' );
	}

	function getElementExcerpt( el ) {
		if ( ! el ) {
			return '';
		}
		if ( el.tagName.toLowerCase() === 'img' ) {
			return ( el.getAttribute( 'alt' ) || 'Image element' ).trim().slice( 0, 200 );
		}
		return ( el.textContent || '' ).replace( /\s+/g, ' ' ).trim().slice( 0, 220 );
	}

	function resolveTargetElement( item ) {
		if ( ! articleEl ) {
			return null;
		}
		if ( item.block_identifier ) {
			const blockMatch = articleEl.querySelector( '[data-draftpin-block="' + item.block_identifier.replace( /"/g, '' ) + '"]' );
			if ( blockMatch ) {
				return blockMatch;
			}
		}
		if ( item.element_selector ) {
			try {
				const selMatch = articleEl.querySelector( item.element_selector );
				if ( selMatch ) {
					return selMatch;
				}
			} catch ( err ) {
				// Ignore invalid fallback selectors.
			}
		}
		return null;
	}

	function markSelectableTargets() {
		if ( ! articleEl ) {
			return;
		}
		articleEl.querySelectorAll( SELECTABLE_SELECTOR ).forEach( function ( el ) {
			el.setAttribute( 'data-draftpin-selectable', '1' );
		} );
	}

	function renderPins() {
		if ( ! pinsLayer ) {
			return;
		}
		while ( pinsLayer.firstChild ) {
			pinsLayer.removeChild( pinsLayer.firstChild );
		}

		state.feedback.forEach( function ( item ) {
			const target = resolveTargetElement( item );
			if ( ! target ) {
				return;
			}
			const rect = target.getBoundingClientRect();
			if ( rect.width === 0 && rect.height === 0 ) {
				return;
			}

			const pin = document.createElement( 'button' );
			pin.type = 'button';
			pin.className = 'draftpin-pin-marker' + ( item.status === 'resolved' ? ' is-resolved' : '' );
			pin.textContent = String( item.pin_number );
			pin.setAttribute( 'aria-label', 'View feedback #' + item.pin_number );
			pin.style.top = ( window.scrollY + rect.top - 10 ) + 'px';
			pin.style.left = Math.max( 8, window.scrollX + rect.left - 14 ) + 'px';

			pin.addEventListener( 'click', function ( event ) {
				event.stopPropagation();
				openDrawer();
				target.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			} );

			pinsLayer.appendChild( pin );
		} );

		if ( countEl ) {
			countEl.textContent = String( state.feedback.length );
		}
	}

	function clearPopup() {
		if ( state.popupEl ) {
			state.popupEl.remove();
			state.popupEl = null;
		}
		if ( state.selectedEl ) {
			state.selectedEl.classList.remove( 'draftpin-selected-target' );
			state.selectedEl = null;
		}
	}

	function openFeedbackPopup( targetEl, isGeneral ) {
		clearPopup();

		if ( targetEl ) {
			state.selectedEl = targetEl;
			targetEl.classList.add( 'draftpin-selected-target' );
		}

		const popup = document.createElement( 'div' );
		popup.className = 'draftpin-popup';
		popup.setAttribute( 'role', 'dialog' );
		popup.setAttribute( 'aria-label', 'Add DraftPin feedback' );

		if ( targetEl ) {
			const rect = targetEl.getBoundingClientRect();
			const top = Math.min( window.innerHeight - 290, Math.max( 20, rect.bottom + 10 ) );
			const left = Math.min( window.innerWidth - 340, Math.max( 12, rect.left ) );
			popup.style.top = top + 'px';
			popup.style.left = left + 'px';
		} else {
			popup.style.top = '50%';
			popup.style.left = '50%';
			popup.style.transform = 'translate(-50%, -50%)';
		}

		const heading = document.createElement( 'h4' );
		heading.textContent = isGeneral ? 'Add General Feedback' : 'Pin Feedback to ' + detectElementType( targetEl );
		popup.appendChild( heading );

		const excerptText = isGeneral ? '' : getElementExcerpt( targetEl );
		if ( excerptText ) {
			const excerpt = document.createElement( 'p' );
			excerpt.className = 'draftpin-popup-excerpt';
			excerpt.textContent = '"' + excerptText + '"';
			popup.appendChild( excerpt );
		}

		const nameInput = document.createElement( 'input' );
		nameInput.type = 'text';
		nameInput.maxLength = 120;
		nameInput.placeholder = cfg.settings && cfg.settings.require_reviewer_name ? 'Your name (required)' : 'Your name (optional)';
		nameInput.value = toolbarNameInput ? toolbarNameInput.value : '';
		popup.appendChild( nameInput );

		const textarea = document.createElement( 'textarea' );
		textarea.rows = 4;
		textarea.maxLength = ( cfg.settings && cfg.settings.max_feedback_length ) || 1500;
		textarea.placeholder = 'Describe the suggested change or note…';
		popup.appendChild( textarea );

		const actions = document.createElement( 'div' );
		actions.className = 'draftpin-popup-actions';

		const cancelBtn = document.createElement( 'button' );
		cancelBtn.type = 'button';
		cancelBtn.className = 'dp-tb-btn';
		cancelBtn.textContent = 'Cancel';
		cancelBtn.addEventListener( 'click', clearPopup );

		const submitBtn = document.createElement( 'button' );
		submitBtn.type = 'button';
		submitBtn.className = 'dp-tb-btn dp-tb-primary';
		submitBtn.textContent = 'Submit Feedback';

		submitBtn.addEventListener( 'click', function () {
			const reviewerName = nameInput.value.trim();
			const message = textarea.value.trim();
			if ( cfg.settings && cfg.settings.require_reviewer_name && ! reviewerName ) {
				showToast( 'Please enter your name.', 'error' );
				nameInput.focus();
				return;
			}
			if ( ! message ) {
				showToast( 'Please write a feedback message.', 'error' );
				textarea.focus();
				return;
			}

			submitBtn.disabled = true;
			submitBtn.textContent = 'Saving…';

			const blockHost = targetEl ? targetEl.closest( '[data-draftpin-block]' ) : null;
			const payload = {
				post_id: cfg.postId,
				reviewer_name: reviewerName,
				feedback_message: message,
				element_type: isGeneral ? 'general' : detectElementType( targetEl ),
				element_selector: isGeneral ? '' : buildStableSelector( targetEl ),
				block_identifier: blockHost ? blockHost.getAttribute( 'data-draftpin-block' ) : '',
				content_excerpt: excerptText,
				page_url: cfg.cleanPageUrl || window.location.origin + window.location.pathname,
			};

			fetch( cfg.restUrl, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-DraftPin-Token': cfg.token,
				},
				body: JSON.stringify( payload ),
			} )
				.then( function ( res ) {
					return res.json().then( function ( data ) {
						if ( ! res.ok ) {
							throw new Error( ( data && data.message ) || 'Could not submit feedback.' );
						}
						return data;
					} );
				} )
				.then( function ( data ) {
					if ( data.item ) {
						state.feedback.push( data.item );
					}
					if ( toolbarNameInput && reviewerName ) {
						toolbarNameInput.value = reviewerName;
					}
					clearPopup();
					renderPins();
					showToast( data.message || 'Feedback saved!', 'success' );
				} )
				.catch( function ( err ) {
					showToast( err.message, 'error' );
					submitBtn.disabled = false;
					submitBtn.textContent = 'Submit Feedback';
				} );
		} );

		actions.appendChild( cancelBtn );
		actions.appendChild( submitBtn );
		popup.appendChild( actions );
		document.body.appendChild( popup );
		state.popupEl = popup;
		textarea.focus();
	}

	function openDrawer() {
		if ( state.drawerEl ) {
			state.drawerEl.remove();
			state.drawerEl = null;
			return;
		}

		const drawer = document.createElement( 'aside' );
		drawer.className = 'draftpin-drawer';
		drawer.setAttribute( 'aria-label', 'Submitted feedback list' );

		const head = document.createElement( 'div' );
		head.className = 'draftpin-drawer-head';
		const title = document.createElement( 'h3' );
		title.style.margin = '0';
		title.textContent = 'Feedback (' + state.feedback.length + ')';
		const closeBtn = document.createElement( 'button' );
		closeBtn.type = 'button';
		closeBtn.className = 'dp-tb-btn';
		closeBtn.textContent = 'Close';
		closeBtn.addEventListener( 'click', function () {
			drawer.remove();
			state.drawerEl = null;
		} );
		head.appendChild( title );
		head.appendChild( closeBtn );
		drawer.appendChild( head );

		if ( state.feedback.length === 0 ) {
			const empty = document.createElement( 'p' );
			empty.textContent = 'No feedback pinned yet. Click any content element while Review Mode is on to leave your first note.';
			drawer.appendChild( empty );
		} else {
			state.feedback.forEach( function ( item ) {
				const card = document.createElement( 'div' );
				card.className = 'draftpin-drawer-item';

				const meta = document.createElement( 'div' );
				meta.style.fontSize = '12px';
				meta.style.fontWeight = '700';
				meta.textContent = '#' + item.pin_number + ' · ' + item.reviewer_name + ' · ' + ( item.status === 'resolved' ? 'Resolved' : 'Open' );
				card.appendChild( meta );

				const msg = document.createElement( 'p' );
				msg.style.fontSize = '13px';
				msg.style.margin = '6px 0';
				msg.textContent = item.feedback_message;
				card.appendChild( msg );

				if ( item.content_excerpt ) {
					const ex = document.createElement( 'p' );
					ex.className = 'draftpin-popup-excerpt';
					ex.textContent = '"' + item.content_excerpt + '"';
					card.appendChild( ex );
				}

				drawer.appendChild( card );
			} );
		}

		document.body.appendChild( drawer );
		state.drawerEl = drawer;
	}

	function setReviewMode( enabled ) {
		state.reviewMode = Boolean( enabled );
		document.body.classList.toggle( 'draftpin-review-active', state.reviewMode );
		if ( reviewToggleBtn ) {
			reviewToggleBtn.classList.toggle( 'is-active', state.reviewMode );
			reviewToggleBtn.setAttribute( 'aria-pressed', state.reviewMode ? 'true' : 'false' );
		}
		if ( ! state.reviewMode ) {
			clearPopup();
		}
	}

	if ( articleEl ) {
		articleEl.addEventListener( 'click', function ( event ) {
			if ( ! state.reviewMode ) {
				return;
			}
			const target = event.target.closest( SELECTABLE_SELECTOR );
			if ( ! target || ! articleEl.contains( target ) ) {
				return;
			}
			event.preventDefault();
			event.stopPropagation();
			openFeedbackPopup( target, false );
		}, true );
	}

	if ( reviewToggleBtn ) {
		reviewToggleBtn.addEventListener( 'click', function () {
			setReviewMode( ! state.reviewMode );
		} );
	}

	if ( addGeneralBtn ) {
		addGeneralBtn.addEventListener( 'click', function () {
			openFeedbackPopup( null, true );
		} );
	}

	if ( drawerToggleBtn ) {
		drawerToggleBtn.addEventListener( 'click', openDrawer );
	}

	if ( helpBtn ) {
		helpBtn.addEventListener( 'click', function () {
			showToast( 'Turn on Review Mode, then click any paragraph, heading, image, button, or block to pin feedback.' );
		} );
	}

	window.addEventListener( 'resize', renderPins );
	markSelectableTargets();
	setReviewMode( state.reviewMode );
	renderPins();
} )();
