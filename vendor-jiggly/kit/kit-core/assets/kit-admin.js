/**
 * Jiggly kit admin screen behaviour: window.jigglyKit API, confirm dialog,
 * reset confirmation, unsaved-changes hint, collapsible cards, color pickers,
 * preview cards, JS action cards, and video panels.
 */
( function () {
	'use strict';

	var cfg = window.jigglyKitAdmin || {};
	var i18n = ( window.wp && window.wp.i18n ) ? window.wp.i18n : {};
	var __ = typeof i18n.__ === 'function' ? i18n.__ : function ( text ) {
		return text;
	};
	var sprintf = typeof i18n.sprintf === 'function' ? i18n.sprintf : function ( fmt ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var idx = 0;
		return String( fmt ).replace( /%[sd]/g, function () {
			return idx < args.length ? String( args[ idx++ ] ) : '';
		} );
	};

	/* Shared live region pair (one polite, one assertive for the whole screen). */
	var politeRegion = null;
	var assertiveRegion = null;
	var announceTimers = { polite: null, assertive: null };

	function ensureLiveRegions() {
		if ( politeRegion && politeRegion.isConnected && assertiveRegion && assertiveRegion.isConnected ) {
			return;
		}
		var host = document.body || document.documentElement;
		if ( ! host ) {
			return;
		}
		if ( ! politeRegion || ! politeRegion.isConnected ) {
			politeRegion = document.querySelector( '.jiggly-live-region[data-jiggly-live="polite"]' );
			if ( ! politeRegion ) {
				politeRegion = document.createElement( 'div' );
				politeRegion.className = 'screen-reader-text jiggly-live-region';
				politeRegion.setAttribute( 'data-jiggly-live', 'polite' );
				politeRegion.setAttribute( 'role', 'status' );
				politeRegion.setAttribute( 'aria-live', 'polite' );
				politeRegion.setAttribute( 'aria-atomic', 'true' );
				host.appendChild( politeRegion );
			}
		}
		if ( ! assertiveRegion || ! assertiveRegion.isConnected ) {
			assertiveRegion = document.querySelector( '.jiggly-live-region[data-jiggly-live="assertive"]' );
			if ( ! assertiveRegion ) {
				assertiveRegion = document.createElement( 'div' );
				assertiveRegion.className = 'screen-reader-text jiggly-live-region';
				assertiveRegion.setAttribute( 'data-jiggly-live', 'assertive' );
				assertiveRegion.setAttribute( 'role', 'alert' );
				assertiveRegion.setAttribute( 'aria-live', 'assertive' );
				assertiveRegion.setAttribute( 'aria-atomic', 'true' );
				host.appendChild( assertiveRegion );
			}
		}
	}

	function announce( text, level ) {
		var mode = ( 'assertive' === level ) ? 'assertive' : 'polite';
		ensureLiveRegions();
		var region = ( 'assertive' === mode ) ? assertiveRegion : politeRegion;
		if ( ! region ) {
			return;
		}
		if ( announceTimers[ mode ] ) {
			window.clearTimeout( announceTimers[ mode ] );
		}
		region.textContent = '';
		var msg = ( null === text || undefined === text ) ? '' : String( text );
		announceTimers[ mode ] = window.setTimeout( function () {
			region.textContent = msg;
		}, 20 );
	}

	/* In-page confirm dialog (replaces window.confirm). One dialog at a time;
	   Escape and backdrop cancel; focus returns to the opener. */
	var openConfirm = null;
	var confirmSeq = 0;

	function confirmDialog( options, onConfirm, returnFocus ) {
		options = options || {};
		var message = options.message || '';
		var opener = returnFocus || document.activeElement || null;

		var probe = document.createElement( 'dialog' );
		if ( typeof probe.showModal !== 'function' ) {
			var fallbackOk = !! window.confirm( message );
			if ( fallbackOk && typeof onConfirm === 'function' ) {
				onConfirm();
			}
			return Promise.resolve( fallbackOk );
		}

		if ( openConfirm && openConfirm.isConnected ) {
			openConfirm.close();
		}

		return new Promise( function ( resolve ) {
			var settled = false;
			function settle( ok ) {
				if ( settled ) {
					return;
				}
				settled = true;
				if ( ok && typeof onConfirm === 'function' ) {
					onConfirm();
				}
				resolve( !! ok );
			}

			confirmSeq += 1;
			var titleId = 'jiggly-confirm-title-' + confirmSeq;
			var msgId = 'jiggly-confirm-message-' + confirmSeq;
			var dialog = document.createElement( 'dialog' );
			dialog.className = 'jiggly-confirm';
			dialog.setAttribute( 'role', 'alertdialog' );
			dialog.setAttribute( 'aria-modal', 'true' );
			dialog.setAttribute( 'aria-labelledby', titleId );
			dialog.setAttribute( 'aria-describedby', msgId );

			var title = document.createElement( 'h2' );
			title.id = titleId;
			title.className = 'jiggly-confirm-title';
			title.textContent = options.title || '';

			var body = document.createElement( 'p' );
			body.id = msgId;
			body.className = 'jiggly-confirm-message';
			body.textContent = message;

			var cancelBtn = document.createElement( 'button' );
			cancelBtn.type = 'button';
			cancelBtn.className = 'jiggly-confirm-btn jiggly-confirm-cancel';
			cancelBtn.textContent = options.cancelLabel || __( 'Cancel', 'jiggly-table-of-contents' );

			var confirmBtn = document.createElement( 'button' );
			confirmBtn.type = 'button';
			confirmBtn.className = 'jiggly-confirm-btn' + ( options.danger ? ' jiggly-confirm-danger' : '' );
			confirmBtn.textContent = options.confirmLabel || __( 'Confirm', 'jiggly-table-of-contents' );

			var actions = document.createElement( 'div' );
			actions.className = 'jiggly-confirm-actions';
			actions.appendChild( cancelBtn );
			actions.appendChild( confirmBtn );

			dialog.appendChild( title );
			dialog.appendChild( body );
			dialog.appendChild( actions );

			function close( runConfirm ) {
				if ( dialog.open ) {
					dialog.close();
				}
				settle( runConfirm );
			}

			function restoreFocus( target ) {
				if ( target && target.isConnected && typeof target.focus === 'function' ) {
					target.focus();
					return;
				}
				var form = target ? ( target.form || ( target.closest ? target.closest( 'form' ) : null ) ) : null;
				if ( form && form.isConnected ) {
					form.setAttribute( 'tabindex', '-1' );
					form.focus();
					return;
				}
				var heading = document.querySelector( '.jiggly-admin h1' );
				if ( heading && heading.isConnected ) {
					heading.setAttribute( 'tabindex', '-1' );
					heading.focus();
				}
			}

			cancelBtn.addEventListener( 'click', function () {
				close( false );
			} );
			confirmBtn.addEventListener( 'click', function () {
				close( true );
			} );
			dialog.addEventListener( 'click', function ( e ) {
				if ( e.target === dialog ) {
					close( false );
				}
			} );
			dialog.addEventListener( 'close', function () {
				if ( openConfirm === dialog ) {
					openConfirm = null;
					restoreFocus( opener );
				}
				if ( dialog.parentNode ) {
					dialog.parentNode.removeChild( dialog );
				}
				settle( false );
			} );

			document.body.appendChild( dialog );
			openConfirm = dialog;
			dialog.showModal();
			cancelBtn.focus();
		} );
	}

	/* Busy state helper for buttons and controls. */
	function setBusy( el, on, label ) {
		if ( ! el || 1 !== el.nodeType ) {
			return;
		}
		var isInput = ( 'INPUT' === el.tagName );
		if ( on ) {
			if ( '1' !== el.getAttribute( 'data-jiggly-busy' ) ) {
				el.setAttribute( 'data-jiggly-busy', '1' );
				el.setAttribute( 'data-jiggly-orig-disabled', el.disabled ? '1' : '0' );
				el.setAttribute( 'data-jiggly-orig-label', isInput ? ( el.value || '' ) : ( el.textContent || '' ) );
			}
			el.setAttribute( 'aria-busy', 'true' );
			el.disabled = true;
			if ( 'string' === typeof label && '' !== label ) {
				if ( isInput ) {
					el.value = label;
				} else {
					el.textContent = label;
				}
			}
			return;
		}

		el.removeAttribute( 'aria-busy' );
		if ( el.hasAttribute( 'data-jiggly-orig-disabled' ) ) {
			el.disabled = ( '1' === el.getAttribute( 'data-jiggly-orig-disabled' ) );
			el.removeAttribute( 'data-jiggly-orig-disabled' );
		} else {
			el.disabled = false;
		}
		if ( el.hasAttribute( 'data-jiggly-orig-label' ) ) {
			var orig = el.getAttribute( 'data-jiggly-orig-label' ) || '';
			if ( isInput ) {
				el.value = orig;
			} else {
				el.textContent = orig;
			}
			el.removeAttribute( 'data-jiggly-orig-label' );
		}
		el.removeAttribute( 'data-jiggly-busy' );
	}

	/* Progress bar helper: determinate (0 to 100) or indeterminate (null). */
	function setProgress( el, value, label ) {
		if ( ! el || 1 !== el.nodeType ) {
			return;
		}
		var barWrap = el.classList && el.classList.contains( 'jiggly-progress' ) ? el : el.querySelector( '.jiggly-progress' );
		if ( ! barWrap ) {
			return;
		}
		var bar = barWrap.querySelector( '.jiggly-progress-bar' );
		var container = barWrap.parentNode || el;
		var textEl = container ? container.querySelector( '.jiggly-progress-text' ) : null;

		barWrap.hidden = false;
		if ( textEl ) {
			textEl.hidden = false;
		}

		if ( null === value || undefined === value ) {
			barWrap.removeAttribute( 'aria-valuenow' );
			barWrap.removeAttribute( 'data-jiggly-last-boundary' );
			barWrap.classList.add( 'is-indeterminate' );
			if ( bar ) {
				bar.style.inlineSize = '';
			}
			if ( 'string' === typeof label && '' !== label ) {
				barWrap.setAttribute( 'aria-valuetext', label );
				if ( textEl ) {
					textEl.textContent = label;
				}
			} else {
				barWrap.removeAttribute( 'aria-valuetext' );
				if ( textEl ) {
					textEl.textContent = __( 'Working...', 'jiggly-table-of-contents' );
				}
			}
			return;
		}

		var num = Math.max( 0, Math.min( 100, Math.round( Number( value ) || 0 ) ) );
		barWrap.classList.remove( 'is-indeterminate' );
		barWrap.setAttribute( 'aria-valuenow', String( num ) );
		barWrap.removeAttribute( 'aria-valuetext' );
		if ( bar ) {
			bar.style.inlineSize = num + '%';
		}
		var textVal = ( 'string' === typeof label && '' !== label )
			? label
			/* translators: %d: progress percentage, 0 to 100. */
			: sprintf( __( '%d%%', 'jiggly-table-of-contents' ), num );
		if ( textEl ) {
			textEl.textContent = textVal;
		}

		if ( 0 === num ) {
			barWrap.setAttribute( 'data-jiggly-last-boundary', '0' );
			return;
		}
		var crossed = Math.floor( num / 25 ) * 25;
		var prevBoundary = Number( barWrap.getAttribute( 'data-jiggly-last-boundary' ) || 0 );
		// A value below the last announced boundary means a new operation started: start counting again.
		if ( num < prevBoundary ) {
			prevBoundary = 0;
		}
		// The boundary is kept after 100, so a repeated progress( el, 100 ) does not announce again.
		barWrap.setAttribute( 'data-jiggly-last-boundary', String( Math.max( crossed, prevBoundary ) ) );
		if ( crossed > prevBoundary ) {
			var announceText = ( 'string' === typeof label && '' !== label )
				/* translators: 1: the progress label, 2: progress percentage. */
				? sprintf( __( '%1$s %2$d%%', 'jiggly-table-of-contents' ), label, crossed )
				/* translators: %d: progress percentage, 25, 50, 75 or 100. */
				: sprintf( __( 'Progress: %d%%', 'jiggly-table-of-contents' ), crossed );
			announce( announceText, 'polite' );
		}
	}

	/* Request helper: REST via wp.apiFetch or admin-ajax.php POST. */
	function extractErrorMessage( payload, fallback ) {
		if ( payload && 'object' === typeof payload ) {
			if ( payload.data && 'object' === typeof payload.data && 'string' === typeof payload.data.message && '' !== payload.data.message ) {
				return payload.data.message;
			}
			if ( payload.data && 'string' === typeof payload.data && '' !== payload.data ) {
				return payload.data;
			}
			if ( 'string' === typeof payload.message && '' !== payload.message ) {
				return payload.message;
			}
		}
		return fallback;
	}

	function request( endpoint, data ) {
		var genericError = __( 'The request failed. Please try again.', 'jiggly-table-of-contents' );
		if ( ! endpoint || 'string' !== typeof endpoint ) {
			return Promise.reject( new Error( genericError ) );
		}

		if ( 0 === endpoint.indexOf( '/' ) || 0 === endpoint.indexOf( 'rest:' ) ) {
			var restPath = 0 === endpoint.indexOf( 'rest:' ) ? endpoint.slice( 5 ) : endpoint;
			if ( ! window.wp || 'function' !== typeof window.wp.apiFetch ) {
				return Promise.reject( new Error( genericError ) );
			}
			var restPayload = {};
			if ( data instanceof window.FormData ) {
				data.forEach( function ( val, key ) {
					restPayload[ key ] = val;
				} );
			} else if ( data && 'object' === typeof data ) {
				restPayload = data;
			}
			return window.wp.apiFetch( {
				path: restPath,
				method: 'POST',
				data: restPayload
			} ).catch( function ( err ) {
				throw new Error( extractErrorMessage( err, genericError ) );
			} );
		}

		var ajaxUrl = cfg.ajaxUrl || window.ajaxurl || '';
		if ( ! ajaxUrl ) {
			return Promise.reject( new Error( genericError ) );
		}
		var fd = ( data instanceof window.FormData ) ? data : new window.FormData();
		if ( ! ( data instanceof window.FormData ) && data && 'object' === typeof data ) {
			Object.keys( data ).forEach( function ( k ) {
				if ( undefined !== data[ k ] && null !== data[ k ] ) {
					fd.append( k, String( data[ k ] ) );
				}
			} );
		}
		if ( fd.set ) {
			fd.set( 'action', endpoint );
		} else {
			fd.append( 'action', endpoint );
		}
		if ( ! fd.get || ! fd.get( '_wpnonce' ) ) {
			if ( fd.get && fd.get( 'nonce' ) ) {
				fd.append( '_wpnonce', fd.get( 'nonce' ) );
			}
		}

		return window.fetch( ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: fd
		} ).then( function ( response ) {
			return response.text().then( function ( raw ) {
				var parsed = null;
				try {
					parsed = JSON.parse( raw );
				} catch ( e ) {
					throw new Error( __( 'Unexpected server response. Please try again.', 'jiggly-table-of-contents' ) );
				}
				if ( ! response.ok || ! parsed || false === parsed.success ) {
					throw new Error( extractErrorMessage( parsed, genericError ) );
				}
				return undefined !== parsed.data ? parsed.data : parsed;
			} );
		}, function () {
			throw new Error( genericError );
		} );
	}

	/* Setting change observer for Easy and Advanced inputs. */
	function extractSettingId( el ) {
		if ( ! el || ! el.name ) {
			return '';
		}
		var match = el.name.match( /\[([^\]]+)\]$/ );
		return match ? match[ 1 ] : '';
	}

	function readSettingValues( ids ) {
		var wanted = {};
		ids.forEach( function ( id ) {
			wanted[ id ] = true;
		} );
		var result = {};
		var root = document.querySelector( '.jiggly-admin' ) || document;
		var controls = root.querySelectorAll( 'input, select, textarea' );
		var seenCheckboxes = {};

		Array.prototype.forEach.call( controls, function ( el ) {
			var sid = extractSettingId( el );
			if ( ! sid || ! wanted[ sid ] ) {
				return;
			}
			var type = ( el.type || '' ).toLowerCase();
			if ( 'checkbox' === type ) {
				seenCheckboxes[ sid ] = true;
				result[ sid ] = el.checked ? ( el.value || '1' ) : '0';
			} else if ( 'radio' === type ) {
				if ( el.checked ) {
					result[ sid ] = el.value;
				} else if ( undefined === result[ sid ] ) {
					result[ sid ] = '';
				}
			} else if ( 'hidden' === type ) {
				if ( ! seenCheckboxes[ sid ] && undefined === result[ sid ] ) {
					result[ sid ] = el.value;
				}
			} else {
				result[ sid ] = el.value;
			}
		} );
		return result;
	}

	function onChange( ids, cb ) {
		var idList = Array.isArray( ids ) ? ids.slice() : ( ids ? [ String( ids ) ] : [] );
		if ( 'function' !== typeof cb || 0 === idList.length ) {
			return function () {};
		}
		var idSet = {};
		idList.forEach( function ( id ) {
			idSet[ id ] = true;
		} );
		var timer = null;

		function handleEvent( event ) {
			var sid = extractSettingId( event.target );
			if ( ! sid || ! idSet[ sid ] ) {
				return;
			}
			if ( timer ) {
				window.clearTimeout( timer );
			}
			timer = window.setTimeout( function () {
				timer = null;
				cb( readSettingValues( idList ) );
			}, 150 );
		}

		document.addEventListener( 'change', handleEvent );
		document.addEventListener( 'input', handleEvent );

		return function () {
			if ( timer ) {
				window.clearTimeout( timer );
				timer = null;
			}
			document.removeEventListener( 'change', handleEvent );
			document.removeEventListener( 'input', handleEvent );
		};
	}

	/* Preview and action registries. */
	var previewRenderers = {};
	var actionHandlers = {};
	var easyReadyFired = false;
	var boundPreviews = [];

	function applyPreviewOutput( target, output ) {
		if ( output instanceof window.Node ) {
			target.textContent = '';
			target.appendChild( output );
			return;
		}
		target.textContent = ( null === output || undefined === output ) ? '' : String( output );
	}

	function bindPreviewCard( el ) {
		if ( -1 !== boundPreviews.indexOf( el ) ) {
			return;
		}
		var key = el.getAttribute( 'data-jiggly-preview' ) || '';
		var fn = previewRenderers[ key ];
		if ( 'function' !== typeof fn ) {
			return;
		}
		boundPreviews.push( el );

		var watch = [];
		var rawWatch = el.getAttribute( 'data-watch' ) || '[]';
		try {
			var parsed = JSON.parse( rawWatch );
			if ( Array.isArray( parsed ) ) {
				watch = parsed.map( String );
			}
		} catch ( e ) {
			watch = [];
		}

		var srLive = '0' !== el.getAttribute( 'data-sr-live' );
		var previewLabel = el.getAttribute( 'data-jiggly-label' ) || __( 'Preview', 'jiggly-table-of-contents' );
		var lastAnnounceAt = 0;

		function render( values, shouldAnnounce ) {
			var output = fn( values );
			applyPreviewOutput( el, output );
			if ( shouldAnnounce && srLive ) {
				var now = Date.now();
				if ( now - lastAnnounceAt >= 1000 ) {
					lastAnnounceAt = now;
					/* translators: %s: the preview card's label. */
					announce( sprintf( __( '%s updated.', 'jiggly-table-of-contents' ), previewLabel ), 'polite' );
				}
			}
		}

		render( readSettingValues( watch ), false );
		if ( watch.length > 0 ) {
			onChange( watch, function ( values ) {
				render( values, true );
			} );
		}
	}

	function bindChoiceThumb( el ) {
		if ( -1 !== boundPreviews.indexOf( el ) ) {
			return;
		}
		var key = el.getAttribute( 'data-jiggly-preview' ) || '';
		var fn = previewRenderers[ key ];
		if ( 'function' !== typeof fn ) {
			return;
		}
		boundPreviews.push( el );
		var tile = el.closest ? el.closest( '.jiggly-choice-tile' ) : null;
		var radio = tile ? tile.querySelector( '.jiggly-choice-input' ) : null;
		var choiceVal = radio ? radio.value : '';
		applyPreviewOutput( el, fn( { choice: choiceVal } ) );
	}

	function applyRegisteredPreviews( filterKey ) {
		var previews = document.querySelectorAll( '.jiggly-preview[data-jiggly-preview]' );
		Array.prototype.forEach.call( previews, function ( el ) {
			if ( ! filterKey || el.getAttribute( 'data-jiggly-preview' ) === filterKey ) {
				bindPreviewCard( el );
			}
		} );
		var thumbs = document.querySelectorAll( '[data-jiggly-preview]:not(.jiggly-preview)' );
		Array.prototype.forEach.call( thumbs, function ( el ) {
			if ( ! filterKey || el.getAttribute( 'data-jiggly-preview' ) === filterKey ) {
				bindChoiceThumb( el );
			}
		} );
	}

	function registerPreview( key, fn ) {
		if ( ! key || 'function' !== typeof fn ) {
			return;
		}
		previewRenderers[ String( key ) ] = fn;
		if ( easyReadyFired ) {
			applyRegisteredPreviews( String( key ) );
		}
	}

	function registerAction( key, fn ) {
		if ( ! key || 'function' !== typeof fn ) {
			return;
		}
		actionHandlers[ String( key ) ] = fn;
	}

	/* Public API surface (spec 2.5). */
	window.jigglyKit = {
		version: cfg.version || '',
		confirm: confirmDialog,
		announce: announce,
		busy: setBusy,
		progress: setProgress,
		request: request,
		onChange: onChange,
		registerPreview: registerPreview,
		registerAction: registerAction
	};

	window.jigglyAdminUtil = {
		confirm: confirmDialog
	};

	/* Color pickers (requires WordPress wp-color-picker). */
	if ( window.jQuery && window.jQuery.fn.wpColorPicker ) {
		window.jQuery( '.jiggly-color' ).wpColorPicker( {
			change: function ( event, ui ) {
				event.target.value = ui.color.toString();
				var form = event.target.closest ? event.target.closest( '.jiggly-admin-form' ) : null;
				if ( form ) {
					form.classList.add( 'is-dirty' );
				}
			},
			clear: function ( event ) {
				var form = event.target.closest ? event.target.closest( '.jiggly-admin-form' ) : null;
				if ( form ) {
					form.classList.add( 'is-dirty' );
				}
			}
		} );
	}

	/* Confirm before reset. */
	var reset = document.querySelector( '.jiggly-reset-form' );
	if ( reset ) {
		reset.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var button = reset.querySelector( '[type="submit"]' );
			confirmDialog( {
				title: __( 'Reset settings?', 'jiggly-table-of-contents' ) || cfg.confirmResetTitle,
				message: __( 'This resets the settings to their defaults. Anything stored outside the settings is kept.', 'jiggly-table-of-contents' ) || cfg.confirmResetMessage,
				confirmLabel: __( 'Reset settings', 'jiggly-table-of-contents' ) || cfg.confirmResetButton,
				cancelLabel: __( 'Cancel', 'jiggly-table-of-contents' ) || cfg.confirmCancel,
				danger: true
			}, null, button ).then( function ( ok ) {
				if ( ok ) {
					HTMLFormElement.prototype.submit.call( reset );
				}
			} );
		} );
	}

	/* Collapsible cards. */
	Array.prototype.slice.call( document.querySelectorAll( '.jiggly-collapsible' ) ).forEach( function ( card ) {
		var btn = card.querySelector( '.jiggly-panel-toggle' );
		var body = card.querySelector( '.jiggly-panel-body' );
		if ( ! btn || ! body ) {
			return;
		}
		var key = 'jiggly-collapse-' + ( card.getAttribute( 'data-group' ) || '' );
		try {
			var stored = window.sessionStorage.getItem( key );
			if ( '1' === stored ) {
				body.hidden = false;
				btn.setAttribute( 'aria-expanded', 'true' );
			} else if ( '0' === stored ) {
				body.hidden = true;
				btn.setAttribute( 'aria-expanded', 'false' );
			}
		} catch ( e ) {}
		btn.addEventListener( 'click', function () {
			var collapsed = body.hidden;
			body.hidden = ! collapsed;
			btn.setAttribute( 'aria-expanded', collapsed ? 'true' : 'false' );
			try {
				window.sessionStorage.setItem( key, collapsed ? '1' : '0' );
			} catch ( e ) {}
		} );
	} );

	/* Execute an action card form via registered JS handler or request(). */
	function runActionForm( form ) {
		var button = form.querySelector( 'button[type="submit"], input[type="submit"]' );
		if ( button && '1' === button.getAttribute( 'data-jiggly-busy' ) ) {
			return;
		}
		var cardEl = form.closest ? form.closest( '.jiggly-card' ) : null;
		var resultEl = cardEl ? cardEl.querySelector( '.jiggly-action-result' ) : null;
		var progressEl = cardEl ? cardEl.querySelector( '.jiggly-progress' ) : null;
		var endpoint = form.getAttribute( 'data-endpoint' ) || '';
		var handlerKey = form.getAttribute( 'data-handler' ) || '';
		var cardId = form.getAttribute( 'data-card' ) || '';
		var pluginId = form.getAttribute( 'data-plugin' ) || cfg.pluginId || '';

		if ( button ) {
			setBusy( button, true, __( 'Working', 'jiggly-table-of-contents' ) );
		}
		// Optional Cancel (button `cancel => true`): shown while busy; handlers poll ctx.cancelled() between steps.
		var cancelBtn = form.querySelector( '.jiggly-action-cancel' );
		var cancelled = false;
		function onCancel() {
			cancelled = true;
			cancelBtn.disabled = true;
			announce( __( 'Canceling after the current step.', 'jiggly-table-of-contents' ), 'polite' );
		}
		if ( cancelBtn ) {
			cancelBtn.disabled = false;
			cancelBtn.hidden = false;
			cancelBtn.addEventListener( 'click', onCancel );
		}
		if ( progressEl ) {
			setProgress( progressEl, null );
		}
		if ( resultEl ) {
			resultEl.classList.remove( 'is-error' );
			resultEl.textContent = '';
		}

		var promise;
		if ( handlerKey ) {
			var fn = actionHandlers[ handlerKey ];
			if ( 'function' !== typeof fn ) {
				promise = Promise.reject( new Error( __( 'No action handler is registered.', 'jiggly-table-of-contents' ) ) );
			} else {
				try {
					promise = Promise.resolve( fn( {
						card: cardId,
						plugin: pluginId,
						form: form,
						progress: function ( value, label ) {
							if ( progressEl ) {
								setProgress( progressEl, value, label );
							}
						},
						announce: announce,
						cancelled: function () {
							return cancelled;
						}
					} ) );
				} catch ( err ) {
					promise = Promise.reject( err );
				}
			}
		} else {
			promise = request( endpoint, new window.FormData( form ) );
		}

		function cleanup() {
			if ( button ) {
				setBusy( button, false );
			}
			if ( cancelBtn ) {
				cancelBtn.removeEventListener( 'click', onCancel );
				cancelBtn.hidden = true;
			}
			form.removeAttribute( 'data-confirmed' );
		}

		promise.then( function ( data ) {
			if ( progressEl && ! cancelled ) {
				setProgress( progressEl, 100 );
			}
			var msg = ( data && 'string' === typeof data.message )
				? data.message
				: ( 'string' === typeof data ? data : ( cancelled ? __( 'Canceled.', 'jiggly-table-of-contents' ) : __( 'Done.', 'jiggly-table-of-contents' ) ) );
			if ( resultEl ) {
				resultEl.classList.remove( 'is-error' );
				resultEl.textContent = msg;
				// A handler may return { message, node } to add details (lists, disclosures) built with DOM APIs.
				if ( data && data.node && 1 === data.node.nodeType ) {
					resultEl.appendChild( data.node );
				}
			}
			announce( msg, 'polite' );
		} ).catch( function ( err ) {
			var errMsg = ( err && err.message ) ? err.message : __( 'The request failed. Please try again.', 'jiggly-table-of-contents' );
			if ( resultEl ) {
				resultEl.classList.add( 'is-error' );
				resultEl.textContent = errMsg;
			}
			announce( errMsg, 'assertive' );
		} ).then( cleanup, cleanup );
	}

	/* Delegated confirmation and JS enhancement for action forms and links. */
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target && event.target.closest ? event.target.closest( 'form.jiggly-action-form, form[data-confirm-title]' ) : null;
		if ( ! form ) {
			return;
		}
		var isJsAction = form.hasAttribute( 'data-endpoint' ) || form.hasAttribute( 'data-handler' );
		var button = form.querySelector( 'button[type="submit"], input[type="submit"]' );
		if ( button && '1' === button.getAttribute( 'data-jiggly-busy' ) ) {
			event.preventDefault();
			return;
		}
		if ( form.hasAttribute( 'data-confirm-title' ) && '1' !== form.getAttribute( 'data-confirmed' ) ) {
			event.preventDefault();
			confirmDialog( {
				title: form.getAttribute( 'data-confirm-title' ) || '',
				message: form.getAttribute( 'data-confirm-message' ) || '',
				danger: '1' === form.getAttribute( 'data-confirm-danger' ),
				confirmLabel: __( 'Confirm', 'jiggly-table-of-contents' ) || cfg.confirmOk,
				cancelLabel: __( 'Cancel', 'jiggly-table-of-contents' ) || cfg.confirmCancel
			}, null, button || form ).then( function ( ok ) {
				if ( ! ok ) {
					return;
				}
				form.setAttribute( 'data-confirmed', '1' );
				if ( isJsAction ) {
					runActionForm( form );
				} else {
					form.submit();
				}
			} );
			return;
		}
		if ( isJsAction ) {
			event.preventDefault();
			runActionForm( form );
		}
	} );

	document.addEventListener( 'click', function ( event ) {
		var link = event.target && event.target.closest ? event.target.closest( 'a[data-confirm-title]' ) : null;
		if ( ! link ) {
			return;
		}
		event.preventDefault();
		var href = link.getAttribute( 'href' ) || '';
		var target = link.getAttribute( 'target' ) || '';
		confirmDialog( {
			title: link.getAttribute( 'data-confirm-title' ) || '',
			message: link.getAttribute( 'data-confirm-message' ) || '',
			danger: '1' === link.getAttribute( 'data-confirm-danger' ),
			confirmLabel: __( 'Confirm', 'jiggly-table-of-contents' ) || cfg.confirmOk,
			cancelLabel: __( 'Cancel', 'jiggly-table-of-contents' ) || cfg.confirmCancel
		}, null, link ).then( function ( ok ) {
			if ( ! ok ) {
				return;
			}
			if ( '_blank' === target ) {
				window.open( href, '_blank', 'noopener' );
			} else if ( href ) {
				window.location.href = href;
			}
		} );
	} );

	/*
	 * Unsaved changes hint on the Advanced and Easy forms.
	 * A tool with its own save button sits inside the form; mark its root with data-jiggly-no-dirty.
	 */
	var skipsDirty = function ( target ) {
		return !! ( target && target.closest && target.closest( '[data-jiggly-no-dirty]' ) );
	};
	var advForm = document.querySelector( '.jiggly-admin-form' );
	if ( advForm ) {
		var markDirty = function ( event ) {
			if ( skipsDirty( event.target ) ) {
				return;
			}
			advForm.classList.add( 'is-dirty' );
		};
		advForm.addEventListener( 'change', markDirty );
		advForm.addEventListener( 'input', markDirty );
	}
	var easyForm = document.getElementById( 'jiggly-easy-form' );
	if ( easyForm ) {
		var easySaveBar = document.querySelector( '.jiggly-savebar' );
		var markEasyDirty = function ( event ) {
			if ( event.target && event.target.form === easyForm && ! skipsDirty( event.target ) ) {
				easyForm.classList.add( 'is-dirty' );
				if ( easySaveBar ) {
					easySaveBar.classList.add( 'is-dirty' );
				}
			}
		};
		document.addEventListener( 'change', markEasyDirty );
		document.addEventListener( 'input', markEasyDirty );

		/*
		 * One setting may appear in two cards (for example a status card master switch and a toggles card row).
		 * Keep every checkbox with the same name in step, so all copies post the same value and the last one
		 * in the form never silently overrides the one the user changed.
		 */
		document.addEventListener( 'change', function ( event ) {
			var el = event.target;
			if ( ! el || el.form !== easyForm || 'checkbox' !== el.type || ! el.name ) {
				return;
			}
			Array.prototype.forEach.call( easyForm.elements, function ( other ) {
				if ( other !== el && 'checkbox' === other.type && other.name === el.name && ! other.disabled ) {
					other.checked = el.checked;
				}
			} );
		} );
	}

	/* Choice tiles: move the selected state with the checked radio. */
	document.addEventListener( 'change', function ( event ) {
		var input = event.target;
		if ( ! input || ! input.classList || ! input.classList.contains( 'jiggly-choice-input' ) ) {
			return;
		}
		var group = input.closest( 'fieldset' ) || document;
		group.querySelectorAll( '.jiggly-choice-tile' ).forEach( function ( tile ) {
			var radio = tile.querySelector( '.jiggly-choice-input' );
			if ( ! radio ) {
				var forId = tile.getAttribute( 'for' );
				radio = forId ? document.getElementById( forId ) : null;
			}
			tile.classList.toggle( 'is-selected', !! ( radio && radio.checked ) );
		} );
	} );

	/* Keep the active rail tab scrolled into view on narrow screens. */
	var activeRailTab = document.querySelector( '.jiggly-rail .nav-tab-active' );
	if ( activeRailTab && activeRailTab.scrollIntoView ) {
		activeRailTab.scrollIntoView( { inline: 'nearest', block: 'nearest' } );
	}

	/* Video panels: persist collapsed state per panel and load video only on play click. */
	document.querySelectorAll( 'details.jiggly-video' ).forEach( function ( videoDetails ) {
		videoDetails.addEventListener( 'toggle', function () {
			if ( ! cfg.ajaxUrl ) {
				return;
			}
			var plugin = videoDetails.getAttribute( 'data-plugin' ) || '';
			var nonce = videoDetails.getAttribute( 'data-nonce' ) || '';
			if ( ! plugin || ! nonce ) {
				return;
			}
			var data = new window.FormData();
			data.append( 'action', 'jiggly_kit_video_state' );
			data.append( '_ajax_nonce', nonce );
			data.append( 'plugin', plugin );
			var card = videoDetails.getAttribute( 'data-card' ) || '';
			if ( card ) {
				data.append( 'card', card );
			}
			data.append( 'collapsed', videoDetails.open ? '0' : '1' );
			window.fetch( cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: data
			} );
		} );

		var playBtn = videoDetails.querySelector( '.jiggly-video-play' );
		if ( playBtn ) {
			playBtn.addEventListener( 'click', function () {
				var src720 = playBtn.getAttribute( 'data-src-720' );
				var src = ( src720 && window.innerWidth <= 1280 ) ? src720 : playBtn.getAttribute( 'data-src' );
				if ( ! src ) {
					return;
				}
				var video = document.createElement( 'video' );
				video.controls = true;
				video.autoplay = true;
				video.playsInline = true;
				video.preload = 'none';
				video.width = 480;
				video.src = src;
				var captions = playBtn.getAttribute( 'data-captions' );
				if ( captions ) {
					var track = document.createElement( 'track' );
					track.kind = 'captions';
					track.src = captions;
					video.appendChild( track );
				}
				var errorBox = videoDetails.querySelector( '.jiggly-video-error' );
				if ( errorBox ) {
					video.addEventListener( 'error', function () {
						if ( ! errorBox.hidden ) {
							return;
						}
						var msg = errorBox.textContent;
						errorBox.appendChild( document.createTextNode( ' ' ) );
						var link = document.createElement( 'a' );
						link.href = src;
						link.textContent = src;
						link.target = '_blank';
						link.rel = 'noopener';
						errorBox.appendChild( link );
						errorBox.hidden = false;
						announce( msg, 'polite' );
					} );
				}
				playBtn.parentNode.replaceChild( video, playBtn );
			} );
		}
	} );

	/* Initialize Easy tab previews and dispatch jiggly:easy-ready once. */
	function initEasyTab() {
		if ( easyReadyFired ) {
			return;
		}
		if ( ! document.querySelector( '.jiggly-easy' ) ) {
			return;
		}
		ensureLiveRegions();
		applyRegisteredPreviews();
		// JS-only action buttons render disabled for the no-JS case; JavaScript is here, so enable them.
		Array.prototype.forEach.call( document.querySelectorAll( '[data-jiggly-needs-js="1"]' ), function ( b ) {
			b.disabled = false;
			b.removeAttribute( 'data-jiggly-needs-js' );
		} );
		easyReadyFired = true;
		document.dispatchEvent( new window.CustomEvent( 'jiggly:easy-ready', {
			detail: { id: cfg.pluginId || '' }
		} ) );
	}

	/* Quick setup wizard: step-by-step navigation with focus and live announcements. */
	function initSetupWizard() {
		var wrap = document.querySelector( '.jiggly-setup' );
		if ( ! wrap ) {
			return;
		}
		var steps = Array.prototype.slice.call( wrap.querySelectorAll( '.jiggly-setup-step' ) );
		if ( ! steps.length ) {
			return;
		}
		ensureLiveRegions();
		wrap.classList.add( 'is-js' );
		var current = 0;

		function showStep( idx, moveFocus ) {
			if ( idx < 0 ) {
				idx = 0;
			}
			if ( idx >= steps.length ) {
				idx = steps.length - 1;
			}
			current = idx;
			steps.forEach( function ( step, i ) {
				step.hidden = ( i !== current );
				var prev = step.querySelector( '.jiggly-setup-prev' );
				if ( prev ) {
					prev.hidden = ( i === 0 );
				}
				var next = step.querySelector( '.jiggly-setup-next' );
				if ( next ) {
					next.hidden = ( i === steps.length - 1 );
				}
			} );
			if ( moveFocus ) {
				var h2 = steps[ current ].querySelector( '.jiggly-setup-step-title' );
				if ( h2 && h2.focus ) {
					h2.focus();
				}
				announce( sprintf( __( 'Step %1$d of %2$d', 'jiggly-table-of-contents' ), current + 1, steps.length ), 'polite' );
			}
		}

		steps.forEach( function ( step ) {
			var prev = step.querySelector( '.jiggly-setup-prev' );
			if ( prev ) {
				prev.addEventListener( 'click', function () {
					showStep( current - 1, true );
				} );
			}
			var next = step.querySelector( '.jiggly-setup-next' );
			if ( next ) {
				next.addEventListener( 'click', function () {
					showStep( current + 1, true );
				} );
			}
		} );

		showStep( 0, false );
	}

	/* Copy buttons (Connect an AI assistant panel): data-jiggly-copy="#id" copies that field's text. */
	function initCopyButtons() {
		var buttons = document.querySelectorAll( '[data-jiggly-copy]' );
		Array.prototype.forEach.call( buttons, function ( btn ) {
			btn.addEventListener( 'click', function () {
				var target = document.querySelector( btn.getAttribute( 'data-jiggly-copy' ) );
				if ( ! target ) {
					return;
				}
				var text = 'value' in target ? target.value : target.textContent;
				var done = function () {
					announce( __( 'Copied to the clipboard.', 'jiggly-table-of-contents' ), 'polite' );
				};
				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					navigator.clipboard.writeText( text ).then( done, function () {
						target.select();
						announce( __( 'Press Ctrl+C to copy.', 'jiggly-table-of-contents' ), 'polite' );
					} );
					return;
				}
				if ( target.select ) {
					target.select();
					try {
						if ( document.execCommand( 'copy' ) ) {
							done();
						}
					} catch ( e ) {
						/* The text stays selected so the person can copy it by hand. */
					}
				}
			} );
		} );
	}

	/* One-time cache guidance after a settings save. */
	function initCacheDialog() {
		var dialog = document.querySelector( '.jiggly-cache-dialog' );
		if ( ! dialog ) {
			return;
		}
		var returnFocus = document.activeElement;
		var closeButton = dialog.querySelector( '[data-jiggly-cache-close]' );
		var fallback = typeof dialog.showModal !== 'function';

		function restoreFocus() {
			if ( returnFocus && returnFocus.focus ) {
				returnFocus.focus();
			}
		}

		function closeDialog() {
			if ( ! fallback && dialog.open && typeof dialog.close === 'function' ) {
				dialog.close();
				return;
			}
			dialog.removeAttribute( 'open' );
			dialog.hidden = true;
			restoreFocus();
		}

		if ( closeButton ) {
			closeButton.addEventListener( 'click', closeDialog );
		}
		dialog.addEventListener( 'click', function ( event ) {
			if ( event.target === dialog ) {
				closeDialog();
			}
		} );
		dialog.addEventListener( 'cancel', function ( event ) {
			event.preventDefault();
			closeDialog();
		} );
		dialog.addEventListener( 'close', restoreFocus );
		document.addEventListener( 'keydown', function ( event ) {
			if ( fallback && 'Escape' === event.key && dialog.hasAttribute( 'open' ) ) {
				closeDialog();
			}
		} );

		if ( fallback ) {
			dialog.classList.add( 'is-fallback' );
			dialog.setAttribute( 'open', '' );
		} else {
			dialog.showModal();
		}
		if ( closeButton ) {
			closeButton.focus();
		}
	}

	/* Keep requires notes in sync with unsaved controls. PHP still owns the first paint. */
	function initLiveRequires() {
		var rows = Array.prototype.slice.call( document.querySelectorAll( '[data-jiggly-requires]' ) );
		if ( ! rows.length ) {
			return;
		}
		function valueFor( key ) {
			var controls = Array.prototype.slice.call( document.querySelectorAll( '[name$="[' + key + ']"], [name$="[' + key + '][]"]' ) );
			var radios = controls.filter( function ( control ) { return 'radio' === control.type; } );
			if ( radios.length ) {
				var selected = radios.find( function ( control ) { return control.checked; } );
				return selected ? selected.value : '';
			}
			var checkbox = controls.find( function ( control ) { return 'checkbox' === control.type; } );
			if ( checkbox ) {
				return checkbox.checked ? checkbox.value : '0';
			}
			return controls.length ? controls[ controls.length - 1 ].value : undefined;
		}
		function update() {
			rows.forEach( function ( row ) {
				var requires;
				try {
					requires = JSON.parse( row.getAttribute( 'data-jiggly-requires' ) || '{}' );
				} catch ( error ) {
					requires = {};
				}
				var unmet = Object.keys( requires ).some( function ( key ) {
					var actual = valueFor( key );
					return undefined === actual || actual != requires[ key ]; // eslint-disable-line eqeqeq
				} );
				var note = row.querySelector( '.jiggly-requires' );
				row.classList.toggle( 'jiggly-greyed', unmet );
				if ( note ) {
					note.hidden = ! unmet;
				}
			} );
		}
		document.addEventListener( 'change', update );
	}

	/* Update any opt-in position preview from the two nudge fields. */
	function initNudgePreviews() {
		document.querySelectorAll( '[data-jiggly-nudge-preview]' ).forEach( function ( preview ) {
			var prefix = preview.getAttribute( 'data-jiggly-nudge-preview' );
			var fieldPrefix = prefix.split( '_' ).join( '-' );
			var x = document.getElementById( 'jiggly-field-' + fieldPrefix + '-nudge-x' );
			var y = document.getElementById( 'jiggly-field-' + fieldPrefix + '-nudge-y' );
			function update() {
				preview.style.setProperty( '--jiggly-nudge-x', ( parseInt( x && x.value, 10 ) || 0 ) + 'px' );
				preview.style.setProperty( '--jiggly-nudge-y', ( parseInt( y && y.value, 10 ) || 0 ) + 'px' );
			}
			if ( x && y ) {
				x.addEventListener( 'input', update );
				y.addEventListener( 'input', update );
			}
		} );
	}

	function initAll() {
		initEasyTab();
		initSetupWizard();
		initCopyButtons();
		initCacheDialog();
		initLiveRequires();
		initNudgePreviews();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', initAll );
	} else {
		initAll();
	}
}() );
