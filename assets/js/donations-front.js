/**
 * ARN Smart Site Utilities donations: the donation form (ARNSMESU_Donations_Form,
 * templates/donations/form.php).
 *
 * Shows the amount field when "Other" is chosen and the total, then sends the form to the REST
 * route donations/start and goes on to the payment page with the answer. The server checks the
 * amount and everything else again; the time the form was open goes with the request for its
 * spam rule. Errors go into the form's alert.
 */
( function () {
	'use strict';

	var config = window.arnsmesuDonations || {};
	var texts = config.texts || {};

	function money( amount ) {
		var format = config.money || {};
		var decimals = typeof format.decimals === 'number' ? format.decimals : 2;
		var parts = amount.toFixed( decimals ).split( '.' );
		var whole = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, format.thousand || ',' );
		var text = parts.length > 1 ? whole + ( format.decimal || '.' ) + parts[ 1 ] : whole;
		var symbol = format.symbol || '';
		switch ( format.position ) {
			case 'right':
				return text + symbol;
			case 'right_space':
				return text + ' ' + symbol;
			case 'left_space':
				return symbol + ' ' + text;
			default:
				return symbol + text;
		}
	}

	function chosenAmount( form ) {
		var choice = form.querySelector( 'input[name="amount_choice"]:checked' );
		var other = form.querySelector( '.arnsmesu-don-other-input' );
		if ( choice && 'other' !== choice.value ) {
			return choice.value;
		}
		return other ? other.value.trim() : '';
	}

	function showTotal( form ) {
		var line = form.querySelector( '.arnsmesu-don-total' );
		var amount = parseFloat( chosenAmount( form ).replace( ',', '.' ) );
		if ( ! line ) {
			return;
		}
		if ( isNaN( amount ) || amount <= 0 ) {
			line.hidden = true;
			return;
		}
		line.textContent = String( texts.total || '%s' ).replace( '%s', money( amount ) );
		line.hidden = false;
	}

	function syncFields( form ) {
		var choice = form.querySelector( 'input[name="amount_choice"]:checked' );
		var other = form.querySelector( '.arnsmesu-don-other-input' );
		var hasChoices = !! form.querySelector( 'input[name="amount_choice"]' );
		if ( other && hasChoices ) {
			other.disabled = ! choice || 'other' !== choice.value;
		}
		showTotal( form );
	}

	function payload( form ) {
		var data = {
			campaign: parseInt( form.getAttribute( 'data-campaign' ), 10 ),
			amount: chosenAmount( form ),
			elapsed: ( Date.now() - parseInt( form.getAttribute( 'data-opened' ), 10 ) ) / 1000
		};
		[ 'first_name', 'last_name', 'email', config.honeypot || '' ].forEach( function ( name ) {
			var field = name ? form.querySelector( '[name="' + name + '"]' ) : null;
			if ( field && ! field.disabled ) {
				data[ name ] = field.value;
			}
		} );
		var anonymous = form.querySelector( 'input[name="anonymous"]' );
		if ( anonymous && anonymous.checked ) {
			data.anonymous = 1;
		}
		return data;
	}

	function showError( form, text ) {
		var box = form.querySelector( '.arnsmesu-don-errors' );
		box.textContent = text || '';
		if ( text ) {
			box.setAttribute( 'tabindex', '-1' );
			box.focus();
		}
	}

	function submit( form, event ) {
		event.preventDefault();
		var button = form.querySelector( '.arnsmesu-don-submit' );
		var data = payload( form );
		var email = form.querySelector( 'input[name="email"]' );
		var first = form.querySelector( 'input[name="first_name"]' );
		showError( form, '' );
		if ( '' === data.amount ) {
			showError( form, texts.amount );
			return;
		}
		if ( ! first || '' === first.value.trim() || ! email || ! email.checkValidity() || '' === email.value.trim() ) {
			showError( form, texts.required );
			return;
		}
		var label = button.textContent;
		button.disabled = true;
		button.textContent = texts.sending;
		var headers = { 'Content-Type': 'application/json' };
		if ( config.nonce ) {
			headers[ 'X-WP-Nonce' ] = config.nonce;
		}
		window.fetch( config.start, {
			method: 'POST',
			credentials: 'same-origin',
			headers: headers,
			body: JSON.stringify( data )
		} ).then( function ( response ) {
			return response.json().catch( function () {
				return {};
			} );
		} ).then( function ( body ) {
			if ( body && body.ok && body.redirect ) {
				window.location.assign( body.redirect );
				return;
			}
			showError( form, body && body.message ? body.message : texts.failed );
			button.disabled = false;
			button.textContent = label;
		} ).catch( function () {
			showError( form, texts.failed );
			button.disabled = false;
			button.textContent = label;
		} );
	}

	function init() {
		document.querySelectorAll( '.arnsmesu-don-form' ).forEach( function ( form ) {
			form.setAttribute( 'data-opened', String( Date.now() ) );
			form.addEventListener( 'change', function () {
				syncFields( form );
			} );
			form.addEventListener( 'input', function () {
				showTotal( form );
			} );
			form.addEventListener( 'submit', function ( event ) {
				submit( form, event );
			} );
			syncFields( form );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
