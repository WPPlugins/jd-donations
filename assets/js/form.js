/* global jddnForm */
( function () {
	'use strict';

	var m = jddnForm.money;

	// Same rules as Money::parse(): strip thousands separators, accept the configured decimal separator.
	function parse( text ) {
		var s = String( text ).trim();
		if ( m.thousands ) {
			s = s.split( m.thousands ).join( '' );
		}
		if ( m.decimal !== '.' ) {
			s = s.replace( m.decimal, '.' );
		}
		return /^\d{1,15}(\.\d{1,4})?$/.test( s ) ? parseFloat( s ) : NaN;
	}

	// Same output as Money::format().
	function format( amount ) {
		var parts = amount.toFixed( m.decimals ).split( '.' );
		parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, m.thousands );
		var number = parts.join( m.decimal );
		return m.position === 'after' ? number + ' ' + m.symbol : m.symbol + number;
	}

	document.querySelectorAll( '.jddn-form' ).forEach( function ( form ) {
		var custom = form.querySelector( '[name="custom_amount"]' );
		var button = form.querySelector( '[data-jddn-submit]' );
		var buttonText = jddnForm.buttonEmpty;
		var errors = form.querySelector( '.jddn-errors' );
		var sumAmount = form.querySelector( '[data-jddn-sum-amount]' );
		var sumGateway = form.querySelector( '[data-jddn-sum-gateway]' );

		function selectedAmount() {
			var choice = form.querySelector( '[name="amount"]:checked' ) || form.querySelector( 'input[type="hidden"][name="amount"]' );
			if ( ! choice ) {
				return NaN;
			}
			return choice.value === 'custom' ? parse( custom ? custom.value : '' ) : parseFloat( choice.value );
		}

		var sumDonation = form.querySelector( '[data-jddn-sum-donation]' );
		var feeRow = form.querySelector( '[data-jddn-sum-fee-row]' );
		var sumFee = form.querySelector( '[data-jddn-sum-fee]' );
		var cover = form.querySelector( '[data-jddn-cover]' );
		var coverBox = cover ? cover.querySelector( 'input' ) : null;
		var coverText = cover ? cover.querySelector( '[data-jddn-fee-text]' ) : null;

		// Same formula as Gateway::fee(): fixed + percent of the amount, each rounded in minor units.
		function fee( amount, gateway ) {
			if ( ! gateway || ! ( amount > 0 ) ) {
				return 0;
			}
			var unit = Math.pow( 10, m.decimals );
			var fixed = Math.round( parseFloat( gateway.getAttribute( 'data-jddn-fee-fixed' ) || 0 ) * unit );
			var pct = Math.round( parseFloat( gateway.getAttribute( 'data-jddn-fee-percent' ) || 0 ) * 10000 );
			return ( fixed + Math.round( Math.round( amount * unit ) * pct / 1000000 ) ) / unit;
		}

		function update() {
			var amount = selectedAmount();
			var valid = amount > 0;
			var gateway = form.querySelector( '[name="gateway"]:checked' );
			var gatewayFee = fee( amount, gateway );

			// Without the checkbox (setting off) the fee always applies, as on the server.
			if ( cover ) {
				cover.hidden = gatewayFee <= 0;
				coverText.textContent = format( gatewayFee );
			}
			var applied = cover ? ( coverBox.checked ? gatewayFee : 0 ) : gatewayFee;
			var total = valid ? amount + applied : NaN;

			sumDonation.textContent = valid ? format( amount ) : '—';
			feeRow.hidden = ! ( valid && applied > 0 );
			sumFee.textContent = format( applied );
			sumAmount.textContent = valid ? format( total ) : '—';
			button.textContent = valid ? jddnForm.button.replace( '%s', format( total ) ) : buttonText;

			if ( gateway && sumGateway ) {
				sumGateway.textContent = gateway.getAttribute( 'data-jddn-title' );
			}
		}

		form.addEventListener( 'change', function ( event ) {
			update();
			if ( event.target.name === 'amount' && event.target.value === 'custom' && custom ) {
				custom.focus();
			}
		} );
		if ( custom ) {
			custom.addEventListener( 'input', update );
		}
		update();

		function showError( message ) {
			errors.textContent = message;
			button.disabled = false;
			errors.focus();
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			errors.textContent = '';
			button.disabled = true;

			var headers = {};
			if ( jddnForm.nonce ) {
				headers[ 'X-WP-Nonce' ] = jddnForm.nonce;
			}

			fetch( jddnForm.restUrl, {
				method: 'POST',
				body: new FormData( form ),
				headers: headers,
				credentials: 'same-origin'
			} )
				.then( function ( response ) {
					return response.json().then( function ( body ) {
						return { ok: response.ok, body: body };
					} );
				} )
				.then( function ( result ) {
					if ( result.ok && result.body.redirect ) {
						window.location.href = result.body.redirect;
						return;
					}
					showError( ( result.body && result.body.message ) || jddnForm.error );
				} )
				.catch( function () {
					showError( jddnForm.error );
				} );
		} );
	} );
} )();
