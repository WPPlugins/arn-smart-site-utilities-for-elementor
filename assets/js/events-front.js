/**
 * ARN Smart Site Utilities events: the ticket box (ARNSMESU_Events_Front, templates/events/ticket-box.php).
 *
 * Counts the total while the visitor chooses tickets, then sends the order to the REST
 * route tickets/register (free) or tickets/hold (paid; the answer is the payment link). The
 * server checks everything again; the time the form was open goes with the request for its
 * spam rule. Errors go into the box's alert, the success text into its status line.
 */
( function () {
	'use strict';

	var config = window.arnsmesuEvents || {};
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

	function counts( form ) {
		var result = { counts: {}, tickets: 0, total: 0 };
		form.querySelectorAll( '.arnsmesu-tk-qty' ).forEach( function ( input ) {
			var value = parseInt( input.value, 10 );
			if ( input.disabled || isNaN( value ) || value <= 0 ) {
				return;
			}
			result.counts[ input.getAttribute( 'data-type' ) ] = value;
			result.tickets += value;
			result.total += value * parseFloat( input.getAttribute( 'data-price' ) || '0' );
		} );
		return result;
	}

	function showTotal( form ) {
		var chosen = counts( form );
		var line = form.querySelector( '.arnsmesu-tk-total' );
		var button = form.querySelector( '.arnsmesu-tk-submit' );
		if ( chosen.tickets > 0 ) {
			line.textContent = chosen.total > 0 ? money( chosen.total ) : texts.free;
			line.hidden = false;
		} else {
			line.hidden = true;
		}
		button.textContent = chosen.total > 0 ? texts.pay : texts.register;
	}

	function setError( form, message ) {
		var box = form.querySelector( '.arnsmesu-tk-errors' );
		box.textContent = message || '';
	}

	function send( form, opened ) {
		var chosen = counts( form );
		var name = form.querySelector( '[name="name"]' );
		var email = form.querySelector( '[name="email"]' );
		var trap = form.querySelector( '.arnsmesu-tk-trap input' );
		var button = form.querySelector( '.arnsmesu-tk-submit' );
		if ( chosen.tickets <= 0 ) {
			setError( form, texts.none );
			return;
		}
		if ( ! name.value.trim() || ! email.checkValidity() || ! email.value.trim() ) {
			setError( form, texts.required );
			( name.value.trim() ? email : name ).focus();
			return;
		}
		setError( form, '' );
		button.disabled = true;
		button.setAttribute( 'aria-busy', 'true' );
		var label = button.textContent;
		button.textContent = texts.sending;

		var body = {
			occurrence: parseInt( form.getAttribute( 'data-occurrence' ), 10 ),
			counts: chosen.counts,
			name: name.value.trim(),
			email: email.value.trim(),
			elapsed: ( Date.now() - opened ) / 1000
		};
		body[ trap.name ] = trap.value;
		var headers = { 'Content-Type': 'application/json' };
		if ( config.nonce ) {
			headers[ 'X-WP-Nonce' ] = config.nonce;
		}

		fetch( chosen.total > 0 ? config.hold : config.register, {
			method: 'POST',
			credentials: 'same-origin',
			headers: headers,
			body: JSON.stringify( body )
		} )
			.then( function ( response ) {
				return response.json().catch( function () {
					return {};
				} );
			} )
			.then( function ( answer ) {
				if ( answer && answer.ok && answer.redirect ) {
					window.location.assign( answer.redirect );
					return;
				}
				button.disabled = false;
				button.removeAttribute( 'aria-busy' );
				button.textContent = label;
				if ( answer && answer.ok ) {
					var done = form.querySelector( '.arnsmesu-tk-done' );
					done.textContent = texts.done + ' ';
					if ( answer.page ) {
						var link = document.createElement( 'a' );
						link.href = answer.page;
						link.textContent = texts.page;
						done.appendChild( link );
					}
					done.hidden = false;
					form.querySelectorAll( 'fieldset, .arnsmesu-tk-buyer, .arnsmesu-tk-submit, .arnsmesu-tk-total' ).forEach( function ( part ) {
						part.hidden = true;
					} );
					done.setAttribute( 'tabindex', '-1' );
					done.focus();
					return;
				}
				setError( form, answer && answer.message ? answer.message : texts.failed );
			} )
			.catch( function () {
				button.disabled = false;
				button.removeAttribute( 'aria-busy' );
				button.textContent = label;
				setError( form, texts.failed );
			} );
	}

	function start( form ) {
		var opened = Date.now();
		form.addEventListener( 'input', function () {
			showTotal( form );
		} );
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			send( form, opened );
		} );
		showTotal( form );
	}

	function ready() {
		document.querySelectorAll( '.arnsmesu-tk-form' ).forEach( start );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', ready );
	} else {
		ready();
	}
}() );
