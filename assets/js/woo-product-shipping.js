/**
 * Shipping on the product page (VDX-F-044): the box under "Add to cart".
 *
 * The page carries no address and no cost (it may come from a page cache);
 * the box asks WooCommerce's wc-ajax endpoint for them: on load only when the
 * visitor has a WooCommerce session, is logged in or entered an address in this
 * box before, then when the address form is sent and when the option or the
 * quantity changes while costs show.
 * WooCommerce's session cookie is HttpOnly, so a guest's session shows by its
 * cart cookie (woocommerce_items_in_cart). A guest with an empty cart is known
 * by a mark in the browser's storage (localStorage, MARK): "1" once the form
 * got the costs, never the address, which stays in the WooCommerce session.
 * The mark goes when a request on load finds no address (the session ended).
 * ARN Smart Vendix uses the same key. Without storage (a private window,
 * blocked site data) the box works without the mark.
 * The box opens with the costs when an address is known; otherwise only its
 * button shows, which opens the form. Escape closes the form.
 * WooCommerce's country script (wc-country-select) switches the provinces.
 */
( function () {
	'use strict';

	var settings = window.arnsmesuProductShipping || {};

	// Key of the "an address was entered in the box" mark (the same in ARN Smart Vendix).
	var MARK = 'arnvx_ship_address';

	function marked() {
		try {
			return '1' === window.localStorage.getItem( MARK );
		} catch ( error ) {
			return false;
		}
	}

	function mark( on ) {
		try {
			if ( on ) {
				window.localStorage.setItem( MARK, '1' );
			} else {
				window.localStorage.removeItem( MARK );
			}
		} catch ( error ) {
			// No storage: the costs show on load only with a cart or a login.
		}
	}

	function init( box ) {
		var productId = box.getAttribute( 'data-product' );
		var variable = '1' === box.getAttribute( 'data-variable' );
		var title = box.querySelector( '[data-arnsmesu-ship-title]' );
		var toggle = box.querySelector( '[data-arnsmesu-ship-toggle]' );
		var form = box.querySelector( '[data-arnsmesu-ship-form]' );
		var result = box.querySelector( '[data-arnsmesu-ship-result]' );
		var cartForm = document.querySelector( 'form.cart[data-product_id="' + productId + '"]' ) || document.querySelector( 'form.cart' );
		var known = false;
		var busy = false;
		// null, or the request to send when the running one ends: true for a calculation, false for the costs.
		var pending = null;
		var timer = null;

		box.hidden = false;

		function field( name ) {
			return form.querySelector( '[name="' + name + '"]' );
		}

		function cartValue( name ) {
			var input = cartForm ? cartForm.querySelector( '[name="' + name + '"]' ) : null;
			return input ? input.value : '';
		}

		function openForm( open ) {
			form.hidden = ! open;
			toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			if ( open ) {
				field( 'calc_shipping_country' ).focus();
			}
		}

		function fillForm( address ) {
			var country = field( 'calc_shipping_country' );

			if ( ! address || ! address.country ) {
				return;
			}
			country.value = address.country;
			if ( window.jQuery ) {
				window.jQuery( country ).trigger( 'change' );
			}
			if ( field( 'calc_shipping_state' ) ) {
				field( 'calc_shipping_state' ).value = address.state || '';
			}
			field( 'calc_shipping_postcode' ).value = address.postcode || '';
		}

		function element( tag, className, text ) {
			var node = document.createElement( tag );
			node.className = className;
			if ( undefined !== text ) {
				node.textContent = text;
			}
			return node;
		}

		// The answer is plain text: the box builds its own elements with it.
		function render( answer ) {
			var list;

			result.textContent = '';
			if ( ! answer ) {
				return;
			}
			if ( 'rates' !== answer.kind ) {
				result.appendChild( element( 'p', 'error' === answer.kind ? 'arnsmesu-ship__error' : 'arnsmesu-ship__note', answer.message ) );
				return;
			}
			list = element( 'ul', 'arnsmesu-ship__rates' );
			answer.rates.forEach( function ( rate ) {
				var item = document.createElement( 'li' );
				item.appendChild( element( 'span', 'arnsmesu-ship__rate-name', rate.name ) );
				item.appendChild( element( 'span', 'arnsmesu-ship__rate-cost', rate.cost ) );
				list.appendChild( item );
			} );
			result.appendChild( list );
			result.appendChild( element( 'p', 'arnsmesu-ship__free', answer.notes ) );
		}

		function show( data, calculate ) {
			if ( ! data || ! data.known ) {
				if ( data && data.result ) {
					render( data.result );
				} else if ( data && ! calculate ) {
					// The answer without a result: the session knows no address.
					mark( false );
				}
				return;
			}
			if ( calculate ) {
				mark( true );
			}
			known = true;
			title.textContent = data.title;
			toggle.textContent = settings.change;
			render( data.result );
			fillForm( data.address );
			openForm( false );
		}

		function request( calculate ) {
			var body = new FormData();

			// A change made while a request runs is asked for once that request ends (a calculation wins).
			if ( busy ) {
				pending = calculate || true === pending;
				return;
			}
			// No option chosen while the address is known: nothing to ask for yet.
			if ( variable && ! cartValue( 'variation_id' ) && known && ! calculate ) {
				render( { kind: 'note', message: settings.choose } );
				return;
			}

			body.append( 'product', productId );
			body.append( 'variation', cartValue( 'variation_id' ) );
			body.append( 'quantity', cartValue( 'quantity' ) || '1' );
			if ( calculate ) {
				body.append( 'calculate', '1' );
				body.append( 'country', field( 'calc_shipping_country' ).value );
				body.append( 'state', field( 'calc_shipping_state' ) ? field( 'calc_shipping_state' ).value : '' );
				body.append( 'postcode', field( 'calc_shipping_postcode' ).value );
				render( { kind: 'note', message: settings.calculating } );
			}

			busy = true;
			box.setAttribute( 'aria-busy', 'true' );
			window.fetch( settings.url, {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			} ).then( function ( response ) {
				return response.json();
			} ).then( function ( data ) {
				show( data, calculate );
			} ).catch( function () {
				render( { kind: 'error', message: settings.failed } );
			} ).then( function () {
				var again = pending;

				busy = false;
				pending = null;
				box.removeAttribute( 'aria-busy' );
				// Costs follow a change only for a known address; a calculation is always sent.
				if ( true === again || ( false === again && known ) ) {
					request( again );
				}
			} );
		}

		// The page may not know the visitor's country: WooCommerce's script draws the provinces of the chosen one.
		if ( window.jQuery ) {
			window.jQuery( field( 'calc_shipping_country' ) ).trigger( 'change' );
		}

		toggle.addEventListener( 'click', function () {
			openForm( form.hidden );
		} );

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			request( true );
		} );

		form.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key ) {
				openForm( false );
				toggle.focus();
			}
		} );

		if ( cartForm ) {
			// The option or the quantity changed while costs show: the costs follow. While the first
			// request runs the address is not known yet, so the change waits for its answer.
			var follow = function () {
				if ( known || busy ) {
					request( false );
				}
			};
			if ( window.jQuery ) {
				window.jQuery( cartForm ).on( 'found_variation reset_data', function () {
					window.setTimeout( follow, 0 );
				} );
			}
			cartForm.addEventListener( 'change', function ( event ) {
				if ( event.target && 'quantity' === event.target.name ) {
					window.clearTimeout( timer );
					timer = window.setTimeout( follow, 300 );
				}
			} );
		}

		if ( -1 !== document.cookie.indexOf( 'woocommerce_items_in_cart=' ) || document.body.classList.contains( 'logged-in' ) || marked() ) {
			request( false );
		}
	}

	function start() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-arnsmesu-ship]' ), init );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
