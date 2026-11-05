/**
 * Pricing Zones panel of ARN Utilities → WooCommerce (VDX-D-04): "Add zone"
 * adds a row from the template (its country list gets WooCommerce's enhanced
 * select), "Remove" takes a row away; at the most zones the button hides.
 * Without this script the empty last row adds a zone and an empty name removes
 * one when the settings are saved.
 */
( function () {
	'use strict';

	function isEmpty( row ) {
		var name = row.querySelector( '.arnsmesu-zones__name' );
		var countries = row.querySelector( '.arnsmesu-zones__countries' );
		return ( ! name || '' === name.value.trim() ) && ( ! countries || ! countries.selectedOptions || 0 === countries.selectedOptions.length );
	}

	function initZones( box ) {
		var body = box.querySelector( '[data-arnsmesu-zones-rows]' );
		var template = box.querySelector( 'template[data-arnsmesu-zones-template]' );
		var add = box.querySelector( '[data-arnsmesu-zones-add]' );
		var max = parseInt( box.getAttribute( 'data-max' ), 10 ) || 10;
		var next = 1000;

		if ( ! body || ! template || ! add ) {
			return;
		}

		function rows() {
			return body.querySelectorAll( '[data-arnsmesu-zone-row]' );
		}

		function update() {
			add.hidden = rows().length >= max;
		}

		// The script adds rows itself: the empty row for adding without JavaScript goes, unless it is the only one.
		var all = rows();
		if ( all.length > 1 && isEmpty( all[ all.length - 1 ] ) ) {
			body.removeChild( all[ all.length - 1 ] );
		}

		add.addEventListener( 'click', function () {
			if ( rows().length >= max ) {
				return;
			}
			next++;
			var holder = document.createElement( 'tbody' );
			holder.innerHTML = template.innerHTML.replace( /__index__/g, 'new' + next );
			var row = holder.querySelector( '[data-arnsmesu-zone-row]' );
			body.appendChild( row );
			if ( window.jQuery ) {
				window.jQuery( document.body ).trigger( 'wc-enhanced-select-init' );
			}
			var name = row.querySelector( '.arnsmesu-zones__name' );
			if ( name ) {
				name.focus();
			}
			update();
		} );

		body.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-arnsmesu-zone-remove]' );
			if ( ! button ) {
				return;
			}
			var row = button.closest( '[data-arnsmesu-zone-row]' );
			if ( row ) {
				body.removeChild( row );
				update();
				add.focus();
			}
		} );

		update();
	}

	function start() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-arnsmesu-zones]' ), initZones );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
