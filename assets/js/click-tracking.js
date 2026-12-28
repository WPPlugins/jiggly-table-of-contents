/* Jiggly Table of Contents: privacy limited link click counts. */
( function () {
	'use strict';
	var config = window.jigglyTocClickTracking;
	if ( ! config || ! window.fetch ) {
		return;
	}
	document.addEventListener( 'click', function ( event ) {
		var link = event.target && event.target.closest ? event.target.closest( '.jiggly-toc__link' ) : null;
		var href = link ? link.getAttribute( 'href' ) || '' : '';
		var target;
		// A list of another post's headings is not counted for this page.
		if ( ! link || ! href || link.closest( '.jiggly-toc--other-post' ) ) {
			return;
		}
		try {
			target = new URL( href, window.location.href );
		} catch ( error ) {
			return;
		}
		if ( target.origin !== window.location.origin || target.hash.length < 2 ) {
			return;
		}
		var anchor;
		try {
			anchor = decodeURIComponent( target.hash.slice( 1 ) );
		} catch ( error ) {
			return;
		}
		var body = new URLSearchParams();
		body.set( 'action', config.action );
		body.set( 'nonce', config.nonce );
		body.set( 'post_id', String( config.postId ) );
		body.set( 'page', String( config.page || 1 ) );
		body.set( 'anchor', anchor );
		window.fetch( config.url, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString(),
			credentials: config.credentials || 'omit',
			keepalive: true
		} ).catch( function () {} );
	} );
}() );
