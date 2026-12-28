/* Jiggly Table of Contents: full address heading links act as plain anchors on their own page. */
( function () {
	'use strict';
	var here = window.location;
	var hereQuery = new URLSearchParams( here.search );
	// A later page of comments (/comment-page-2/) shows the same headings, so it counts as the page itself.
	function withoutCommentPage( pathname ) {
		var parts = pathname.split( '/' ).filter( Boolean );
		if ( parts.length && parts[ parts.length - 1 ].indexOf( 'comment-page-' ) === 0 ) {
			parts.pop();
		}
		return parts.join( '/' );
	}
	var herePath = withoutCommentPage( here.pathname );
	Array.prototype.forEach.call( document.querySelectorAll( '.jiggly-toc a.jiggly-toc__link[data-jiggly-hash], a[data-jiggly-local][data-jiggly-hash]' ), function ( link ) {
		// Post content can carry this attribute too, so only an anchor is ever copied into the address.
		var hash = link.getAttribute( 'data-jiggly-hash' );
		if ( hash.indexOf( '#' ) !== 0 || link.origin !== here.origin || withoutCommentPage( link.pathname ) !== herePath ) {
			return;
		}
		// Plain permalinks name the post and its page in the query, so both must be the same.
		var query = new URLSearchParams( link.search );
		var same = hereQuery.get( 'page' ) === query.get( 'page' );
		query.forEach( function ( value, key ) {
			same = same && hereQuery.get( key ) === value;
		} );
		if ( same ) {
			link.setAttribute( 'href', hash );
		}
	} );
}() );
