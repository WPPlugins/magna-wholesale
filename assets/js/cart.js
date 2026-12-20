/*
 * Keeps the dealer minimum banner and the checkout buttons in step with the block cart and checkout.
 * The numbers come from the server (Store API cart -> extensions["magna-wholesale"].minimum), so the
 * banner always says exactly what the server will enforce. Settings ride on the banner's
 * data-mwh-minimum attribute, so optimizers that strip inline scripts cannot break it.
 */
( function () {
	'use strict';
	var banners = [];
	var cfg = {};
	var last = '';
	var tries = 0;
	var checkoutHadError = false;

	function isCheckout() {
		return !! document.querySelector( '.wp-block-woocommerce-checkout, .wc-block-checkout' );
	}

	function blockNote( short ) {
		var html = document.documentElement;
		if ( short && cfg.locked ) {
			html.setAttribute( 'data-mwh-locked', cfg.locked );
		} else {
			html.removeAttribute( 'data-mwh-locked' );
		}
		var onCheckout = isCheckout();
		var box = document.querySelector( onCheckout ? '.wc-block-checkout__actions' : '.wc-block-cart__submit' );
		var note = document.querySelector( '[data-mwh-checkout-note]' );
		if ( short && box && ! note && cfg.locked ) {
			note = document.createElement( 'p' );
			note.className = 'mwh mwh-checkout-locked';
			note.setAttribute( 'data-mwh-checkout-note', '' );
			note.textContent = cfg.locked;
			if ( onCheckout ) {
				box.insertBefore( note, box.firstChild );
			} else {
				box.appendChild( note );
			}
		} else if ( ! short && note && note.parentNode ) {
			note.parentNode.removeChild( note );
		}
	}

	function paint( st ) {
		var key = st ? [ st.ok, st.empty, st.pct, st.message ].join( '|' ) : 'none';
		var short = !! st && ! st.ok && ! st.empty;
		// The note's spot may render after the cart data, so it is checked on every store change.
		blockNote( short );
		if ( key === last ) {
			return;
		}
		last = key;
		document.body.classList.toggle( 'mwh-min-short', short );
		banners.forEach( function ( el ) {
			if ( ! st || st.empty ) {
				el.hidden = true;
				return;
			}
			el.hidden = false;
			el.classList.toggle( 'is-ok', !! st.ok );
			el.classList.toggle( 'is-short', ! st.ok );
			var t = el.querySelector( '.mwh-minimum__text' );
			var bar = el.querySelector( '.mwh-minimum__bar span' );
			if ( t && t.textContent !== st.message ) {
				t.textContent = st.message;
			}
			if ( bar ) {
				bar.style.width = Math.max( 0, Math.min( 100, st.pct || 0 ) ) + '%';
			}
		} );
	}

	function readStore( data ) {
		var store;
		try {
			store = data.select( 'wc/store/cart' );
		} catch ( e ) {
			return;
		}
		if ( ! store || ! store.getCartData ) {
			return;
		}
		var cart = store.getCartData();
		if ( ! cart || ! cart.extensions ) {
			return;
		}
		var ext = cart.extensions[ 'magna-wholesale' ];
		if ( ext && Object.prototype.hasOwnProperty.call( ext, 'minimum' ) ) {
			paint( ext.minimum );
		}
		// A failed "Place order" (for example the cart changed in another tab): fetch the cart again so
		// the banner shows the same thing as the error.
		try {
			var co = data.select( 'wc/store/checkout' );
			var err = co && co.hasError ? co.hasError() : false;
			if ( err && ! checkoutHadError && data.dispatch( 'wc/store/cart' ).invalidateResolutionForStore ) {
				data.dispatch( 'wc/store/cart' ).invalidateResolutionForStore();
			}
			checkoutHadError = err;
		} catch ( e ) {}
	}

	function start() {
		banners = Array.prototype.slice.call( document.querySelectorAll( '[data-mwh-minimum]' ) );
		if ( ! banners.length ) {
			return;
		}
		try {
			cfg = JSON.parse( banners[ 0 ].getAttribute( 'data-mwh-minimum' ) || '{}' ) || {};
		} catch ( e ) {
			cfg = {};
		}
		// Block carts load wp.data in the footer; wait for it rather than giving up.
		if ( ! window.wp || ! window.wp.data || ! window.wp.data.subscribe ) {
			if ( tries++ < 100 ) {
				window.setTimeout( start, 100 );
			}
			return;
		}
		var data = window.wp.data;
		data.subscribe( function () {
			readStore( data );
		} );
		readStore( data );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
