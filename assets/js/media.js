/**
 * Per-field AI generation UI inside the attachment edit panel.
 *
 * For every field enabled in Settings (Alt, Caption, Description, Title) a
 * control is rendered with: Generate → shows a suggestion → "Use in …" pushes
 * it into the matching native field and saves it → Regenerate. In Auto mode the
 * suggestion is pushed automatically.
 *
 * @package WP_Image_Alt_Text
 */
( function ( $ ) {
	'use strict';

	if ( typeof window.WPIAT_MEDIA === 'undefined' ) {
		return;
	}
	var cfg = window.WPIAT_MEDIA;

	// Native field selectors across the grid modal, two-column modal, and the
	// classic attachment edit screen.
	var SELECTORS = {
		alt: [
			'.setting[data-setting="alt"] textarea',
			'.setting[data-setting="alt"] input',
			'#attachment_alt',
			'textarea[name="_wp_attachment_image_alt"]',
		],
		caption: [
			'.setting[data-setting="caption"] textarea',
			'#attachment_caption',
			'textarea[name="excerpt"]',
		],
		description: [
			'.setting[data-setting="description"] textarea',
			'#attachment_content',
			'textarea[name="content"]',
		],
		title: [
			'.setting[data-setting="title"] input',
			'#title',
			'input[name="post_title"]',
		],
	};

	function findField( field ) {
		var list = SELECTORS[ field ] || SELECTORS.alt;
		for ( var i = 0; i < list.length; i++ ) {
			var el = document.querySelector( list[ i ] );
			if ( el ) {
				return el;
			}
		}
		return null;
	}

	function post( path, data ) {
		return fetch( cfg.restUrl + path, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify( data ),
		} ).then( function ( r ) {
			return r.json().then( function ( j ) {
				return { status: r.status, data: j };
			} );
		} );
	}

	function pushToField( id, field, text, statusEl ) {
		var el = findField( field );
		if ( el ) {
			el.value = text;
			$( el ).trigger( 'input' ).trigger( 'change' );
		}
		// Also save server-side so it sticks even without clicking Update.
		post( '/apply', { id: id, field: field, text: text } ).then( function () {
			if ( statusEl ) {
				statusEl.textContent = cfg.i18n.pushed;
			}
			if ( window.wpiatToast ) {
				window.wpiatToast( cfg.i18n.pushed );
			}
		} );
	}

	function generate( box ) {
		var id = parseInt( box.getAttribute( 'data-id' ), 10 );
		var field = box.getAttribute( 'data-field' ) || 'alt';
		var btn = box.querySelector( '.wpiat-generate-btn' );
		var out = box.querySelector( '.wpiat-media-out' );
		var textarea = box.querySelector( '.wpiat-media-text' );
		var status = box.querySelector( '.wpiat-inline-status' );

		btn.disabled = true;
		status.textContent = cfg.i18n.generating;

		post( '/generate', { id: id, field: field, apply: false, force: true } ).then( function ( res ) {
			btn.disabled = false;
			btn.textContent = cfg.i18n.regenerate;

			if ( ! res.data || ! res.data.ok ) {
				status.textContent = cfg.i18n.error + ' ' + ( ( res.data && res.data.message ) || '' );
				return;
			}

			status.textContent = '';
			textarea.value = res.data.text;
			out.hidden = false;

			if ( cfg.mode === 'auto' ) {
				pushToField( id, field, res.data.text, status );
			}
		} ).catch( function ( err ) {
			btn.disabled = false;
			status.textContent = cfg.i18n.error + ' ' + ( err && err.message ? err.message : '' );
		} );
	}

	$( document ).on( 'click', '.wpiat-generate-btn, .wpiat-media-regen', function ( e ) {
		e.preventDefault();
		var box = this.closest( '.wpiat-media-box' );
		if ( box ) {
			generate( box );
		}
	} );

	$( document ).on( 'click', '.wpiat-media-push', function ( e ) {
		e.preventDefault();
		var box = this.closest( '.wpiat-media-box' );
		if ( ! box ) {
			return;
		}
		var id = parseInt( box.getAttribute( 'data-id' ), 10 );
		var field = box.getAttribute( 'data-field' ) || 'alt';
		var textarea = box.querySelector( '.wpiat-media-text' );
		var status = box.querySelector( '.wpiat-inline-status' );
		pushToField( id, field, textarea.value, status );
	} );
} )( jQuery );
