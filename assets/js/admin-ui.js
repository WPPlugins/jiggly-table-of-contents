/**
 * Admin UI progressive enhancement: wizard focus, live TOC preview (300 ms debounce), and Advanced settings search.
 */
( function () {
	'use strict';
	document.documentElement.classList.add( 'jiggly-toc-js' );

	function focusWizardHeading() {
		var heading = document.getElementById( 'jiggly-toc-wizard-step-heading' );
		if ( heading ) {
			heading.focus();
		}
	}

	function collectSettings() {
		var settings = {};
		var fields = document.querySelectorAll( '[name^="jiggly_toc_settings["]' );
		if ( fields.length > 0 ) {
			for ( var i = 0; i < fields.length; i++ ) {
				var el = fields[ i ];
				var name = el.getAttribute( 'name' ) || '';
				var start = name.indexOf( '[' );
				var end = name.indexOf( ']', start + 1 );
				if ( start < 0 || end < 0 ) {
					continue;
				}
				var key = name.slice( start + 1, end );
				if ( '_tab' === key || '' === key ) {
					continue;
				}
				var isArray = name.indexOf( '[]', end ) >= 0;
				if ( isArray ) {
					if ( ! Array.isArray( settings[ key ] ) ) {
						settings[ key ] = [];
					}
					if ( el.checked ) {
						settings[ key ].push( el.value );
					}
					continue;
				}
				if ( 'checkbox' === el.type ) {
					settings[ key ] = el.checked ? '1' : '0';
				} else if ( 'radio' === el.type ) {
					if ( el.checked ) {
						settings[ key ] = el.value;
					}
				} else {
					settings[ key ] = el.value;
				}
			}
			return settings;
		}

		// Wizard Step 3 radios.
		var preset = document.querySelector( 'input[name="theme_preset"]:checked' );
		var theme = document.querySelector( 'input[name="color_theme"]:checked' );
		if ( preset ) {
			settings.theme_preset = preset.value;
		}
		if ( theme ) {
			settings.color_theme = theme.value;
		}
		return settings;
	}

	function initLivePreview() {
		var stage = document.querySelector( '[data-jiggly-toc-preview-stage]' );
		if ( ! stage ) {
			return;
		}

		function applyPreviewStyles( styles ) {
			var preview = stage.querySelector( '.jiggly-toc' );
			if ( ! preview || ! styles || 'object' !== typeof styles ) {
				return;
			}
			var properties = Object.keys( styles );
			for ( var i = 0; i < properties.length; i++ ) {
				var property = properties[ i ];
				if ( 0 === property.indexOf( '--jiggly-toc-' ) && 'string' === typeof styles[ property ] ) {
					preview.style.setProperty( property, styles[ property ] );
				}
			}
		}

		var initialStyles = stage.getAttribute( 'data-jiggly-toc-preview-styles' );
		if ( initialStyles ) {
			try {
				applyPreviewStyles( JSON.parse( initialStyles ) );
			} catch ( err ) {
				// Keep the saved preview when its style data cannot be read.
			}
		}

		if ( 'undefined' === typeof jigglyTocAdmin ) {
			return;
		}

		var timer = null;

		function requestPreview() {
			var settings = collectSettings();
			var body = new FormData();
			body.append( 'action', 'jiggly_toc_live_preview' );
			body.append( 'nonce', jigglyTocAdmin.nonce );

			var keys = Object.keys( settings );
			for ( var i = 0; i < keys.length; i++ ) {
				var k = keys[ i ];
				var val = settings[ k ];
				if ( Array.isArray( val ) ) {
					if ( 0 === val.length ) {
						body.append( 'settings[' + k + '][]', '' );
					} else {
						for ( var j = 0; j < val.length; j++ ) {
							body.append( 'settings[' + k + '][]', val[ j ] );
						}
					}
				} else {
					body.append( 'settings[' + k + ']', val );
				}
			}

			fetch( jigglyTocAdmin.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			} )
				.then( function ( resp ) {
					return resp.json();
				} )
				.then( function ( json ) {
					if ( json && json.success && json.data && 'string' === typeof json.data.html ) {
						stage.innerHTML = json.data.html;
						applyPreviewStyles( json.data.styles );
					}
				} )
				.catch( function () {
					// Keep existing preview on network error.
				} );
		}

		function schedulePreview() {
			if ( timer ) {
				clearTimeout( timer );
			}
			timer = setTimeout( requestPreview, 300 );
		}

		document.addEventListener( 'change', function ( evt ) {
			var t = evt.target;
			if ( ! t || ! t.name ) {
				return;
			}
			if ( 0 === t.name.indexOf( 'jiggly_toc_settings[' ) || 'theme_preset' === t.name || 'color_theme' === t.name ) {
				schedulePreview();
			}
		} );

		document.addEventListener( 'input', function ( evt ) {
			var t = evt.target;
			if ( ! t || ! t.name ) {
				return;
			}
			if ( 0 === t.name.indexOf( 'jiggly_toc_settings[' ) && ( 'text' === t.type || 'number' === t.type || 'TEXTAREA' === t.tagName ) ) {
				schedulePreview();
			}
		} );

		if ( window.jQuery ) {
			window.jQuery( function ( $ ) {
				$( '.jiggly-admin-form input.wp-color-picker' ).each( function () {
					var $input = $( this );
					$input.on( 'irischange change', function () {
						schedulePreview();
					} );
				} );
			} );
		}
	}

	function rowSearchText( row ) {
		var parts = [];
		var selectors = [ '.jiggly-row-label', '.jiggly-info-text', '.jiggly-desc', 'label', 'th' ];
		for ( var i = 0; i < selectors.length; i++ ) {
			var found = row.querySelectorAll( selectors[ i ] );
			for ( var j = 0; j < found.length; j++ ) {
				parts.push( found[ j ].textContent || '' );
			}
		}
		if ( 0 === parts.length ) {
			parts.push( row.textContent || '' );
		}
		return parts.join( ' ' ).toLowerCase();
	}

	function initSettingsSearch() {
		var box = document.querySelector( '.jiggly-toc-settings-search' );
		if ( ! box ) {
			return;
		}
		var input = document.getElementById( 'jiggly-toc-settings-search-input' );
		var clearBtn = box.querySelector( '.jiggly-toc-search-clear' );
		var status = document.getElementById( 'jiggly-toc-search-status' );
		var emptyMsg = box.querySelector( '.jiggly-toc-search-empty' );
		var formMain = document.querySelector( '.jiggly-form-main' );
		if ( ! input || ! formMain ) {
			return;
		}

		box.hidden = false;

		function filterRows() {
			var query = ( input.value || '' ).trim().toLowerCase();
			var rows = formMain.querySelectorAll( '.jiggly-row' );
			var visible = 0;

			for ( var i = 0; i < rows.length; i++ ) {
				var row = rows[ i ];
				var match = '' === query || rowSearchText( row ).indexOf( query ) >= 0;
				row.hidden = ! match;
				if ( match ) {
					visible++;
				}
			}

			var panels = formMain.querySelectorAll( '.jiggly-panel' );
			for ( var p = 0; p < panels.length; p++ ) {
				var panel = panels[ p ];
				var panelRows = panel.querySelectorAll( '.jiggly-row' );
				if ( 0 === panelRows.length ) {
					continue;
				}
				var anyVisible = false;
				for ( var r = 0; r < panelRows.length; r++ ) {
					if ( ! panelRows[ r ].hidden ) {
						anyVisible = true;
						break;
					}
				}
				panel.hidden = ! anyVisible;
			}

			if ( clearBtn ) {
				clearBtn.hidden = '' === query;
			}
			if ( emptyMsg ) {
				emptyMsg.hidden = ! ( '' !== query && 0 === visible );
			}
			if ( status ) {
				const words = 'undefined' === typeof jigglyTocAdmin ? {} : jigglyTocAdmin;
				if ( '' === query ) {
					status.textContent = '';
				} else if ( 0 === visible ) {
					status.textContent = words.noMatch || '';
				} else if ( 1 === visible ) {
					status.textContent = words.oneMatch || '';
				} else {
					status.textContent = ( words.manyMatch || '' ).replace( '%d', visible );
				}
			}
		}

		input.addEventListener( 'input', filterRows );
		input.addEventListener( 'keydown', function ( evt ) {
			if ( 'Escape' === evt.key ) {
				input.value = '';
				filterRows();
			}
		} );
		if ( clearBtn ) {
			clearBtn.addEventListener( 'click', function () {
				input.value = '';
				filterRows();
				input.focus();
			} );
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		focusWizardHeading();
		initLivePreview();
		initSettingsSearch();
	} );
}() );
