/**
 * J5 Rewards cart / checkout panel (inc/j5-rewards/j5-rewards-cart.php).
 * Sets the customer's picks in the WC session (wc-ajax=j5rw_set), then refreshes:
 * checkout -> update_checkout; cart -> reload so totals and shipping rebuild.
 */
( function ( $ ) {
	'use strict';
	if ( ! window.j5rwCfg ) { return; }
	function send( data, $panel ) {
		data.nonce = j5rwCfg.nonce;
		var $msg = $panel.find( '.j5rw-msg' ).text( 'Updating…' );
		$panel.addClass( 'is-busy' );
		$.post( j5rwCfg.url, data ).done( function ( r ) {
			if ( r && r.success ) {
				if ( $( 'form.checkout' ).length ) { $( document.body ).trigger( 'update_checkout' ); $msg.text( '' ); }
				else { window.location.reload(); }
			} else {
				$msg.text( ( r && r.data && r.data.message ) || 'That didn’t work. Please try again.' );
			}
		} ).fail( function () { $msg.text( 'That didn’t work. Please try again.' ); } )
		  .always( function () { $panel.removeClass( 'is-busy' ); } );
	}
	$( document.body ).on( 'click', '[data-j5rw-set]', function () {
		var $p = $( this ).closest( '[data-j5rw]' ), f = $( this ).data( 'j5rw-set' ), d = {};
		d[ f ] = $p.find( '#j5rw-' + f ).val() || 0;
		send( d, $p );
	} ).on( 'click', '[data-j5rw-clear]', function () {
		var $p = $( this ).closest( '[data-j5rw]' ), d = {};
		d[ $( this ).data( 'j5rw-clear' ) ] = 0;
		send( d, $p );
	} ).on( 'change', '[data-j5rw-toggle]', function () {
		var $p = $( this ).closest( '[data-j5rw]' ), d = {};
		d[ $( this ).data( 'j5rw-toggle' ) ] = this.checked ? '1' : '0';
		send( d, $p );
	} ).on( 'keydown', '[data-j5rw] input[type="number"]', function ( e ) {
		if ( e.key === 'Enter' ) { e.preventDefault(); $( this ).closest( '.j5rw-row' ).find( '[data-j5rw-set]' ).trigger( 'click' ); }
	} );
} )( jQuery );
