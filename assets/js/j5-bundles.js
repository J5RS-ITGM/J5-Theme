/**
 * J5 bundle picker (WC_DEALS_BUNDLES_CONTRACT_1 section 4). Markup and data from
 * j5bd_render_form() in inc/j5-bundles.php. One row per component with that
 * component's own attribute selects, limited to the DP variants list; a live
 * bundle price; Add Bundle to Cart only when every pick is available.
 * Price math mirrors j5bd_discounts() (the server recomputes it in the cart).
 */
( function () {
	'use strict';
	var form = document.querySelector( '.j5-bundle-form' );
	if ( ! form ) { return; }
	var data;
	try { data = JSON.parse( form.getAttribute( 'data-j5-bundle' ) ); } catch ( e ) { return; }
	var cur = form.getAttribute( 'data-j5-currency' ) || '$';
	var btn = form.querySelector( 'button[type="submit"]' );
	var qtyInput = form.querySelector( '.j5-qty-input' );
	var stateText = { 'in': 'In stock', 'special': 'Special order', 'out': 'Out of stock' };

	function money( n ) {
		return cur + Number( n ).toLocaleString( undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 } );
	}

	var rows = data.components.map( function ( comp ) {
		var fs = form.querySelector( '.j5-bundle-comp[data-key="' + CSS.escape( comp.key ) + '"]' );
		var row = { comp: comp, fs: fs, hidden: fs.querySelector( 'input[type="hidden"]' ), selects: [], attrs: [], pick: null };
		var holder = fs.querySelector( '.j5-bundle-comp__selects' );
		comp.options.forEach( function ( o ) {
			Object.keys( o.attrs ).forEach( function ( a ) { if ( row.attrs.indexOf( a ) < 0 ) { row.attrs.push( a ); } } );
		} );
		if ( comp.options.length === 1 ) {
			var only = document.createElement( 'p' );
			only.className = 'j5-bundle-comp__fixed';
			only.textContent = comp.options[ 0 ].text;
			holder.appendChild( only );
			return row;
		}
		var names = row.attrs.length ? row.attrs : [ 'Option' ];
		names.forEach( function ( name ) {
			var wrap = document.createElement( 'label' );
			wrap.className = 'j5-bundle-comp__field';
			var cap = document.createElement( 'span' );
			cap.textContent = name;
			var sel = document.createElement( 'select' );
			sel.className = 'j5-variant-select';
			sel.setAttribute( 'data-attr', name );
			sel.addEventListener( 'change', update );
			wrap.appendChild( cap );
			wrap.appendChild( sel );
			holder.appendChild( wrap );
			row.selects.push( sel );
		} );
		return row;
	} );

	/* Options still possible for select i given the picks before it. */
	function fill( row ) {
		if ( ! row.selects.length ) { row.pick = row.comp.options[ 0 ] || null; return; }
		var chosen = {};
		row.selects.forEach( function ( sel, i ) {
			var name = sel.getAttribute( 'data-attr' );
			var keep = sel.value;
			var seen = {};
			sel.innerHTML = '';
			var first = document.createElement( 'option' );
			first.value = '';
			first.textContent = 'Choose ' + name;
			sel.appendChild( first );
			row.comp.options.forEach( function ( o ) {
				var ok = Object.keys( chosen ).every( function ( k ) { return o.attrs[ k ] === chosen[ k ]; } );
				if ( ! ok ) { return; }
				var val = row.attrs.length ? o.attrs[ name ] : o.text;
				if ( val === undefined || seen[ val ] ) { return; }
				var matching = row.comp.options.filter( function ( x ) {
					var c2 = Object.assign( {}, chosen ); c2[ name ] = val;
					return row.attrs.length ? Object.keys( c2 ).every( function ( k ) { return x.attrs[ k ] === c2[ k ]; } ) : x.text === val;
				} );
				var allOut = matching.every( function ( x ) { return x.state === 'out'; } );
				seen[ val ] = 1;
				var opt = document.createElement( 'option' );
				opt.value = val;
				opt.textContent = val + ( allOut ? ' · Out of stock' : '' );
				opt.disabled = allOut;
				sel.appendChild( opt );
			} );
			sel.value = keep && seen[ keep ] ? keep : '';
			if ( sel.value ) { chosen[ name ] = sel.value; }
		} );
		row.pick = null;
		if ( row.selects.every( function ( s ) { return !! s.value; } ) ) {
			row.pick = row.comp.options.filter( function ( o ) {
				return row.attrs.length
					? row.selects.every( function ( s ) { return o.attrs[ s.getAttribute( 'data-attr' ) ] === s.value; } )
					: o.text === row.selects[ 0 ].value;
			} )[ 0 ] || null;
		}
	}

	function discounts( prices, bqty ) {
		var lines = {}, total = 0;
		data.components.forEach( function ( c ) { lines[ c.key ] = prices[ c.key ] * c.qty * bqty; total += lines[ c.key ]; } );
		var p = data.price, val = Math.max( 0, parseFloat( p.value ) || 0 ), off = 0, tsum = 0, targets = {};
		if ( p.mode === 'fixed' ) {
			off = Math.max( 0, total - val * bqty ); targets = lines;
		} else {
			var on = p.discount_on || 'all';
			Object.keys( lines ).forEach( function ( k ) { if ( on === 'all' || on === k ) { targets[ k ] = lines[ k ]; } } );
			Object.keys( targets ).forEach( function ( k ) { tsum += targets[ k ]; } );
			off = p.mode === 'percent' ? tsum * Math.min( 100, val ) / 100 : Math.min( tsum, val * bqty );
		}
		return { total: total, off: Math.round( off * 100 ) / 100 };
	}

	function update() {
		var ready = true, blocked = false, prices = {};
		rows.forEach( function ( row ) {
			fill( row );
			var st = row.fs.querySelector( '.j5-bundle-comp__state' );
			if ( row.pick ) {
				row.hidden.value = row.pick.i;
				prices[ row.comp.key ] = row.pick.price;
				st.textContent = stateText[ row.pick.state ] || '';
				st.setAttribute( 'data-state', row.pick.state );
				if ( row.pick.state === 'out' ) { blocked = true; }
			} else {
				row.hidden.value = '';
				st.textContent = '';
				st.removeAttribute( 'data-state' );
				ready = false;
			}
		} );
		var was = form.querySelector( '.j5-bundle-total__was' ), now = form.querySelector( '.j5-bundle-total__now' );
		if ( ready ) {
			var bq = Math.max( 1, parseInt( qtyInput && qtyInput.value, 10 ) || 1 );
			var d = discounts( prices, bq );
			was.textContent = d.off > 0 ? money( d.total ) : '';
			now.textContent = money( d.total - d.off );
		} else {
			was.textContent = '';
			now.textContent = 'Choose your options';
		}
		btn.disabled = ! ready || blocked;
	}

	if ( qtyInput ) { qtyInput.addEventListener( 'change', update ); qtyInput.addEventListener( 'input', update ); }
	form.addEventListener( 'click', function ( e ) { if ( e.target.closest( '.j5-qty-btn' ) ) { setTimeout( update, 0 ); } } );
	update();
} )();
