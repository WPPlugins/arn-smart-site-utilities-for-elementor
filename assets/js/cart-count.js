/**
 * Header & Footer cart count (4.0.0, VDX-P-230 proposal 1): keeps the item
 * counts of the header cart (.arnsmesu-hf-cart-count) and of the ARN Header Tools
 * widget (.arnsmesu-header-tool__count) up to date without WooCommerce's cart
 * fragments script, so jQuery and the mini cart styles stay off pages that do
 * not need them.
 *
 * - The page may come from a page cache: while the visitor has a cart (the
 *   woocommerce_items_in_cart cookie, readable by scripts) the count is asked
 *   for from the Store API (GET wc/store/v1/cart, window.arnsmesuCartCount.url);
 *   without that cookie the cart is empty and nothing is asked for.
 * - The answer is kept for the browser tab (sessionStorage) with the cart hash
 *   it was asked for (the woocommerce_cart_hash cookie), so later pages show it
 *   without a request until the cart hash changes.
 * - After an add to cart of the WooCommerce blocks (wc-blocks_added_to_cart,
 *   wc-blocks_removed_from_cart) and after a change on the classic cart page
 *   (the jQuery events updated_wc_div and wc_fragment_refresh) the count is
 *   asked for again. WooCommerce's own add to cart buttons and mini cart send
 *   their cart fragments, which carry the count
 *   (ARNSMESU_HF_Front::cart_fragment()), so they need no request here.
 * - The Cart and Checkout blocks change a quantity in their data store
 *   (wc/store/cart) without a page event, so where that store is on the page
 *   the count follows it.
 * - A page shown again from the browser's back-forward cache checks again.
 */
( function () {
	'use strict';

	var settings = window.arnsmesuCartCount || {};
	var storageKey = 'arnsmesu-cart-count';
	var countSelector = '.arnsmesu-hf-cart-count, .arnsmesu-header-tool__count';
	var asking = false;

	function cookie( name ) {
		var match = document.cookie.match( new RegExp( '(?:^|;\\s*)' + name + '=([^;]*)' ) );

		return match ? match[1] : null;
	}

	function hasCart() {
		return null !== cookie( 'woocommerce_items_in_cart' );
	}

	function show( count ) {
		count = Math.max( 0, parseInt( count, 10 ) || 0 );
		Array.prototype.forEach.call( document.querySelectorAll( countSelector ), function ( badge ) {
			badge.textContent = String( count );
			badge.hidden = 0 === count;
		} );
	}

	/**
	 * The count kept for this cart hash, or null. Storage may be blocked
	 * (private windows, site data switched off): then nothing is kept.
	 */
	function remembered( hash ) {
		var kept;

		if ( ! hash ) {
			return null;
		}
		try {
			kept = JSON.parse( window.sessionStorage.getItem( storageKey ) || 'null' );
		} catch ( error ) {
			return null;
		}

		return kept && kept.hash === hash && 'number' === typeof kept.count ? kept.count : null;
	}

	function remember( hash, count ) {
		if ( ! hash ) {
			return;
		}
		try {
			window.sessionStorage.setItem( storageKey, JSON.stringify( { hash: hash, count: count } ) );
		} catch ( error ) {
			// Nothing is kept; the next page asks again.
		}
	}

	/**
	 * Brings the count up to date. Without force, a count kept for the
	 * current cart hash is shown without a request.
	 */
	function refresh( force ) {
		var hash;
		var kept;

		if ( ! hasCart() ) {
			show( 0 );
			return;
		}
		hash = cookie( 'woocommerce_cart_hash' );
		kept = true === force ? null : remembered( hash );
		if ( null !== kept ) {
			show( kept );
			return;
		}
		if ( asking || ! settings.url || ! window.fetch ) {
			return;
		}
		asking = true;
		window.fetch( settings.url, {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		} ).then( function ( response ) {
			if ( ! response.ok ) {
				throw new Error( 'HTTP ' + response.status );
			}
			return response.json();
		} ).then( function ( cart ) {
			if ( cart && 'number' === typeof cart.items_count ) {
				show( cart.items_count );
				remember( hash, cart.items_count );
			}
		} ).catch( function () {
			// The count stays as the page printed it.
		} ).then( function () {
			asking = false;
		} );
	}

	function refreshNow() {
		refresh( true );
	}

	/**
	 * Follows the cart of the blocks' data store once that store has its
	 * cart; nothing here makes the store ask for it.
	 */
	function followCartStore() {
		var data = window.wp && window.wp.data;
		var store = data && 'function' === typeof data.select ? data.select( 'wc/store/cart' ) : null;
		var shown = null;

		if ( ! store || 'function' !== typeof store.getCartData || 'function' !== typeof store.hasFinishedResolution ) {
			return;
		}
		data.subscribe( function () {
			var cart;

			if ( ! store.hasFinishedResolution( 'getCartData' ) ) {
				return;
			}
			cart = store.getCartData();
			if ( cart && 'number' === typeof cart.itemsCount && cart.itemsCount !== shown ) {
				shown = cart.itemsCount;
				show( shown );
				remember( cookie( 'woocommerce_cart_hash' ), shown );
			}
		} );
	}

	function start() {
		if ( ! document.querySelector( countSelector ) ) {
			return;
		}
		refresh();
		document.body.addEventListener( 'wc-blocks_added_to_cart', refreshNow );
		document.body.addEventListener( 'wc-blocks_removed_from_cart', refreshNow );
		if ( window.jQuery ) {
			window.jQuery( document.body ).on( 'updated_wc_div wc_fragment_refresh', refreshNow );
		}
		// The blocks' scripts may run after this deferred one.
		if ( 'complete' === document.readyState ) {
			followCartStore();
		} else {
			window.addEventListener( 'load', followCartStore );
		}
		window.addEventListener( 'pageshow', function ( event ) {
			if ( event.persisted ) {
				refresh();
			}
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
