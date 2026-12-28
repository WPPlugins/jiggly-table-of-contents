( function () {
	'use strict';

	function announce( wrapper ) {
		var region = document.querySelector( '.jiggly-live-region[data-jiggly-live="polite"]' );
		if ( ! region ) {
			region = wrapper.querySelector( '.jiggly-yt-live' );
			if ( ! region ) {
				region = document.createElement( 'span' );
				region.className = 'jiggly-yt-live';
				region.setAttribute( 'role', 'status' );
				region.setAttribute( 'aria-live', 'polite' );
				region.setAttribute( 'aria-atomic', 'true' );
				wrapper.appendChild( region );
			}
		}
		region.textContent = wrapper.getAttribute( 'data-loaded' ) || 'Video loaded.';
	}

	/*
	 * 1.12.14: one press plays. Some browsers refuse autoplay with sound inside the new iframe, so the viewer had
	 * to press play a second time. After the press we tell the player to play through the YouTube IFrame API
	 * postMessage channel (no extra script loads from YouTube). If it is still not playing about 1.5 s later, the
	 * browser blocked sound: we mute, play, and show a "Tap for sound" button that turns the sound on and then
	 * hides itself. Same behavior as the Jiggly theme player (theme 0.1.44).
	 */
	var playerCount = 0;

	function autoPlay( frame, wrapper ) {
		var origin = 'https://www.youtube-nocookie.com';
		var n = ++playerCount;
		var state = -1;
		var started = false;
		function post( data ) {
			if ( frame.contentWindow ) {
				data.id = n;
				data.channel = 'widget';
				frame.contentWindow.postMessage( JSON.stringify( data ), origin );
			}
		}
		function cmd( func ) {
			post( { event: 'command', func: func, args: [] } );
		}
		function showSound() {
			if ( wrapper.querySelector( '.jiggly-yt-sound' ) ) {
				return;
			}
			var sound = document.createElement( 'button' );
			sound.type = 'button';
			sound.className = 'jiggly-yt-sound';
			sound.textContent = wrapper.getAttribute( 'data-sound' ) || 'Tap for sound';
			sound.addEventListener( 'click', function () {
				cmd( 'unMute' );
				cmd( 'playVideo' );
				if ( sound.parentNode ) {
					sound.parentNode.removeChild( sound );
				}
				frame.focus();
			} );
			wrapper.appendChild( sound );
		}
		function check() {
			// 1 = playing, 3 = buffering (it is already trying to play with sound).
			if ( 1 !== state && 3 !== state ) {
				cmd( 'mute' );
				cmd( 'playVideo' );
				showSound();
			}
		}
		function start() {
			if ( started ) {
				return;
			}
			started = true;
			cmd( 'playVideo' );
			window.setTimeout( check, 1500 );
		}
		window.addEventListener( 'message', function ( e ) {
			if ( e.source !== frame.contentWindow || e.origin !== origin || 'string' !== typeof e.data ) {
				return;
			}
			var msg;
			try {
				msg = JSON.parse( e.data );
			} catch ( err ) {
				return;
			}
			if ( ! msg ) {
				return;
			}
			if ( msg.info && 'number' === typeof msg.info.playerState ) {
				state = msg.info.playerState;
			}
			if ( 'onReady' === msg.event ) {
				start();
			}
		} );
		frame.addEventListener( 'load', function () {
			// Ask the player to send its events (onReady, state changes) over postMessage.
			post( { event: 'listening' } );
			// Backstop if the ready event never arrives.
			window.setTimeout( start, 2500 );
		} );
	}

	function setup( wrapper ) {
		if ( wrapper.getAttribute( 'data-jiggly-yt-ready' ) ) {
			return;
		}
		var button = wrapper.querySelector( '.jiggly-yt-play' );
		if ( ! button ) {
			return;
		}
		wrapper.setAttribute( 'data-jiggly-yt-ready', '1' );
		button.addEventListener( 'click', function () {
			var id = wrapper.getAttribute( 'data-jiggly-yt' ) || '';
			if ( 11 !== id.length ) {
				return;
			}
			var src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent( id ) + '?rel=0&modestbranding=1&playsinline=1&autoplay=1&enablejsapi=1&cc_load_policy=0';
			var start = parseInt( wrapper.getAttribute( 'data-start' ) || '0', 10 );
			if ( start > 0 ) {
				src += '&start=' + start;
			}
			var frame = document.createElement( 'iframe' );
			frame.src = src;
			frame.title = wrapper.getAttribute( 'data-title' ) || 'Watch the video';
			frame.loading = 'lazy';
			frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
			frame.allowFullscreen = true;
			frame.referrerPolicy = 'strict-origin-when-cross-origin';
			autoPlay( frame, wrapper );
			button.parentNode.replaceChild( frame, button );
			frame.focus();
			announce( wrapper );
		} );
	}

	function init( root ) {
		var scope = root && root.querySelectorAll ? root : document;
		if ( scope.matches && scope.matches( '[data-jiggly-yt]' ) ) {
			setup( scope );
		}
		scope.querySelectorAll( '[data-jiggly-yt]' ).forEach( setup );
	}

	window.jigglyYoutube = window.jigglyYoutube || {};
	window.jigglyYoutube.init = init;
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () { init( document ); } );
	} else {
		init( document );
	}
}() );
