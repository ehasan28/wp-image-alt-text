/**
 * Tiny toast notifications, bottom-right. window.oiatToast( message, type ).
 * type: 'success' (default) | 'error' | 'info'.
 *
 * @package Onylogy_Image_Alt_Text
 */
( function () {
	'use strict';

	function container() {
		var c = document.getElementById( 'oiat-toasts' );
		if ( ! c ) {
			c = document.createElement( 'div' );
			c.id = 'oiat-toasts';
			c.className = 'oiat-toasts';
			document.body.appendChild( c );
		}
		return c;
	}

	window.oiatToast = function ( message, type ) {
		type = type || 'success';
		var t = document.createElement( 'div' );
		t.className = 'oiat-toast oiat-toast-' + type;

		var icon = document.createElement( 'span' );
		icon.className = 'oiat-toast-icon';
		icon.textContent = type === 'error' ? '✕' : ( type === 'info' ? 'i' : '✓' );
		t.appendChild( icon );

		var msg = document.createElement( 'span' );
		msg.className = 'oiat-toast-msg';
		msg.textContent = message == null ? '' : String( message );
		t.appendChild( msg );

		container().appendChild( t );
		requestAnimationFrame( function () {
			t.classList.add( 'is-in' );
		} );

		setTimeout( function () {
			t.classList.remove( 'is-in' );
			setTimeout( function () {
				if ( t.parentNode ) {
					t.parentNode.removeChild( t );
				}
			}, 300 );
		}, 3500 );
	};
} )();
