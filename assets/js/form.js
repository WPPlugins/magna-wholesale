/* Dealer application form: inline validation and a busy state. */
( function () {
	'use strict';
	var forms = document.querySelectorAll( '[data-mwh-form]' );
	if ( ! forms.length ) {
		var thanks = document.querySelector( '[data-mwh-thanks]' );
		if ( thanks ) {
			thanks.scrollIntoView( { block: 'center' } );
		}
		return;
	}
	forms.forEach( setup );
	function setup( form ) {
	var maxBytes = parseInt( form.getAttribute( 'data-mwh-max' ), 10 ) || 5 * 1024 * 1024;
	function fieldOf( input ) {
		return input.closest( '.mwh-field' );
	}
	function check( input ) {
		var f = fieldOf( input );
		if ( ! f ) {
			return true;
		}
		var ok = input.checkValidity();
		var big = input.type === 'file' && input.files && input.files[ 0 ] && input.files[ 0 ].size > maxBytes;
		if ( big ) {
			ok = false;
		}
		var sizeErr = f.querySelector( '[data-mwh-size-err]' );
		if ( sizeErr ) {
			sizeErr.hidden = ! big;
		}
		f.classList.toggle( 'has-error', ! ok );
		input.setAttribute( 'aria-invalid', ok ? 'false' : 'true' );
		return ok;
	}
	form.querySelectorAll( 'input, select, textarea' ).forEach( function ( input ) {
		if ( input.type === 'hidden' || input.closest( '.mwh-hp' ) ) {
			return;
		}
		input.addEventListener( 'blur', function () {
			if ( input.value !== '' || fieldOf( input ) && fieldOf( input ).classList.contains( 'has-error' ) ) {
				check( input );
			}
		} );
		if ( input.type === 'file' ) {
			input.addEventListener( 'change', function () {
				check( input );
			} );
		}
		input.addEventListener( 'input', function () {
			var f = fieldOf( input );
			if ( f && f.classList.contains( 'has-error' ) ) {
				check( input );
			}
		} );
	} );
	form.addEventListener( 'submit', function ( e ) {
		var first = null;
		form.querySelectorAll( '[required]' ).forEach( function ( input ) {
			if ( ! check( input ) && ! first ) {
				first = input;
			}
		} );
		form.querySelectorAll( 'input[type=email], input[type=url], input[type=file]' ).forEach( function ( input ) {
			if ( ! check( input ) && ! first ) {
				first = input;
			}
		} );
		if ( first ) {
			e.preventDefault();
			first.focus();
			return;
		}
		var btn = form.querySelector( 'button[type=submit]' );
		if ( btn ) {
			btn.disabled = true;
			btn.classList.add( 'is-busy' );
		}
	} );
	var err = form.querySelector( '.mwh-field.has-error input, .mwh-field.has-error select, .mwh-field.has-error textarea' );
	if ( err ) {
		err.focus();
	}
	}
} )();
