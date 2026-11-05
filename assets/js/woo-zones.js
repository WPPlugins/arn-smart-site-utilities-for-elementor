/**
 * Pricing zones on the store front (VDX-D-04).
 *
 * - The zone selector ([arnsmesu_zone_selector]): the button opens the list,
 *   on the side of the button where it fits in the window (is-end); a
 *   zone is kept in the cookie arnvx_zone and the page opens again with its
 *   prices (the cart's stored fragments are dropped, so the mini cart is drawn
 *   anew). The links work without this script (?arnvx_zone=…).
 * - Cached pages: a page cache keeps the prices of the zone the page was made
 *   for (arnsmesuZones.rendered). When the visitor's zone is another one, or not
 *   known yet, one request asks for the prices of the products on the page
 *   (data-arnsmesu-zp) and of the page's variations, and swaps them in. The zone
 *   found is kept in arnvx_zone_auto, so the next page asks only when its zone
 *   differs. The cart, the checkout and the account pages are never cached:
 *   their zone is taken as it is.
 *
 * Data: window.arnsmesuZones (url, rendered, fresh, main, cookie, auto, path, days).
 */
( function () {
	'use strict';

	var config = window.arnsmesuZones;
	if ( ! config ) {
		return;
	}

	var variationPrices = null;

	function readCookie( name ) {
		var parts = document.cookie ? document.cookie.split( '; ' ) : [];
		for ( var i = 0; i < parts.length; i++ ) {
			var index = parts[ i ].indexOf( '=' );
			if ( parts[ i ].slice( 0, index ) === name ) {
				return decodeURIComponent( parts[ i ].slice( index + 1 ) );
			}
		}
		return '';
	}

	function writeCookie( name, value ) {
		var age = '' === value ? 0 : config.days * 86400;
		var secure = 'https:' === window.location.protocol ? '; Secure' : '';
		document.cookie = name + '=' + encodeURIComponent( value ) + '; path=' + config.path + '; max-age=' + age + '; SameSite=Lax' + secure;
	}

	/** Drops WooCommerce's stored cart fragments, so the mini cart is drawn with the new prices. */
	function dropFragments() {
		try {
			Object.keys( window.sessionStorage ).forEach( function ( key ) {
				if ( 0 === key.indexOf( 'wc_fragments' ) || 0 === key.indexOf( 'wc_cart_hash' ) ) {
					window.sessionStorage.removeItem( key );
				}
			} );
		} catch ( error ) {
			// Storage blocked: the fragments refresh with the next cart change.
		}
	}

	/* The selector ------------------------------------------------------------- */

	/** How far a box reaches out of the window, on either side (0 when it fits). */
	function overflow( node ) {
		var rect = node.getBoundingClientRect();
		var width = document.documentElement.clientWidth;

		return Math.max( 0, -rect.left ) + Math.max( 0, rect.right - width );
	}

	/**
	 * The open list goes from the start of the button (left, right on RTL pages);
	 * where it would leave the window there, from the end of the button (is-end),
	 * unless that leaves it further out.
	 */
	function placeMenu( menu ) {
		menu.classList.remove( 'is-end' );

		var fromStart = overflow( menu );
		if ( fromStart > 0 ) {
			menu.classList.add( 'is-end' );
			if ( overflow( menu ) > fromStart ) {
				menu.classList.remove( 'is-end' );
			}
		}
	}

	function closeMenu( box, focus ) {
		var button = box.querySelector( '.arnsmesu-zone-selector__button' );
		var menu = box.querySelector( '.arnsmesu-zone-selector__menu' );
		if ( ! menu.hidden ) {
			menu.hidden = true;
			button.setAttribute( 'aria-expanded', 'false' );
			if ( focus ) {
				button.focus();
			}
		}
	}

	function initSelector( box ) {
		var button = box.querySelector( '.arnsmesu-zone-selector__button' );
		var menu = box.querySelector( '.arnsmesu-zone-selector__menu' );
		if ( ! button || ! menu ) {
			return;
		}

		button.addEventListener( 'click', function () {
			var open = menu.hidden;
			menu.hidden = ! open;
			button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			if ( open ) {
				placeMenu( menu );
				var current = menu.querySelector( '[aria-current="true"]' ) || menu.querySelector( 'a' );
				if ( current ) {
					current.focus();
				}
			}
		} );

		box.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key ) {
				closeMenu( box, true );
			}
		} );

		document.addEventListener( 'click', function ( event ) {
			if ( ! box.contains( event.target ) ) {
				closeMenu( box, false );
			}
		} );

		Array.prototype.forEach.call( menu.querySelectorAll( 'a[data-arnsmesu-zone]' ), function ( link ) {
			link.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				writeCookie( config.cookie, link.getAttribute( 'data-arnsmesu-zone' ) );
				writeCookie( config.auto, '' );
				dropFragments();
				window.location.reload();
			} );
		} );
	}

	/* Prices of cached pages --------------------------------------------------- */

	function priceNodes() {
		return Array.prototype.slice.call( document.querySelectorAll( '[data-arnsmesu-zp]' ) );
	}

	function showZone( data ) {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-arnsmesu-zone-label]' ), function ( node ) {
			node.textContent = data.label;
		} );
		Array.prototype.forEach.call( document.querySelectorAll( '[data-arnsmesu-zone-short]' ), function ( node ) {
			node.textContent = data.short;
		} );
		Array.prototype.forEach.call( document.querySelectorAll( 'a[data-arnsmesu-zone]' ), function ( link ) {
			if ( link.getAttribute( 'data-arnsmesu-zone' ) === data.zone ) {
				link.setAttribute( 'aria-current', 'true' );
			} else {
				link.removeAttribute( 'aria-current' );
			}
		} );
	}

	/** The variation form shows the price of the chosen variation from its own data: swap in the zone's. */
	function watchVariations() {
		if ( ! window.jQuery ) {
			return;
		}
		window.jQuery( document.body ).on( 'show_variation', '.variations_form', function ( event, variation ) {
			var id = variation && variation.variation_id ? String( variation.variation_id ) : '';
			if ( variationPrices && Object.prototype.hasOwnProperty.call( variationPrices, id ) ) {
				window.jQuery( this ).find( '.woocommerce-variation-price' ).html( variationPrices[ id ] );
			}
		} );
	}

	function apply( data, nodes ) {
		if ( ! data || 'string' !== typeof data.zone ) {
			return;
		}
		if ( ! readCookie( config.cookie ) ) {
			writeCookie( config.auto, data.zone );
		}
		if ( data.zone === config.rendered ) {
			return;
		}

		nodes.forEach( function ( node ) {
			var id = node.getAttribute( 'data-arnsmesu-zp' );
			if ( data.prices && Object.prototype.hasOwnProperty.call( data.prices, id ) ) {
				node.innerHTML = data.prices[ id ];
			}
		} );

		variationPrices = data.variations && 'object' === typeof data.variations ? data.variations : null;
		showZone( data );
		config.rendered = data.zone;

		document.dispatchEvent( new CustomEvent( 'arnsmesu:zone-prices', { detail: data } ) );
	}

	function refresh() {
		var choice = readCookie( config.cookie );

		if ( config.fresh ) {
			if ( ! choice ) {
				writeCookie( config.auto, config.rendered );
			}
			return;
		}

		var known = choice || readCookie( config.auto );
		if ( known && known === config.rendered ) {
			return;
		}

		var nodes = priceNodes();
		var ids = [];
		nodes.forEach( function ( node ) {
			var id = node.getAttribute( 'data-arnsmesu-zp' );
			if ( id && -1 === ids.indexOf( id ) && ids.length < 60 ) {
				ids.push( id );
			}
		} );

		var body = 'ids=' + encodeURIComponent( ids.join( ',' ) ) + '&main=' + encodeURIComponent( String( config.main || 0 ) );

		window.fetch( config.url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body
		} ).then( function ( response ) {
			return response.ok ? response.json() : null;
		} ).then( function ( data ) {
			apply( data, nodes );
		} ).catch( function () {
			// No answer: the page keeps the prices it came with; the cart and the checkout count the zone anyway.
		} );
	}

	function start() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-arnsmesu-zone-selector]' ), initSelector );
		watchVariations();
		if ( window.fetch ) {
			refresh();
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
