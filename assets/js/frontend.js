/* Jiggly Table of Contents: mobile collapse, sticky header offset, return link, and scroll spy. */
( function () {
	'use strict';
	// Give a jumped-to heading enough room to clear a sticky header. A jump offset the owner changed is left alone.
	var root = document.documentElement;
	// The heading a link hash points to, or null for any other target.
	var headingFor = function ( hash ) {
		var id = hash.slice( 1 );
		// Some anchor formats keep percent signs in the id itself, so the hash as written is tried first.
		var node = id ? document.getElementById( id ) : null;
		if ( ! node ) {
			try {
				id = decodeURIComponent( id );
			} catch ( error ) {
				// A stray percent sign: there is nothing more to try.
			}
			node = id ? document.getElementById( id ) : null;
		}
		// An alias is the second id of a heading that keeps its own id, so it gets the same room.
		// So does the list itself, which the return link jumps to.
		return node && ( node.classList.contains( 'jiggly-toc-heading' ) || node.classList.contains( 'jiggly-toc-alias' ) || node.classList.contains( 'jiggly-toc' ) ) ? node : null;
	};
	// The wide, short fixed or sticky bar on screen at this height right now, or 0. Its bottom edge otherwise. It is
	// looked for in the middle of the window, or at x, and never counted when it holds the list given.
	var barBottom = function ( y, above, x, list ) {
		var node = document.elementFromPoint( undefined === x ? window.innerWidth / 2 : x, y );
		var bottom = 0;
		for ( ; node && node !== document.body && node !== root; node = node.parentElement ) {
			var position = window.getComputedStyle( node ).position;
			var box = node.getBoundingClientRect();
			// Not a side column, a full screen menu or a sticky table of contents.
			if ( ( 'fixed' === position || 'sticky' === position ) && box.bottom > above && box.width >= window.innerWidth / 2 && box.bottom <= window.innerHeight * 0.4 && ! node.closest( '.jiggly-toc, .jiggly-toc-widget--sticky' ) && ! ( list && node.contains( list ) ) ) {
				bottom = Math.max( bottom, box.bottom );
			}
		}
		return bottom;
	};
	// The bottom edge of the bars stacked at the top right now, or 0.
	var barsBottom = function ( x, list ) {
		var bottom = 0;
		for ( var n = 0; n < 4; n++ ) {
			// The later probes find a bar with a gap above it: a floating one, or one kept 46 px down for a toolbar
			// that has scrolled away.
			var next = barBottom( bottom + 1, bottom, x, list ) || barBottom( bottom + 24, bottom, x, list ) || barBottom( bottom + 47, bottom, x, list );
			if ( ! next ) {
				break;
			}
			bottom = next;
		}
		return bottom;
	};
	// Set the heading's scroll margin from the bars stacked at the top now. Returns the room wanted, or 0 with no bar.
	var clearHeader = function ( heading ) {
		if ( undefined !== heading.jigglyMargin ) {
			heading.style.scrollMarginTop = heading.jigglyMargin;
			delete heading.jigglyMargin;
		}
		var autoOffset = document.elementFromPoint && '1' === window.getComputedStyle( root ).getPropertyValue( '--jiggly-toc-auto-offset' ).trim();
		if ( ! autoOffset && ! window.jigglyTocOffsetSelector ) {
			return 0;
		}
		var bottom = autoOffset ? barsBottom() : 0;
		if ( window.jigglyTocOffsetSelector ) {
			try {
				var measured = document.querySelector( window.jigglyTocOffsetSelector );
				if ( measured ) {
					var measuredBox = measured.getBoundingClientRect();
					if ( measuredBox.bottom > 0 && measuredBox.top < window.innerHeight ) {
						bottom = Math.max( bottom, measuredBox.bottom );
					}
				}
			} catch ( error ) {
				// The saved selector is validated, but a browser may still reject an unfamiliar token.
			}
		}
		// 7, not more: Pro marks a heading as current when it sits within 8 px below the header it measures.
		var wanted = bottom ? Math.round( bottom ) + 7 : 0;
		// The browser adds the page's scroll padding (WordPress sets it for the admin bar) to the margin.
		var margin = wanted - ( parseFloat( window.getComputedStyle( root ).scrollPaddingTop ) || 0 );
		if ( wanted && margin > parseFloat( window.getComputedStyle( heading ).scrollMarginTop ) ) {
			heading.jigglyMargin = heading.style.scrollMarginTop;
			heading.style.scrollMarginTop = margin + 'px';
		}
		return wanted;
	};
	// Some headers only become sticky, or hide and show, during the scroll. Look again once it has stopped.
	var settleTimer;
	var settle = function ( heading ) {
		var last = null;
		var tries = 0;
		var check = function () {
			var top = heading.getBoundingClientRect().top;
			if ( top !== last && ++tries < 30 ) {
				last = top;
				settleTimer = window.setTimeout( check, 100 );
				return;
			}
			var wanted = clearHeader( heading );
			// Jump again only when the heading is at the top of the window and the header covers or crowds it.
			if ( wanted && top > -1 && top < wanted - 1 ) {
				heading.scrollIntoView();
			}
		};
		window.clearTimeout( settleTimer );
		settleTimer = window.setTimeout( check, 100 );
	};
	// Capture runs before the browser follows the link, so the first jump uses the header as it is now.
	document.addEventListener( 'click', function ( event ) {
		var link = event.target && event.target.closest ? event.target.closest( 'a[href^="#"]' ) : null;
		var heading = link ? headingFor( link.getAttribute( 'href' ) ) : null;
		if ( heading ) {
			clearHeader( heading );
			settle( heading );
		}
	}, true );
	// A page opened on a heading link jumps before the header can be measured.
	window.addEventListener( 'load', function () {
		var heading = headingFor( window.location.hash );
		if ( heading ) {
			settle( heading );
		}
	} );
	if ( window.matchMedia && window.matchMedia( '(max-width: 767px)' ).matches ) {
		var boxes = document.querySelectorAll( '.jiggly-toc--mobile-collapse .jiggly-toc__details' );
		for ( var i = 0; i < boxes.length; i++ ) {
			boxes[ i ].removeAttribute( 'open' );
		}
	}
	// A sticky sidebar widget only travels as far as the box around it. Some themes wrap the widgets in a box no
	// taller than they are, so the boxes up to the column beside the article are stretched to the article's end.
	var stretched = [];
	var articleBeside = function ( column ) {
		var own = column.getBoundingClientRect();
		var others = column.parentElement ? column.parentElement.children : [];
		for ( var i = 0; i < others.length; i++ ) {
			var other = others[ i ];
			if ( other === column || ! ( other.matches( 'main, article' ) || other.querySelector( 'main, article, .entry-content' ) ) ) {
				continue;
			}
			var box = other.getBoundingClientRect();
			// Side by side only: on a phone the column sits below the article.
			if ( box.width && ( box.right <= own.left + 1 || box.left >= own.right - 1 ) && box.top < own.bottom && box.bottom > own.top ) {
				return box;
			}
		}
		return null;
	};
	// A box that hides its overflow stops position: sticky inside it, as around Enfold's sidebar. "clip" hides the
	// same way without doing that. A box that really scrolls is left alone, and so is one that would change size.
	var unclipped = [];
	// A box with a set or limited height does not grow with its content, so showing its overflow would let content
	// that arrives later spill out of it.
	var growsWithContent = function ( node ) {
		var probe = document.createElement( 'div' );
		probe.style.height = '100000px';
		node.appendChild( probe );
		var grows = node.offsetHeight >= 100000;
		node.removeChild( probe );
		return grows;
	};
	var unclip = function ( widget ) {
		if ( ! window.CSS || ! window.CSS.supports || ! window.CSS.supports( 'overflow', 'clip' ) ) {
			return;
		}
		for ( var node = widget.parentElement; node && node !== root; node = node.parentElement ) {
			// The body's overflow belongs to the window, and stops nothing, unless the html element has its own.
			if ( node === document.body ) {
				var top = window.getComputedStyle( root );
				if ( ( top.overflowX || 'visible' ) === 'visible' && ( top.overflowY || 'visible' ) === 'visible' ) {
					break;
				}
			}
			var style = window.getComputedStyle( node );
			var x = style.overflowX;
			var y = style.overflowY;
			// One hidden side makes the browser report "auto" for an unset other side.
			var across = 'auto' === x && node.scrollWidth <= node.clientWidth + 1;
			var down = 'auto' === y && node.scrollHeight <= node.clientHeight + 1;
			if ( ! ( ( 'hidden' === x && ( 'hidden' === y || down ) ) || ( 'hidden' === y && across ) ) ) {
				continue;
			}
			var before = {};
			// Only the height can be left to show, since a box can grow that way. The width is clipped either way.
			var change = { overflowX: 'hidden' === x || 'hidden' === y ? 'clip' : 'visible', overflowY: 'hidden' === y ? 'clip' : 'visible' };
			// Hidden overflow also kept floats and margins inside the box.
			if ( 'block' === style.display ) {
				change.display = 'flow-root';
			}
			// And it let a flex or grid item be narrower than its content.
			var around = node.parentElement ? window.getComputedStyle( node.parentElement ).display || '' : '';
			if ( around.indexOf( 'flex' ) !== -1 || around.indexOf( 'grid' ) !== -1 ) {
				change.minWidth = '0';
				change.minHeight = '0';
			}
			var width = node.offsetWidth;
			var height = node.offsetHeight;
			for ( var name in change ) {
				before[ name ] = node.style[ name ] || '';
				node.style[ name ] = change[ name ];
			}
			if ( node.offsetWidth !== width || node.offsetHeight !== height || ( 'visible' === change.overflowY && ! growsWithContent( node ) ) ) {
				for ( var back in before ) {
					node.style[ back ] = before[ back ];
				}
			} else {
				unclipped.push( { node: node, before: before } );
			}
		}
	};
	var stretchSidebars = function () {
		while ( stretched.length ) {
			stretched.pop().style.minHeight = '';
		}
		while ( unclipped.length ) {
			var held = unclipped.pop();
			for ( var name in held.before ) {
				held.node.style[ name ] = held.before[ name ];
			}
		}
		// A sticky list in a column of the content meets the same boxes.
		var lists = document.querySelectorAll( '.jiggly-toc--sticky' );
		for ( var s = 0; s < lists.length; s++ ) {
			if ( 'sticky' === window.getComputedStyle( lists[ s ] ).position ) {
				unclip( lists[ s ] );
			}
		}
		var widgets = document.querySelectorAll( '.jiggly-toc-widget--sticky' );
		for ( var i = 0; i < widgets.length; i++ ) {
			var widget = widgets[ i ];
			if ( 'sticky' !== window.getComputedStyle( widget ).position ) {
				continue;
			}
			unclip( widget );
			// Stretching with a widget below would let the list slide over it.
			if ( widget.nextElementSibling ) {
				continue;
			}
			var boxes = [];
			var article = null;
			for ( var node = widget.parentElement; node && node !== document.body && node !== root; node = node.parentElement ) {
				boxes.push( node );
				article = articleBeside( node );
				if ( article || node.nextElementSibling ) {
					break;
				}
			}
			if ( ! article ) {
				continue;
			}
			// From the column inward, so each inner box is measured after the one around it has grown.
			for ( var n = boxes.length - 1; n >= 0; n-- ) {
				var room = Math.floor( article.bottom - boxes[ n ].getBoundingClientRect().top );
				if ( room > boxes[ n ].getBoundingClientRect().height ) {
					boxes[ n ].style.minHeight = room + 'px';
					stretched.push( boxes[ n ] );
				}
			}
		}
	};
	// A theme's fixed or stuck header can cover the top of a stuck list. The list then sticks below the header, with
	// the gap it was set to have, up to 24 px: an offset raised to about the header's height was there to clear the
	// header, and is not added to it. afresh takes the gap again, since it can differ at another screen size.
	var placeStuck = function ( afresh ) {
		if ( ! document.elementFromPoint ) {
			return;
		}
		var lists = document.querySelectorAll( '.jiggly-toc-widget--sticky, .jiggly-toc--sticky' );
		for ( var i = 0; i < lists.length; i++ ) {
			var list = lists[ i ];
			var held = list.jigglyStuck;
			var scrolled = list.scrollTop;
			if ( held && true === afresh ) {
				list.style.top = held.top;
				list.style.maxHeight = held.maxHeight;
				held = list.jigglyStuck = null;
			}
			var style = window.getComputedStyle( list );
			var box = list.getBoundingClientRect();
			var gap = held ? held.gap : parseFloat( style.top ) || 0;
			var bottom = 'sticky' === style.position && box.width ? Math.round( barsBottom( box.left + box.width / 2, list ) ) : 0;
			if ( bottom > gap ) {
				if ( ! held ) {
					held = list.jigglyStuck = { top: list.style.top || '', maxHeight: list.style.maxHeight || '', gap: gap };
				}
				var top = bottom + Math.min( gap, 24 );
				list.style.top = top + 'px';
				list.style.maxHeight = 'calc(100vh - ' + top + 'px - 1em)';
			} else if ( held ) {
				list.style.top = held.top;
				list.style.maxHeight = held.maxHeight;
				list.jigglyStuck = null;
			}
			// A list the reader scrolled inside stays where it was.
			if ( scrolled ) {
				list.scrollTop = scrolled;
			}
		}
	};
	if ( document.querySelectorAll( '.jiggly-toc-widget--sticky' ).length || document.querySelectorAll( '.jiggly-toc--sticky' ).length ) {
		var placeTimer = 0;
		var settledTimer;
		// Once during the scroll, and once after it, when a header has finished shrinking or sliding away.
		var placeSoon = function () {
			if ( ! placeTimer ) {
				placeTimer = window.setTimeout( function () {
					placeTimer = 0;
					placeStuck();
				}, 100 );
			}
			window.clearTimeout( settledTimer );
			settledTimer = window.setTimeout( placeStuck, 450 );
		};
		var placeAfresh = function () {
			window.setTimeout( function () {
				placeStuck( true );
			}, 160 );
		};
		placeStuck();
		window.addEventListener( 'scroll', placeSoon, { passive: true } );
		window.addEventListener( 'load', placeAfresh );
		window.addEventListener( 'resize', placeAfresh, { passive: true } );
		var stretchTimer;
		var stretchSoon = function () {
			window.clearTimeout( stretchTimer );
			stretchTimer = window.setTimeout( stretchSidebars, 150 );
		};
		stretchSidebars();
		window.addEventListener( 'load', stretchSoon );
		window.addEventListener( 'resize', stretchSoon, { passive: true } );
		// Images and fonts arriving later change the article's height.
		if ( window.ResizeObserver ) {
			new window.ResizeObserver( stretchSoon ).observe( document.body );
		}
	}
	if ( ! window.IntersectionObserver ) {
		return;
	}
	var links = document.querySelectorAll( '[data-jiggly-toc-back]' );
	// Jiggly Dark Mode's floating toggle and the Pro floating Contents button can sit in the same corner as this link,
	// so when one of them shares the space, move the link above it. With neither on the page nothing is changed.
	var backTimer;
	var placeBackLinks = function () {
		var others = document.querySelectorAll( '.jiggly-dark-mode-toggle--floating, .jiggly-toc-pro__floating .jiggly-toc-pro__surface-button' );
		for ( var i = 0; i < links.length; i++ ) {
			var link = links[ i ];
			link.style.translate = '';
			var lift = 0;
			// One pass per obstacle: after a move the link may reach the next one up.
			for ( var pass = 0; pass < others.length; pass++ ) {
				for ( var n = 0; n < others.length; n++ ) {
					var own = link.getBoundingClientRect();
					var other = others[ n ].getBoundingClientRect();
					if ( ! own.width || ! other.width || own.right <= other.left || own.left >= other.right || own.bottom <= other.top || own.top >= other.bottom ) {
						continue;
					}
					lift += Math.round( other.top - 8 - own.bottom );
					link.style.translate = '0 ' + lift + 'px';
				}
			}
		}
	};
	var placeBackLinksSoon = function () {
		window.clearTimeout( backTimer );
		backTimer = window.setTimeout( placeBackLinks, 120 );
	};
	if ( links.length ) {
		window.addEventListener( 'scroll', placeBackLinksSoon, { passive: true } );
		window.addEventListener( 'resize', placeBackLinksSoon, { passive: true } );
		window.addEventListener( 'load', placeBackLinksSoon );
	}
	for( var j = 0; j < links.length; j++ ) {
		( function ( link ) {
			var toc = document.querySelector( link.getAttribute( 'href' ) );
			if ( ! toc ) {
				link.hidden = true;
				return;
			}
			link.hidden = true;
			new IntersectionObserver( function () {
				link.hidden = toc.getBoundingClientRect().bottom > 0;
				placeBackLinksSoon();
			} ).observe( toc );
		}( links[ j ] ) );
	}
	if ( ! window.IntersectionObserver ) {
		return;
	}
	var spyBoxes = document.querySelectorAll( '[data-jiggly-toc-spy]' );
	for ( var k = 0; k < spyBoxes.length; k++ ) {
		( function ( box ) {
			var spyLinks = box.querySelectorAll( '.jiggly-toc__link' );
			var targets = [];
			var targetLinks = [];
			var setActive = function ( activeLink ) {
				for ( var n = 0; n < spyLinks.length; n++ ) {
					if ( spyLinks[ n ] === activeLink ) {
						spyLinks[ n ].classList.add( 'jiggly-toc__link--active' );
						spyLinks[ n ].setAttribute( 'aria-current', 'location' );
					} else {
						spyLinks[ n ].classList.remove( 'jiggly-toc__link--active' );
						spyLinks[ n ].removeAttribute( 'aria-current' );
					}
				}
			};
			for ( var m = 0; m < spyLinks.length; m++ ) {
				var href = spyLinks[ m ].getAttribute( 'href' ) || '';
				var id = '';
				if ( '#' !== href.charAt( 0 ) ) {
					continue;
				}
				id = href.slice( 1 );
				var target = id ? document.getElementById( id ) : null;
				if ( ! target ) {
					try {
						id = decodeURIComponent( id );
					} catch ( error ) {
						// A stray percent sign: there is nothing more to try.
					}
					target = id ? document.getElementById( id ) : null;
				}
				if ( target ) {
					targets.push( target );
					targetLinks.push( spyLinks[ m ] );
				}
			}
			if ( ! targets.length ) {
				return;
			}
			var observer = new IntersectionObserver( function ( entries ) {
				var closest = null;
				for ( var p = 0; p < entries.length; p++ ) {
					if ( entries[ p ].isIntersecting && ( ! closest || Math.abs( entries[ p ].boundingClientRect.top ) < Math.abs( closest.boundingClientRect.top ) ) ) {
						closest = entries[ p ];
					}
				}
				if ( closest ) {
					setActive( targetLinks[ targets.indexOf( closest.target ) ] );
				}
			}, { rootMargin: '-15% 0px -70% 0px' } );
			for ( var q = 0; q < targets.length; q++ ) {
				observer.observe( targets[ q ] );
			}
			// A clicked heading lands above the observer band, so mark it at once instead of waiting for a scroll.
			var markHash = function () {
				var hash = window.location.hash;
				if ( ! hash ) {
					return;
				}
				for ( var r = 0; r < targetLinks.length; r++ ) {
					if ( targetLinks[ r ].getAttribute( 'href' ) === hash ) {
						setActive( targetLinks[ r ] );
						return;
					}
				}
			};
			box.addEventListener( 'click', function ( event ) {
				var link = event.target && event.target.closest ? event.target.closest( '.jiggly-toc__link' ) : null;
				if ( link && targetLinks.indexOf( link ) !== -1 ) {
					setActive( link );
				}
			} );
			window.addEventListener( 'hashchange', markHash );
			markHash();
		}( spyBoxes[ k ] ) );
	}
}() );
