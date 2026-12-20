/* Magna Wholesale admin. */
( function () {
	'use strict';
	var cfg = window.magna_wh_admin || {};

	document.querySelectorAll( '[data-mwh-filter]' ).forEach( function ( input ) {
		var sel = input.getAttribute( 'data-mwh-filter' );
		input.addEventListener( 'input', function () {
			var q = input.value.trim().toLowerCase();
			document.querySelectorAll( sel ).forEach( function ( el ) {
				el.hidden = q !== '' && ( el.getAttribute( 'data-search' ) || '' ).indexOf( q ) === -1;
			} );
		} );
	} );

	document.querySelectorAll( '[data-mwh-decide]' ).forEach( function ( box ) {
		var tabs = box.querySelectorAll( '[data-mwh-pane]' );
		tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function () {
				var name = tab.getAttribute( 'data-mwh-pane' );
				tabs.forEach( function ( t ) {
					var on = t === tab;
					t.classList.toggle( 'is-active', on );
					t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				} );
				box.querySelectorAll( '[data-pane]' ).forEach( function ( p ) {
					var on = p.getAttribute( 'data-pane' ) === name;
					p.hidden = ! on;
					p.classList.toggle( 'is-active', on );
				} );
				var first = box.querySelector( '[data-pane="' + name + '"] textarea, [data-pane="' + name + '"] select' );
				if ( first ) {
					first.focus();
				}
			} );
		} );
	} );

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '[data-mwh-confirm]' );
		if ( btn ) {
			var key = btn.getAttribute( 'data-mwh-confirm' );
			var msg = key === 'remove' ? cfg.confirmRemove : cfg.confirmDecline;
			if ( msg && ! window.confirm( msg ) ) {
				e.preventDefault();
			}
		}
	} );

	document.addEventListener( 'change', function ( e ) {
		if ( e.target.matches( 'input[type=color]' ) ) {
			var out = e.target.parentNode.querySelector( '[data-mwh-color-out]' );
			if ( out ) {
				out.textContent = e.target.value;
			}
		}
	} );

	var toast = document.querySelector( '.mwh-toast--ok' );
	if ( toast && window.history && window.history.replaceState ) {
		var url = new URL( window.location.href );
		url.searchParams.delete( 'mwh_msg' );
		window.history.replaceState( null, '', url.toString() );
	}
} )();
