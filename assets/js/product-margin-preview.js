/**
 * Product Identifiers: the live, unsaved profit-margin preview on the product
 * edit screen. Selling price (sale price first) with an estimated tax removed,
 * minus every enabled internal cost field.
 * Data: window.arnsmesuMarginPreview (costIds, taxRate, pricesIncludeTax).
 */
( function () {
	'use strict';

	var config = window.arnsmesuMarginPreview;
	var out = document.getElementById( 'arnsmesu-margin-preview' );
	if ( ! config || ! out ) {
		return;
	}
	var costIds = Array.isArray( config.costIds ) ? config.costIds : [];
	var taxRate = Number( config.taxRate ) || 0;
	var pricesIncludeTax = true === config.pricesIncludeTax;

	function num( id ) {
		var el = document.getElementById( id );
		if ( ! el ) {
			return 0;
		}
		var v = parseFloat( String( el.value || '' ).replace( ',', '.' ) );
		return isNaN( v ) ? 0 : v;
	}

	function recalc() {
		var price = num( '_sale_price' ) || num( '_regular_price' );
		if ( ! price ) {
			out.textContent = '—';
			return;
		}
		var priceExclTax = ( pricesIncludeTax && taxRate > 0 ) ? price / ( 1 + taxRate / 100 ) : price;
		var totalCost = 0;
		costIds.forEach( function ( id ) {
			totalCost += num( id );
		} );
		var profit = priceExclTax - totalCost;
		var margin = priceExclTax > 0 ? ( profit / priceExclTax * 100 ) : 0;
		out.textContent = margin.toFixed( 1 ) + '% (' + profit.toFixed( 2 ) + ')';
	}

	[ '_regular_price', '_sale_price' ].concat( costIds ).forEach( function ( id ) {
		var el = document.getElementById( id );
		if ( el ) {
			el.addEventListener( 'input', recalc );
			el.addEventListener( 'change', recalc );
		}
	} );
	recalc();
}() );
