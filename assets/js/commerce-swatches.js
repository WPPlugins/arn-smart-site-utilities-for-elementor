/**
 * Basic variation swatches (class-arnsmesu-commerce-swatches.php).
 *
 * Each swatch group ([data-arnsmesu-swatches="attribute_…"]) stands for one
 * drop-down list of WooCommerce's variation form. Once a group is set up, its
 * list is hidden (it stays in the form), a chosen swatch writes its value into
 * the list and sends a change event, and every change of the list (also
 * WooCommerce's own, such as Clear) is shown on the swatches. A swatch is off
 * while WooCommerce disables or removes its value in the list.
 */
( function () {
	'use strict';

	function selectFor( group ) {
		var form = group.closest( 'form' );
		var name = group.getAttribute( 'data-arnsmesu-swatches' );
		if ( ! form ) {
			return null;
		}
		return Array.prototype.filter.call( form.querySelectorAll( 'select' ), function ( select ) {
			return select.getAttribute( 'name' ) === name;
		} )[ 0 ] || null;
	}

	function optionFor( select, value ) {
		return Array.prototype.filter.call( select.querySelectorAll( 'option' ), function ( option ) {
			return option.value === value;
		} )[ 0 ] || null;
	}

	function readyGroups( form ) {
		return Array.prototype.filter.call( form.querySelectorAll( '[data-arnsmesu-swatches]' ), function ( group ) {
			return '1' === group.getAttribute( 'data-arnsmesu-ready' );
		} );
	}

	// Shows the values of the lists on the swatches: chosen, available and the one Tab reaches.
	function sync( form ) {
		readyGroups( form ).forEach( function ( group ) {
			var select = selectFor( group );
			var swatches = group.querySelectorAll( '.arnsmesu-swatch' );
			var tabbable = null;
			if ( ! select ) {
				return;
			}
			Array.prototype.forEach.call( swatches, function ( swatch ) {
				var value = swatch.getAttribute( 'data-value' );
				var option = optionFor( select, value );
				var checked = '' !== value && value === select.value;
				var available = !! option && ! option.disabled;
				swatch.setAttribute( 'aria-checked', checked ? 'true' : 'false' );
				if ( available ) {
					swatch.removeAttribute( 'aria-disabled' );
				} else {
					swatch.setAttribute( 'aria-disabled', 'true' );
				}
				if ( checked ) {
					tabbable = swatch;
				}
			} );
			tabbable = tabbable || group.querySelector( '.arnsmesu-swatch:not([aria-disabled="true"])' ) || swatches[ 0 ];
			Array.prototype.forEach.call( swatches, function ( swatch ) {
				swatch.setAttribute( 'tabindex', swatch === tabbable ? '0' : '-1' );
			} );
		} );
	}

	function watchForm( form ) {
		var update = function () {
			sync( form );
		};
		if ( '1' === form.getAttribute( 'data-arnsmesu-swatch-form' ) ) {
			return;
		}
		form.setAttribute( 'data-arnsmesu-swatch-form', '1' );
		// WooCommerce changes its lists through jQuery, which sends no native events.
		if ( window.jQuery ) {
			window.jQuery( form ).on( 'change woocommerce_update_variation_values reset_data', update );
		} else {
			form.addEventListener( 'change', update );
		}
	}

	function setupGroup( group ) {
		var select = selectFor( group );
		if ( ! select || '1' === group.getAttribute( 'data-arnsmesu-ready' ) ) {
			return;
		}
		group.setAttribute( 'data-arnsmesu-ready', '1' );
		// The list stays in the form for WooCommerce, but out of sight and out of the tab order.
		select.classList.add( 'arnsmesu-swatch-select' );
		select.setAttribute( 'tabindex', '-1' );
		select.setAttribute( 'aria-hidden', 'true' );
		watchForm( group.closest( 'form' ) );
		sync( group.closest( 'form' ) );
	}

	function choose( swatch ) {
		var group = swatch.closest( '[data-arnsmesu-swatches]' );
		var select = group ? selectFor( group ) : null;
		var value;
		if ( ! select || 'true' === swatch.getAttribute( 'aria-disabled' ) ) {
			return;
		}
		// Choosing the chosen value again clears it.
		value = 'true' === swatch.getAttribute( 'aria-checked' ) ? '' : swatch.getAttribute( 'data-value' );
		if ( '' !== value && ! optionFor( select, value ) ) {
			return;
		}
		select.value = value;
		select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		sync( group.closest( 'form' ) );
	}

	// Arrow keys move through the available swatches of a group (mirrored on right-to-left pages), Home and End jump.
	function move( swatch, key ) {
		var group = swatch.closest( '[data-arnsmesu-swatches]' );
		var swatches = Array.prototype.filter.call( group.querySelectorAll( '.arnsmesu-swatch' ), function ( item ) {
			return item === swatch || 'true' !== item.getAttribute( 'aria-disabled' );
		} );
		var index = swatches.indexOf( swatch );
		var rtl = 'rtl' === window.getComputedStyle( group ).direction;
		var target = null;
		if ( 'ArrowDown' === key || ( rtl ? 'ArrowLeft' : 'ArrowRight' ) === key ) {
			target = swatches[ ( index + 1 ) % swatches.length ];
		} else if ( 'ArrowUp' === key || ( rtl ? 'ArrowRight' : 'ArrowLeft' ) === key ) {
			target = swatches[ ( index - 1 + swatches.length ) % swatches.length ];
		} else if ( 'Home' === key ) {
			target = swatches[ 0 ];
		} else if ( 'End' === key ) {
			target = swatches[ swatches.length - 1 ];
		}
		if ( ! target ) {
			return false;
		}
		target.focus();
		if ( target !== swatch && 'true' !== target.getAttribute( 'aria-checked' ) ) {
			choose( target );
		}
		return true;
	}

	document.addEventListener( 'click', function ( event ) {
		var swatch = event.target.closest ? event.target.closest( '[data-arnsmesu-swatches] .arnsmesu-swatch' ) : null;
		if ( swatch ) {
			event.preventDefault();
			choose( swatch );
		}
	} );

	document.addEventListener( 'keydown', function ( event ) {
		var swatch = event.target.closest ? event.target.closest( '[data-arnsmesu-swatches] .arnsmesu-swatch' ) : null;
		if ( swatch && move( swatch, event.key ) ) {
			event.preventDefault();
		}
	} );

	function setup() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-arnsmesu-swatches]' ), setupGroup );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', setup );
	} else {
		setup();
	}
}() );
