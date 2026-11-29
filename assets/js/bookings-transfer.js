/**
 * Transfer booking form (.arnsmesu-transfer, templates/bookings/transfer-booking.php):
 * where from and where to, the pickup date and time and the passengers; the
 * route's price from the REST route arnsmesu/v1/bookings/transfers; the
 * guest's details and the booking through arnsmesu/v1/bookings/transfers/book
 * (ARNSMESU_Bookings_Transfer_Rest).
 *
 * - The "to" list keeps only the places a route joins to the chosen "from"
 *   (data-links); the others are hidden and cannot be chosen.
 * - Once the places, the date and the time are given (and again when one of
 *   them or the passengers change) the route's price is asked for and read out
 *   (aria-live), or why the time cannot be booked; for a group larger than the
 *   price covers the form says the office answers with the vehicle and the
 *   price, and the button sends a request.
 * - The time from the moment the form was shown to the click goes with the
 *   booking ("elapsed", seconds): the server's shortest fill time.
 * - A wrong field gets its message in the line under it (aria-describedby),
 *   aria-invalid, and the first one gets the focus. A vehicle taken meanwhile
 *   asks for the price again.
 * - A booking that needs a payment opens the checkout; a confirmed one or a
 *   request replaces the form with its confirmation (focused).
 *
 * Addresses, the signed-in visitor's nonce and texts: window.arnsmesuTransfer
 * (ARNSMESU_Bookings_Transfer_Front::register_assets()). No jQuery.
 */
