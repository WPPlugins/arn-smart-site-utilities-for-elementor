/**
 * ARN Smart Site Utilities, Quantity Discounts: the "You save" row in the Cart
 * and Checkout blocks.
 *
 * The amount is worked out on the server and comes with the Store API cart
 * response (extensions["arnsmesu-discount-rules"]), which WooCommerce refreshes
 * whenever the cart changes. This script only shows it in the blocks' order
 * meta slot. WooCommerce loads it only on pages that render one of the blocks.
 */
( function () {
	'use strict';

	var wp = window.wp || {};
	var wc = window.wc || {};
	var checkout = wc.blocksCheckout;

	if ( ! wp.plugins || ! wp.element || ! checkout || ! checkout.ExperimentalOrderMeta ) {
		return;
	}

	var el = wp.element.createElement;
	var NAMESPACE = 'arnsmesu-discount-rules';

	/**
	 * The savings row; the slot passes the cart extensions to it.
	 *
	 * @param {Object} props Slot props: extensions, cart, context.
	 * @return {Object|null} Element, or null without savings.
	 */
	function Savings( props ) {
		var data = props.extensions ? props.extensions[ NAMESPACE ] : null;

		if ( ! data || ! data.amount ) {
			return null;
		}

		return el(
			'div',
			{ className: 'wc-block-components-totals-item arnsmesu-dr-saved' },
			el(
				'span',
				{ className: 'wc-block-components-totals-item__label' },
				data.label
			),
			el(
				'span',
				{ className: 'wc-block-components-totals-item__value' },
				data.amount
			)
		);
	}

	wp.plugins.registerPlugin( 'arnsmesu-discount-rules', {
		scope: 'woocommerce-checkout',
		render: function () {
			return el( checkout.ExperimentalOrderMeta, null, el( Savings ) );
		}
	} );
}() );
