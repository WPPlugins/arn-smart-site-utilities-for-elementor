/**
 * Menu & Orders (ARN Smart Site Utilities, VDX-F-080 f1a): the menu block's filters and its
 * option window. No library. Settings and texts come in window.arnsmesuDining
 * (ARNSMESU_Dining_Front::script_data()).
 *
 * Filters: ticking a diet or an allergen hides the dishes at once (data-diets,
 * data-allergens; a dish's own allergens only), and sections and menus left without a dish;
 * the form's button is for pages without the script.
 *
 * Option window: "Add" copies the dish's template into the block's native dialog (modal: the
 * page behind it is inert, Escape closes it, focus goes back to "Add"), keeps a running total
 * (shown only; the cart prices the line), checks each group's rule and sends the choices to
 * the REST route dining/cart with the page's REST nonce. WooCommerce's cart fragments are then
 * refreshed. Without dialog support "Add" stays a link to the dish's page.
 */
( function () {
	'use strict';

	var config = window.arnsmesuDining || {};
	var text = config.text || {};
	var money = config.money || {};

	function each( list, callback ) {
		Array.prototype.forEach.call( list, callback );
	}

	/* Prices --------------------------------------------------------------------------- */

	function formatPrice( amount ) {
		var decimals = 'number' === typeof money.decimals ? money.decimals : 2;
		var parts = Math.abs( amount ).toFixed( decimals ).split( '.' );
		var whole = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, money.thousand || '' );
		var number = parts.length > 1 ? whole + ( money.decimal || '.' ) + parts[ 1 ] : whole;
		var format = ( money.format || '%1$s%2$s' ).replace( /&nbsp;/g, ' ' );
		return ( amount < 0 ? '-' : '' ) + format.replace( '%1$s', money.symbol || '' ).replace( '%2$s', number );
	}

	function priceOf( input ) {
		return parseFloat( input.getAttribute( 'data-price' ) ) || 0;
	}

	/* Messages ------------------------------------------------------------------------- */

	function announce( menu, message ) {
		var status = menu.querySelector( '.arnsmesu-dn-status' );
		if ( ! status || ! message ) {
			return;
		}
		status.textContent = '';
		window.setTimeout( function () {
			status.textContent = message;
		}, 60 );
	}

	function setError( dialog, message ) {
		var error = dialog.querySelector( '[data-arnsmesu-dn-error]' );
		error.textContent = message;
		error.hidden = '' === message;
	}

	/* Filters -------------------------------------------------------------------------- */

	function checkedValues( form, selector ) {
		var values = [];
		each( form.querySelectorAll( selector ), function ( input ) {
			if ( input.checked ) {
				values.push( input.value );
			}
		} );
		return values;
	}

	function hasVisibleItem( element ) {
		return null !== element.querySelector( '[data-arnsmesu-dn-item]:not([hidden])' );
	}

	function applyFilters( menu, form ) {
		var diets = checkedValues( form, '[data-arnsmesu-dn-diet]' );
		var free = checkedValues( form, '[data-arnsmesu-dn-free]' );
		var shown = 0;

		each( menu.querySelectorAll( '[data-arnsmesu-dn-item]' ), function ( item ) {
			var itemDiets = ( item.getAttribute( 'data-diets' ) || '' ).split( ' ' );
			var itemAllergens = ( item.getAttribute( 'data-allergens' ) || '' ).split( ' ' );
			var passes = diets.every( function ( diet ) {
				return -1 !== itemDiets.indexOf( diet );
			} ) && free.every( function ( allergen ) {
				return -1 === itemAllergens.indexOf( allergen );
			} );
			item.hidden = ! passes;
			if ( passes ) {
				shown++;
			}
		} );
		each( menu.querySelectorAll( '[data-arnsmesu-dn-section], [data-arnsmesu-dn-part]' ), function ( part ) {
			part.hidden = ! hasVisibleItem( part );
		} );
		menu.querySelector( '.arnsmesu-dn-no-match' ).hidden = shown > 0;
		announce( menu, shown > 0 ? ( text.shown || '%d' ).replace( '%d', shown ) : text.nothing );
	}

	/* Option window -------------------------------------------------------------------- */

	function quantityOf( form ) {
		var input = form.querySelector( 'input[name="quantity"]' );
		var quantity = input ? parseInt( input.value, 10 ) : 1;
		return Math.max( 1, Math.min( 99, quantity || 1 ) );
	}

	function updateTotal( dialog ) {
		var form = dialog.querySelector( 'form' );
		var size = form.querySelector( 'input[name="variation_id"]:checked' );
		var total = size ? priceOf( size ) : parseFloat( dialog.getAttribute( 'data-price' ) ) || 0;
		each( form.querySelectorAll( '[data-arnsmesu-dn-group] input:checked' ), function ( input ) {
			total += priceOf( input );
		} );
		dialog.querySelector( '[data-arnsmesu-dn-total]' ).textContent = formatPrice( total * quantityOf( form ) );
	}

	function chosenIds( group ) {
		var ids = [];
		each( group.querySelectorAll( 'input:checked' ), function ( input ) {
			if ( '' !== input.value ) {
				ids.push( input.value );
			}
		} );
		return ids;
	}

	function firstBrokenGroup( form ) {
		var broken = null;
		each( form.querySelectorAll( '[data-arnsmesu-dn-group]' ), function ( group ) {
			var min = parseInt( group.getAttribute( 'data-min' ), 10 ) || 0;
			var max = parseInt( group.getAttribute( 'data-max' ), 10 ) || 0;
			var count = chosenIds( group ).length;
			var invalid = count < min || ( max > 0 && count > max );
			group.classList.toggle( 'is-invalid', invalid );
			if ( invalid && ! broken ) {
				broken = group;
			}
		} );
		return broken;
	}

	function openDialog( dialog, link ) {
		var template = document.getElementById( link.getAttribute( 'data-arnsmesu-dn-add' ) );
		var body = dialog.querySelector( '[data-arnsmesu-dn-body]' );
		var first;
		if ( ! template ) {
			return false;
		}
		body.textContent = '';
		body.appendChild( document.importNode( template.content, true ) );
		dialog.querySelector( '.arnsmesu-dn-dialog-title' ).textContent = template.getAttribute( 'data-title' );
		dialog.setAttribute( 'data-product', template.getAttribute( 'data-product' ) );
		dialog.setAttribute( 'data-price', template.getAttribute( 'data-price' ) );
		setError( dialog, '' );
		updateTotal( dialog );
		dialog.showModal();
		first = body.querySelector( 'input:not([disabled]):not([type="hidden"]), select, textarea' );
		if ( first ) {
			first.focus();
		}
		return true;
	}

	function refreshCart() {
		if ( window.jQuery ) {
			window.jQuery( document.body ).trigger( 'wc_fragment_refresh' );
		}
		document.body.dispatchEvent( new window.CustomEvent( 'wc-blocks_added_to_cart', { bubbles: true } ) );
	}

	function send( menu, dialog ) {
		var form = dialog.querySelector( 'form' );
		var broken = firstBrokenGroup( form );
		var button = form.querySelector( 'button[type="submit"]' );
		var size = form.querySelector( 'input[name="variation_id"]:checked' );
		var note = form.querySelector( 'textarea[name="arnsmesu_dn_note"]' );
		var payload = {
			product: parseInt( dialog.getAttribute( 'data-product' ), 10 ),
			variation: size ? parseInt( size.value, 10 ) : 0,
			quantity: quantityOf( form ),
			choices: {},
			note: note ? note.value : ''
		};

		if ( broken ) {
			var rule = broken.querySelector( '.arnsmesu-dn-rule' );
			var focusable = broken.querySelector( 'input:not([disabled])' );
			setError( dialog, ( text.choose || '' ) + ( rule ? ' ' + broken.querySelector( 'legend' ).textContent.trim() + ': ' + rule.textContent : '' ) );
			if ( focusable ) {
				focusable.focus();
			}
			return;
		}
		each( form.querySelectorAll( '[data-arnsmesu-dn-group]' ), function ( group ) {
			var ids = chosenIds( group );
			if ( ids.length ) {
				payload.choices[ group.getAttribute( 'data-arnsmesu-dn-group' ) ] = ids;
			}
		} );

		button.disabled = true;
		setError( dialog, '' );
		window.fetch( config.rest, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.nonce || ''
			},
			body: JSON.stringify( payload )
		} ).then( function ( response ) {
			return response.json().then( function ( data ) {
				return { ok: response.ok, data: data || {} };
			} );
		} ).then( function ( result ) {
			button.disabled = false;
			if ( ! result.ok ) {
				setError( dialog, result.data.message || text.failed );
				return;
			}
			dialog.close();
			announce( menu, result.data.message || text.added );
			refreshCart();
		} ).catch( function () {
			button.disabled = false;
			setError( dialog, text.failed );
		} );
	}

	/* Start ---------------------------------------------------------------------------- */

	function init( menu ) {
		var form = menu.querySelector( '.arnsmesu-dn-filters' );
		var dialog = menu.querySelector( '[data-arnsmesu-dn-dialog]' );
		var opener = null;

		if ( menu.hasAttribute( 'data-arnsmesu-dn-ready' ) ) {
			return;
		}
		menu.setAttribute( 'data-arnsmesu-dn-ready', '' );

		if ( form ) {
			form.querySelector( '.arnsmesu-dn-apply' ).hidden = true;
			form.addEventListener( 'change', function () {
				applyFilters( menu, form );
			} );
			form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				applyFilters( menu, form );
			} );
		}

		if ( ! dialog || 'function' !== typeof dialog.showModal || ! window.fetch ) {
			return;
		}
		setError( dialog, '' );
		menu.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( '[data-arnsmesu-dn-add]' );
			if ( link && menu.contains( link ) && openDialog( dialog, link ) ) {
				event.preventDefault();
				opener = link;
			}
		} );
		dialog.querySelector( '[data-arnsmesu-dn-close]' ).addEventListener( 'click', function () {
			dialog.close();
		} );
		dialog.addEventListener( 'close', function () {
			if ( opener ) {
				opener.focus();
			}
		} );
		dialog.addEventListener( 'change', function () {
			updateTotal( dialog );
		} );
		dialog.addEventListener( 'input', function () {
			updateTotal( dialog );
		} );
		dialog.querySelector( 'form' ).addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			send( menu, dialog );
		} );
	}

	each( document.querySelectorAll( '[data-arnsmesu-dn-menu]' ), init );
}() );
