/**
 * Donation thermometer: fills the tube and counts the amount up when a card scrolls into view.
 * Without this script (or in the block editor preview) the cards show their final values.
 */
( function () {
	if ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		return;
	}

	function money( v, f ) {
		var parts = v.toFixed( f.decimals ).split( '.' );
		var n = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, f.thousand ) + ( parts[ 1 ] ? f.dec + parts[ 1 ] : '' );
		return f.after ? n + ' ' + f.symbol : f.symbol + n;
	}

	function animate( card, f ) {
		var raised = parseFloat( card.getAttribute( 'data-raised' ) ) || 0;
		var percent = parseFloat( card.getAttribute( 'data-percent' ) ) || 0;
		var amounts = card.querySelectorAll( '[data-count="raised"]' );
		var pct = card.querySelector( '[data-count="percent"]' );
		var start = null;

		requestAnimationFrame( function () {
			card.classList.remove( 'is-pending' );
		} );
		function step( ts ) {
			if ( start === null ) {
				start = ts;
			}
			var t = Math.min( ( ts - start ) / 2200, 1 );
			var k = 1 - Math.pow( 1 - t, 4 );
			// The last frame prints the server's exact values back.
			Array.prototype.forEach.call( amounts, function ( el ) {
				el.textContent = t < 1 ? money( raised * k, f ) : el.getAttribute( 'data-final' );
			} );
			if ( pct ) {
				pct.textContent = Math.round( percent * k ) + '%';
			}
			if ( t < 1 ) {
				requestAnimationFrame( step );
			}
		}
		requestAnimationFrame( step );
	}

	function init() {
		Array.prototype.forEach.call( document.querySelectorAll( '.jddn-therm-list' ), function ( list ) {
			var f;
			try {
				f = JSON.parse( list.getAttribute( 'data-format' ) );
			} catch ( e ) {
				return;
			}
			Array.prototype.forEach.call( list.querySelectorAll( '.jddn-therm-card' ), function ( card ) {
				card.classList.add( 'is-pending' );
				Array.prototype.forEach.call( card.querySelectorAll( '[data-count]' ), function ( el ) {
					el.setAttribute( 'data-final', el.textContent );
					el.textContent = el.getAttribute( 'data-count' ) === 'percent' ? '0%' : money( 0, f );
				} );
				if ( ! ( 'IntersectionObserver' in window ) ) {
					animate( card, f );
					return;
				}
				var io = new IntersectionObserver( function ( entries ) {
					if ( entries[ 0 ].isIntersecting ) {
						io.disconnect();
						animate( card, f );
					}
				}, { threshold: 0.3 } );
				io.observe( card );
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
