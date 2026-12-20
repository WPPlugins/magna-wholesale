/* Magna Wholesale quick order. No dependencies. */
( function () {
	'use strict';
	var cfg = window.magna_wh_quick;
	var form = document.querySelector( '[data-mwh-quick]' );
	if ( ! cfg || ! form ) {
		return;
	}
	var rowsEl = form.querySelector( '[data-mwh-rows]' );
	var totalEl = form.querySelector( '[data-mwh-total]' );
	var countEl = form.querySelector( '[data-mwh-count]' );
	var saveEl = form.querySelector( '[data-mwh-save]' );
	var submit = form.querySelector( '[data-mwh-submit]' );
	var rows = [];
	var cache = {};
	var pending = {};
	var timer = null;
	var uid = 0;

	function money( n ) {
		var v = Number( n || 0 ).toFixed( cfg.decimals );
		var parts = v.split( '.' );
		parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, ',' );
		return cfg.currency + parts.join( '.' );
	}
	function fmt( s, n ) {
		return String( s ).replace( '%d', n ).replace( '%s', n );
	}
	function el( tag, cls, text ) {
		var e = document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		if ( text !== undefined && text !== null ) {
			e.textContent = text;
		}
		return e;
	}
	function norm( code ) {
		return String( code || '' ).trim().replace( /^'+/, '' );
	}

	function newRow( code, qty ) {
		return { id: ++uid, code: norm( code ), qty: Math.max( 1, parseInt( qty, 10 ) || 1 ), item: null, state: code ? 'loading' : 'empty' };
	}

	function addLines( list ) {
		var added = 0;
		list.forEach( function ( l ) {
			var code = norm( l.code );
			if ( ! code ) {
				return;
			}
			var existing = rows.filter( function ( r ) {
				return r.code.toLowerCase() === code.toLowerCase();
			} )[ 0 ];
			if ( existing ) {
				existing.qty += Math.max( 1, parseInt( l.qty, 10 ) || 1 );
				return;
			}
			var blank = rows.filter( function ( r ) {
				return r.state === 'empty';
			} )[ 0 ];
			if ( ! blank && rows.length >= cfg.limit ) {
				return;
			}
			var r = newRow( code, l.qty );
			if ( l.item ) {
				r.item = l.item;
				r.state = 'ok';
				cache[ code.toLowerCase() ] = l.item;
			}
			if ( blank ) {
				rows.splice( rows.indexOf( blank ), 1, r );
			} else {
				rows.push( r );
			}
			added++;
			if ( r.state === 'loading' ) {
				queue( r.code );
			}
		} );
		if ( rows.length >= cfg.limit ) {
			flash( fmt( cfg.i18n.limit, cfg.limit ) );
		}
		ensureBlank();
		render();
		return added;
	}

	function ensureBlank() {
		if ( rows.length < cfg.limit && ! rows.some( function ( r ) { return r.state === 'empty'; } ) ) {
			rows.push( newRow( '', 1 ) );
		}
	}

	function queue( code ) {
		var key = code.toLowerCase();
		if ( cache.hasOwnProperty( key ) ) {
			apply( code, cache[ key ] );
			return;
		}
		pending[ code ] = true;
		clearTimeout( timer );
		timer = setTimeout( flush, 250 );
	}

	function flush() {
		var codes = Object.keys( pending );
		pending = {};
		if ( ! codes.length ) {
			return;
		}
		var chunks = [];
		for ( var i = 0; i < codes.length; i += 50 ) {
			chunks.push( codes.slice( i, i + 50 ) );
		}
		chunks.forEach( function ( chunk ) {
			var url = cfg.rest + 'lookup?codes=' + encodeURIComponent( chunk.join( ',' ) );
			fetch( url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( data ) {
					var items = ( data && data.items ) || {};
					chunk.forEach( function ( c ) {
						var item = items.hasOwnProperty( c ) ? items[ c ] : null;
						cache[ c.toLowerCase() ] = item;
						apply( c, item );
					} );
					render();
				} )
				.catch( function () {
					chunk.forEach( function ( c ) {
						apply( c, null );
					} );
					render();
				} );
		} );
	}

	function apply( code, item ) {
		rows.forEach( function ( r ) {
			if ( r.code.toLowerCase() === code.toLowerCase() ) {
				r.item = item;
				r.state = item ? 'ok' : 'missing';
			}
		} );
	}

	function stockText( item ) {
		if ( item.stock === 'outofstock' ) {
			return cfg.i18n.outStock;
		}
		if ( item.stock === 'onbackorder' ) {
			return cfg.i18n.backorder;
		}
		return item.qty !== null && item.qty !== undefined ? cfg.i18n.inStock + ' (' + item.qty + ')' : cfg.i18n.inStock;
	}

	function render() {
		var focusId = document.activeElement && document.activeElement.getAttribute( 'data-row' );
		var focusCls = document.activeElement && document.activeElement.getAttribute( 'data-k' );
		var caret = document.activeElement && document.activeElement.selectionStart;
		rowsEl.textContent = '';
		var total = 0, save = 0, lines = 0, units = 0, n = 0;
		rows.forEach( function ( r ) {
			var row = el( 'div', 'mwh-row mwh-row--' + r.state );
			row.setAttribute( 'role', 'row' );
			var c1 = el( 'span', 'mwh-cell mwh-cell--code' );
			var input = el( 'input' );
			input.type = 'text';
			input.value = r.code;
			input.placeholder = 'SKU';
			input.setAttribute( 'aria-label', 'SKU' );
			input.setAttribute( 'data-row', r.id );
			input.setAttribute( 'data-k', 'code' );
			input.addEventListener( 'change', function () {
				var v = norm( input.value );
				if ( v === r.code ) {
					return;
				}
				r.code = v;
				r.item = null;
				r.state = v ? 'loading' : 'empty';
				if ( v ) {
					queue( v );
				}
				ensureBlank();
				render();
			} );
			input.addEventListener( 'paste', function ( e ) {
				var text = ( e.clipboardData || window.clipboardData ).getData( 'text' );
				if ( /[\n\t,;]/.test( text.trim() ) ) {
					e.preventDefault();
					var list = parse( text );
					if ( r.state === 'empty' ) {
						rows.splice( rows.indexOf( r ), 1 );
					}
					addLines( list );
				}
			} );
			input.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Enter' ) {
					e.preventDefault();
					input.dispatchEvent( new Event( 'change' ) );
					var next = rowsEl.querySelector( '[data-k="code"][data-row="' + ( rows[ rows.indexOf( r ) + 1 ] || {} ).id + '"]' );
					if ( next ) {
						next.focus();
					}
				}
			} );
			c1.appendChild( input );
			row.appendChild( c1 );

			var c2 = el( 'span', 'mwh-cell mwh-cell--product' );
			var c3 = el( 'span', 'mwh-cell mwh-cell--price' );
			var c5 = el( 'span', 'mwh-cell mwh-cell--total' );
			if ( r.state === 'loading' ) {
				c2.appendChild( el( 'span', 'mwh-muted mwh-pulse', cfg.i18n.looking ) );
			} else if ( r.state === 'missing' ) {
				c2.appendChild( el( 'span', 'mwh-warn', cfg.i18n.notFound ) );
			} else if ( r.state === 'ok' ) {
				var it = r.item;
				var img = el( 'img', 'mwh-thumb' );
				img.src = it.img;
				img.alt = '';
				img.loading = 'lazy';
				var info = el( 'span', 'mwh-pinfo' );
				var a = el( 'a', 'mwh-pname', it.name );
				a.href = it.url;
				a.target = '_blank';
				a.rel = 'noopener';
				info.appendChild( a );
				var meta = el( 'span', 'mwh-pmeta' );
				meta.appendChild( el( 'span', 'mwh-stock mwh-stock--' + it.stock, stockText( it ) ) );
				if ( it.sku && it.sku.toLowerCase() !== r.code.toLowerCase() ) {
					meta.appendChild( el( 'span', 'mwh-muted', 'SKU ' + it.sku ) );
				}
				if ( it.matched === 'name' ) {
					meta.appendChild( el( 'span', 'mwh-muted', cfg.i18n.byName ) );
				}
				if ( it.note ) {
					meta.appendChild( el( 'span', 'mwh-warn', it.note ) );
				}
				info.appendChild( meta );
				c2.appendChild( img );
				c2.appendChild( info );
				c3.appendChild( el( 'strong', '', money( it.price ) ) );
				if ( it.retail && it.retail > it.price ) {
					c3.appendChild( el( 'del', 'mwh-muted', money( it.retail ) ) );
				}
				if ( it.addable ) {
					var line = it.price * r.qty;
					total += line;
					if ( it.retail && it.retail > it.price ) {
						save += ( it.retail - it.price ) * r.qty;
					}
					lines++;
					units += r.qty;
					c5.textContent = money( line );
					var hid = el( 'input' );
					hid.type = 'hidden';
					hid.name = 'mwh_line[' + n + '][id]';
					hid.value = it.id;
					var hq = el( 'input' );
					hq.type = 'hidden';
					hq.name = 'mwh_line[' + n + '][qty]';
					hq.value = r.qty;
					row.appendChild( hid );
					row.appendChild( hq );
					n++;
				} else {
					c5.textContent = '-';
				}
			}
			row.appendChild( c2 );
			row.appendChild( c3 );

			var c4 = el( 'span', 'mwh-cell mwh-cell--qty' );
			var q = el( 'input' );
			q.type = 'number';
			q.min = '1';
			q.step = '1';
			q.inputMode = 'numeric';
			q.value = r.qty;
			q.setAttribute( 'aria-label', 'Quantity' );
			q.setAttribute( 'data-row', r.id );
			q.setAttribute( 'data-k', 'qty' );
			q.addEventListener( 'change', function () {
				r.qty = Math.max( 1, parseInt( q.value, 10 ) || 1 );
				render();
			} );
			c4.appendChild( q );
			row.appendChild( c4 );
			row.appendChild( c5 );

			var c6 = el( 'span', 'mwh-cell mwh-cell--rm' );
			if ( r.state !== 'empty' ) {
				var rm = el( 'button', 'mwh-rm', '×' );
				rm.type = 'button';
				rm.setAttribute( 'aria-label', cfg.i18n.remove );
				rm.addEventListener( 'click', function () {
					rows.splice( rows.indexOf( r ), 1 );
					ensureBlank();
					render();
				} );
				c6.appendChild( rm );
			}
			row.appendChild( c6 );
			rowsEl.appendChild( row );
		} );
		totalEl.textContent = money( total );
		countEl.textContent = fmt( cfg.i18n.lines, lines ) + ' · ' + fmt( cfg.i18n.units, units );
		saveEl.textContent = save > 0 ? cfg.i18n.save + ' ' + money( save ) : '';
		submit.disabled = lines === 0;
		if ( focusId ) {
			var f = rowsEl.querySelector( '[data-row="' + focusId + '"][data-k="' + focusCls + '"]' );
			if ( f ) {
				f.focus();
				try {
					if ( typeof caret === 'number' && f.type === 'text' ) {
						f.setSelectionRange( caret, caret );
					}
				} catch ( e ) {}
			}
		}
	}

	function parse( text ) {
		var out = [];
		String( text ).split( /\r?\n/ ).forEach( function ( line, i ) {
			line = line.trim();
			if ( ! line ) {
				return;
			}
			var parts = line.split( /\s*[\t,;]\s*|\s+/ ).map( function ( p ) {
				return p.replace( /^"|"$/g, '' ).trim();
			} ).filter( Boolean );
			if ( ! parts.length ) {
				return;
			}
			if ( i === 0 && /^(sku|part|item|code)/i.test( parts[ 0 ] ) ) {
				return;
			}
			var qty = 1;
			if ( parts.length > 1 && /^\d+$/.test( parts[ parts.length - 1 ] ) ) {
				qty = parseInt( parts[ parts.length - 1 ], 10 );
			}
			out.push( { code: parts[ 0 ], qty: qty } );
		} );
		return out;
	}

	function flash( msg ) {
		var f = form.querySelector( '.mwh-flash' );
		if ( ! f ) {
			f = el( 'div', 'mwh-flash' );
			f.setAttribute( 'role', 'status' );
			form.insertBefore( f, form.firstChild.nextSibling );
		}
		f.textContent = msg;
		clearTimeout( f._t );
		f._t = setTimeout( function () { f.textContent = ''; }, 6000 );
	}

	var pasteBtn = form.querySelector( '[data-mwh-paste]' );
	if ( pasteBtn ) {
		pasteBtn.addEventListener( 'click', function () {
			var ta = form.querySelector( '#mwh-paste' );
			addLines( parse( ta.value ) );
			ta.value = '';
			form.querySelector( '.mwh-paste' ).open = false;
		} );
	}
	form.querySelector( '[data-mwh-addrow]' ).addEventListener( 'click', function () {
		if ( rows.length < cfg.limit ) {
			rows.push( newRow( '', 1 ) );
			render();
			var inputs = rowsEl.querySelectorAll( '[data-k="code"]' );
			inputs[ inputs.length - 1 ].focus();
		} else {
			flash( fmt( cfg.i18n.limit, cfg.limit ) );
		}
	} );
	form.addEventListener( 'submit', function () {
		submit.disabled = true;
		submit.classList.add( 'is-busy' );
	} );

	for ( var i = 0; i < 3; i++ ) {
		rows.push( newRow( '', 1 ) );
	}
	render();

	window.magna_wh_quick_api = { addLines: addLines, parse: parse, flash: flash, money: money, cfg: cfg };
} )();
