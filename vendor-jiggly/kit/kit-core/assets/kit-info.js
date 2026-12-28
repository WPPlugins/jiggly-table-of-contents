/**
 * Jiggly kit info icons. Opens one popover at a time on hover, keyboard
 * focus or click; positions it with position: fixed so card overflow never
 * clips it; supports pinning, Escape and outside-click close.
 */
( function () {
	'use strict';

	var wraps = Array.prototype.slice.call( document.querySelectorAll( '.jiggly-info-wrap' ) );
	if ( ! wraps.length ) {
		return;
	}

	var open = null;
	var pinned = false;
	var hoverTimer = null;
	var closeTimer = null;
	var raf = null;
	var suppressFocus = false;

	function popOf( wrap ) {
		return wrap.querySelector( '.jiggly-info-pop' );
	}

	function btnOf( wrap ) {
		return wrap.querySelector( '.jiggly-info' );
	}

	function position( wrap ) {
		var pop = popOf( wrap );
		var btn = btnOf( wrap );
		var vw = document.documentElement.clientWidth;
		var vh = document.documentElement.clientHeight;
		var width = Math.min( 320, vw - 24 );
		if ( width < 0 ) {
			width = 0;
		}
		pop.style.width = width + 'px';

		var rect = btn.getBoundingClientRect();
		var popHeight = pop.offsetHeight;
		var gap = 6;
		var top = rect.bottom + gap;
		if ( top + popHeight > vh - 12 ) {
			top = rect.top - popHeight - gap;
		}
		if ( top < 12 ) {
			top = 12;
		}
		var left = rect.left;
		if ( left + width > vw - 12 ) {
			left = vw - 12 - width;
		}
		if ( left < 12 ) {
			left = 12;
		}
		pop.style.top = Math.round( top ) + 'px';
		pop.style.left = Math.round( left ) + 'px';
	}

	function closePop( returnFocus ) {
		if ( ! open ) {
			return;
		}
		var wrap = open;
		var pop = popOf( wrap );
		var btn = btnOf( wrap );
		clearTimeout( hoverTimer );
		clearTimeout( closeTimer );
		if ( returnFocus && pop.contains( document.activeElement ) ) {
			suppressFocus = true;
			btn.focus();
		}
		pop.hidden = true;
		btn.setAttribute( 'aria-expanded', 'false' );
		open = null;
		pinned = false;
	}

	function openPop( wrap, pin ) {
		clearTimeout( hoverTimer );
		clearTimeout( closeTimer );
		if ( open && open !== wrap ) {
			closePop( false );
		}
		open = wrap;
		pinned = pin;
		var pop = popOf( wrap );
		var btn = btnOf( wrap );
		pop.hidden = false;
		btn.setAttribute( 'aria-expanded', 'true' );
		position( wrap );
	}

	function schedulePosition() {
		if ( ! open || raf ) {
			return;
		}
		raf = requestAnimationFrame( function () {
			raf = null;
			if ( open ) {
				position( open );
			}
		} );
	}

	wraps.forEach( function ( wrap ) {
		var btn = btnOf( wrap );

		btn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			e.stopPropagation();
			if ( open === wrap ) {
				if ( pinned ) {
					closePop( false );
				} else {
					pinned = true;
				}
			} else {
				openPop( wrap, true );
			}
		} );

		btn.addEventListener( 'focus', function () {
			if ( suppressFocus ) {
				suppressFocus = false;
				return;
			}
			clearTimeout( closeTimer );
			if ( open === wrap ) {
				return;
			}
			openPop( wrap, false );
		} );

		wrap.addEventListener( 'focusout', function ( e ) {
			if ( wrap.contains( e.relatedTarget ) ) {
				return;
			}
			if ( open === wrap && ! pinned ) {
				closePop( false );
			}
		} );

		wrap.addEventListener( 'pointerenter', function () {
			clearTimeout( closeTimer );
			if ( open === wrap ) {
				return;
			}
			hoverTimer = setTimeout( function () {
				openPop( wrap, false );
			}, 120 );
		} );

		wrap.addEventListener( 'pointerleave', function () {
			clearTimeout( hoverTimer );
			if ( open === wrap && ! pinned ) {
				closeTimer = setTimeout( function () {
					closePop( false );
				}, 200 );
			}
		} );
	} );

	document.addEventListener( 'click', function ( e ) {
		if ( ! open || ! pinned ) {
			return;
		}
		if ( ! open.contains( e.target ) ) {
			closePop( false );
		}
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' !== e.key && 'Esc' !== e.key ) {
			return;
		}
		if ( ! open ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		closePop( true );
	} );

	window.addEventListener( 'resize', schedulePosition );
	window.addEventListener( 'scroll', schedulePosition, true );
}() );
