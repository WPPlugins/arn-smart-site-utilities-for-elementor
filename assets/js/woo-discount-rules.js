/**
 * ARN Smart Site Utilities, Quantity Discounts: the quantity tiers of a product
 * page (class-arnsmesu-woo-discount-rules-front.php prints them).
 *
 * The row of the quantity in the add to cart field (with what the cart already
 * holds of the product) stands out, and the line under the table says how many
 * more items reach the next tier. A chosen variation brings its own prices
 * (variation data "arnsmesu_tier_prices"); clearing the choice brings back the
 * first ones. Every value is written as text.
 */
( function () {
	'use strict';

	function settingsOf( box ) {
		try {
			return JSON.parse( box.getAttribute( 'data-arnsmesu-tiers' ) ) || {};
		} catch ( error ) {
			return {};
		}
	}

	// The add to cart field of the product the tiers belong to.
	function quantityField( box ) {
		var scope = box.closest( '.product' ) || document;

		return scope.querySelector( 'form.cart input.qty' ) || document.querySelector( 'form.cart input.qty' );
	}

	function writeNudge( nudge, template, count, price ) {
		var parts = String( template ).split( '%1$s' );
		var strong = document.createElement( 'strong' );
		// A translation may put the price (%2$s) before the count (%1$s): it is filled in on either side.
		var withPrice = function ( text ) {
			return String( text || '' ).replace( '%2$s', function () {
				return price;
			} );
		};

		strong.textContent = String( count );
		nudge.textContent = '';
		nudge.appendChild( document.createTextNode( withPrice( parts[ 0 ] ) ) );
		nudge.appendChild( strong );
		nudge.appendChild( document.createTextNode( withPrice( parts[ 1 ] ) ) );
		nudge.hidden = false;
	}

	function update( box ) {
		var settings = settingsOf( box );
		var field = quantityField( box );
		var value = field ? parseFloat( field.value ) : NaN;
		var quantity = ( isNaN( value ) || value < 1 ? 1 : value ) + ( Number( settings.inCart ) || 0 );
		var rows = box.querySelectorAll( '[data-min]' );
		var current = 0;

		rows.forEach( function ( row, index ) {
			if ( quantity >= Number( row.getAttribute( 'data-min' ) ) ) {
				current = index;
			}
		} );

		rows.forEach( function ( row, index ) {
			row.classList.toggle( 'is-current', index === current );
		} );

		var nudge = box.querySelector( '.arnsmesu-tiers__nudge' );
		var next = rows[ current + 1 ];

		if ( ! nudge ) {
			return;
		}

		if ( ! next || ! settings.nudge ) {
			nudge.hidden = true;
			return;
		}

		var price = next.querySelector( '.arnsmesu-tiers__price' );

		writeNudge( nudge, settings.nudge, Number( next.getAttribute( 'data-min' ) ) - quantity, price ? price.textContent.trim() : '' );
	}

	function updateAll() {
		document.querySelectorAll( '[data-arnsmesu-tiers]' ).forEach( update );
	}

	// Prices of the chosen variation, or the first ones again (null).
	function setPrices( prices ) {
		document.querySelectorAll( '[data-arnsmesu-tiers]' ).forEach( function ( box ) {
			box.querySelectorAll( '.arnsmesu-tiers__price' ).forEach( function ( cell, index ) {
				if ( ! cell.hasAttribute( 'data-initial' ) ) {
					cell.setAttribute( 'data-initial', cell.textContent );
				}

				cell.textContent = prices && prices[ index ] ? prices[ index ] : cell.getAttribute( 'data-initial' );
			} );

			update( box );
		} );
	}

	function onQuantity( event ) {
		if ( event.target.matches && event.target.matches( 'input.qty' ) ) {
			updateAll();
		}
	}

	document.addEventListener( 'input', onQuantity );
	document.addEventListener( 'change', onQuantity );

	// WooCommerce's variation form announces the chosen variation with jQuery events.
	if ( window.jQuery ) {
		window.jQuery( document.body ).on( 'found_variation', 'form.variations_form', function ( event, variation ) {
			setPrices( variation && variation.arnsmesu_tier_prices ? variation.arnsmesu_tier_prices : null );
		} );
		window.jQuery( document.body ).on( 'reset_data', 'form.variations_form', function () {
			setPrices( null );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', updateAll );
	} else {
		updateAll();
	}
}() );