( function () {
	'use strict';

	var config = window.arnsmesuTransfer || {};
	var texts = config.texts || {};
	var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
	var TRIP_FIELDS = [ 'from', 'to', 'date', 'time', 'people' ];

	function format( text, values ) {
		var index = 0;
		return String( text || '' ).replace( /%(?:(\d)\$)?[sd]/g, function ( match, position ) {
			var value = position ? values[ position - 1 ] : values[ index++ ];
			return undefined === value ? '' : String( value );
		} );
	}

	function withQuery( address, params ) {
		var query = Object.keys( params ).map( function ( key ) {
			return encodeURIComponent( key ) + '=' + encodeURIComponent( params[ key ] );
		} ).join( '&' );
		return address + ( -1 === address.indexOf( '?' ) ? '?' : '&' ) + query;
	}

	function send( address, body ) {
		var headers = { Accept: 'application/json' };
		if ( body ) {
			headers[ 'Content-Type' ] = 'application/json';
		}
		if ( config.nonce ) {
			headers[ 'X-WP-Nonce' ] = config.nonce;
		}
		return window.fetch( address, {
			method: body ? 'POST' : 'GET',
			credentials: 'same-origin',
			headers: headers,
			body: body ? JSON.stringify( body ) : undefined,
		} ).then( function ( response ) {
			return response.json().then( function ( data ) {
				data = data || {};
				data.httpStatus = response.status;
				return data;
			} );
		} );
	}

	function setup( root ) {
		if ( ! root || root.getAttribute( 'data-arnsmesu-ready' ) || ! window.fetch ) {
			return;
		}
		root.setAttribute( 'data-arnsmesu-ready', '1' );

		var form = root.querySelector( 'form' );
		var links = {};
		try {
			links = JSON.parse( root.getAttribute( 'data-links' ) || '{}' ) || {};
		} catch ( error ) {
			links = {};
		}
		var from = form.elements.from;
		var to = form.elements.to;
		var note = form.querySelector( '[data-price-note]' );
		var priceLines = form.querySelector( '[data-price-lines]' );
		var priceTotal = form.querySelector( '[data-price-total]' );
		var status = form.querySelector( '[data-status]' );
		var submit = form.querySelector( '[data-submit]' );
		var shownAt = Date.now();
		var option = null;
		var loading = 0;
		var timer = 0;

		function say( message ) {
			status.textContent = message || '';
		}

		function value( name ) {
			var control = form.elements[ name ];
			return control ? String( control.value || '' ).trim() : '';
		}

		function pickup() {
			return value( 'date' ) && value( 'time' ) ? value( 'date' ) + ' ' + value( 'time' ) : '';
		}

		// Keeps in "to" only the places a route joins to "from".
		function filterTo() {
			var allowed = links[ from.value ] || [];
			Array.prototype.forEach.call( to.options, function ( choice ) {
				if ( ! choice.value ) {
					return;
				}
				var open = ! from.value || -1 !== allowed.indexOf( choice.value );
				choice.hidden = ! open;
				choice.disabled = ! open;
			} );
			if ( to.value && to.options[ to.selectedIndex ].disabled ) {
				to.value = '';
			}
		}

		function showPrice( message ) {
			priceLines.textContent = '';
			priceLines.hidden = true;
			priceTotal.hidden = true;
			if ( option && option.fits && option.lines.length ) {
				option.lines.forEach( function ( line ) {
					var term = document.createElement( 'dt' );
					var detail = document.createElement( 'dd' );
					term.textContent = line.label;
					detail.textContent = line.amount;
					priceLines.appendChild( term );
					priceLines.appendChild( detail );
				} );
				priceLines.hidden = false;
				priceTotal.textContent = format( texts.total, [ option.total_text ] );
				priceTotal.hidden = false;
			}
			note.textContent = message || '';
			submit.textContent = option && option.request ? root.getAttribute( 'data-request-button' ) : root.getAttribute( 'data-button' );
		}

		function load() {
			setError( 'vehicle', '' );
			option = null;
			if ( ! from.value || ! to.value || ! pickup() ) {
				showPrice( texts.choose );
				return;
			}
			var ticket = ++loading;
			showPrice( texts.loading );
			send( withQuery( config.options, {
				from: from.value,
				to: to.value,
				pickup: pickup(),
				people: value( 'people' ) || '1',
			} ) ).then( function ( data ) {
				if ( ticket !== loading ) {
					return;
				}
				setError( 'date', '' );
				if ( ! data.ok ) {
					showPrice( data.message || texts.failed );
					if ( data.errors ) {
						markErrors( data.errors );
					}
					return;
				}
				option = data.options && data.options.length ? data.options[ 0 ] : null;
				if ( ! option ) {
					showPrice( data.message );
				} else if ( ! option.available ) {
					showPrice( option.message );
				} else {
					showPrice( option.fits ? '' : texts.group );
				}
			} ).catch( function () {
				if ( ticket === loading ) {
					showPrice( texts.failed );
				}
			} );
		}

		// Waits for the typing to settle before asking.
		function loadSoon() {
			window.clearTimeout( timer );
			timer = window.setTimeout( load, 300 );
		}

		function fieldOf( name ) {
			return form.querySelector( '[data-field="' + name + '"]' );
		}

		function setError( name, message ) {
			var field = fieldOf( name );
			if ( ! field ) {
				return false;
			}
			var line = field.querySelector( '.arnsmesu-transfer__error' );
			var control = field.querySelector( 'input, select' );
			line.textContent = message || '';
			line.hidden = ! message;
			field.classList.toggle( 'is-error', !! message );
			if ( control ) {
				if ( message ) {
					control.setAttribute( 'aria-invalid', 'true' );
				} else {
					control.removeAttribute( 'aria-invalid' );
				}
			}
			return !! message;
		}

		function markErrors( errors ) {
			var first = null;
			Object.keys( errors ).forEach( function ( name ) {
				if ( setError( name, errors[ name ] ) && ! first && fieldOf( name ).querySelector( 'input, select' ) ) {
					first = fieldOf( name ).querySelector( 'input, select' );
				}
			} );
			if ( first ) {
				first.focus();
			}
			return Object.keys( errors ).some( function ( name ) {
				return !! errors[ name ];
			} );
		}

		function check() {
			return {
				route: from.value && to.value ? '' : texts.required,
				date: pickup() ? '' : texts.date,
				vehicle: option && option.available ? '' : texts.noRoute,
				name: value( 'name' ) ? '' : texts.required,
				email: ! value( 'email' ) ? texts.required : ( EMAIL.test( value( 'email' ) ) ? '' : texts.email ),
				consent: form.elements.consent.checked ? '' : texts.consent,
			};
		}

		function finish( data ) {
			var done = root.querySelector( '[data-done]' );
			var link = done.querySelector( '[data-done-link]' );
			var address = data.checkout_url || data.manage_url || '';
			done.querySelector( '[data-done-title]' ).textContent = data.when || '';
			done.querySelector( '[data-done-text]' ).textContent = data.message || '';
			link.hidden = ! address;
			if ( address ) {
				link.href = address;
				link.textContent = data.checkout_url ? texts.pay : texts.manage;
			}
			form.hidden = true;
			done.hidden = false;
			done.focus();
			if ( data.checkout_url ) {
				window.location.assign( data.checkout_url );
			}
		}

		function book( event ) {
			event.preventDefault();
			if ( markErrors( check() ) ) {
				say( texts.invalid );
				return;
			}
			var trap = form.querySelector( '.arnsmesu-transfer__trap input' );
			var body = {
				route: String( option.route ),
				reverse: option.reverse ? '1' : '',
				pickup: pickup(),
				people: value( 'people' ) || '1',
				name: value( 'name' ),
				email: value( 'email' ),
				phone: value( 'phone' ),
				consent: form.elements.consent.checked ? '1' : '',
				elapsed: Math.round( ( Date.now() - shownAt ) / 1000 ),
			};
			body[ trap.name ] = trap.value;
			submit.disabled = true;
			say( texts.sending );
			send( config.book, body ).then( function ( data ) {
				submit.disabled = false;
				if ( data.ok ) {
					finish( data );
					return;
				}
				say( data.message || texts.failed );
				if ( data.errors ) {
					markErrors( data.errors );
				}
				if ( 'taken' === data.code ) {
					load();
				}
			} ).catch( function () {
				submit.disabled = false;
				say( texts.failed );
			} );
		}

		form.addEventListener( 'change', function ( event ) {
			if ( 'from' === event.target.name ) {
				filterTo();
			}
			if ( -1 !== TRIP_FIELDS.indexOf( event.target.name ) ) {
				loadSoon();
			}
		} );
		form.addEventListener( 'input', function ( event ) {
			var field = event.target.closest ? event.target.closest( '[data-field]' ) : null;
			if ( field && field.classList.contains( 'is-error' ) ) {
				setError( field.getAttribute( 'data-field' ), '' );
			}
		} );
		form.addEventListener( 'submit', book );

		filterTo();
		if ( from.value && to.value && pickup() ) {
			load();
		}
	}

	function setupAll( scope ) {
		Array.prototype.forEach.call( ( scope || document ).querySelectorAll( '.arnsmesu-transfer' ), setup );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			setupAll();
		} );
	} else {
		setupAll();
	}

	// Widgets drawn later by the Elementor editor's preview (Elementor fires its init through jQuery).
	if ( window.jQuery ) {
		window.jQuery( window ).on( 'elementor/frontend/init', function () {
			window.elementorFrontend.hooks.addAction( 'frontend/element_ready/arnsmesu-transfer-booking.default', function ( $scope ) {
				setupAll( $scope[ 0 ] );
			} );
		} );
	}
}() );
