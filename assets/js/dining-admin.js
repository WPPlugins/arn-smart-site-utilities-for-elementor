/**
 * Menu & Orders (ARN Smart Site Utilities, VDX-F-080 f1a): the module's admin screens. No
 * library.
 *
 * Product screen, "Menu" tab ([data-arnsmesu-dn-editor], ARNSMESU_Dining_Product): adds,
 * removes and orders option groups and their choices (copies of the tab's templates) and, when
 * the product form is sent, writes the groups as JSON into the hidden field the server reads.
 *
 * Products → Menu ([data-arnsmesu-dn-admin], ARNSMESU_Dining_Menu_Admin): the "Sold out"
 * switches and the arrows call the REST routes dining/soldout and dining/move with the
 * page's REST nonce; a moved row changes places on the page and keeps the focus.
 */
( function () {
	'use strict';

	function each( list, callback ) {
		Array.prototype.forEach.call( list, callback );
	}

	/* Option groups editor ------------------------------------------------------------- */

	function field( row, name ) {
		return row.querySelector( '[data-field="' + name + '"]' );
	}

	function groupField( group, name ) {
		return group.querySelector( ':scope > [data-field="' + name + '"], :scope > .arnsmesu-dn-row [data-field="' + name + '"]' );
	}

	function collect( list ) {
		var groups = [];
		each( list.querySelectorAll( '[data-arnsmesu-dn-group]' ), function ( group ) {
			var choices = [];
			each( group.querySelectorAll( '[data-arnsmesu-dn-choice]' ), function ( row ) {
				var allergens = [];
				each( field( row, 'allergens' ).options, function ( option ) {
					if ( option.selected ) {
						allergens.push( option.value );
					}
				} );
				choices.push( {
					id: field( row, 'id' ).value,
					name: field( row, 'name' ).value,
					price: field( row, 'price' ).value,
					sold_out: field( row, 'sold_out' ).checked,
					'default': field( row, 'default' ).checked,
					allergens: allergens
				} );
			} );
			groups.push( {
				id: groupField( group, 'id' ).value,
				name: groupField( group, 'name' ).value,
				type: groupField( group, 'type' ).value,
				required: groupField( group, 'required' ).checked,
				min: parseInt( groupField( group, 'min' ).value, 10 ) || 0,
				max: parseInt( groupField( group, 'max' ).value, 10 ) || 0,
				choices: choices
			} );
		} );
		return { groups: groups };
	}

	function move( row, direction ) {
		var sibling = 'up' === direction ? row.previousElementSibling : row.nextElementSibling;
		if ( ! sibling ) {
			return;
		}
		if ( 'up' === direction ) {
			row.parentNode.insertBefore( row, sibling );
		} else {
			row.parentNode.insertBefore( sibling, row );
		}
	}

	function editor( root ) {
		var list = root.querySelector( '[data-arnsmesu-dn-groups]' );
		var json = root.querySelector( '[data-arnsmesu-dn-json]' );
		var groupTemplate = root.querySelector( '[data-arnsmesu-dn-group-template]' );
		var choiceTemplate = root.querySelector( '[data-arnsmesu-dn-choice-template]' );
		var form = root.closest( 'form' );

		root.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( 'button' );
			var row;
			var choices;
			if ( ! button || ! root.contains( button ) ) {
				return;
			}
			if ( button.hasAttribute( 'data-arnsmesu-dn-add-group' ) ) {
				list.appendChild( document.importNode( groupTemplate.content, true ) );
				row = list.lastElementChild;
				row.querySelector( '[data-arnsmesu-dn-choices]' ).appendChild( document.importNode( choiceTemplate.content, true ) );
				groupField( row, 'name' ).focus();
			} else if ( button.hasAttribute( 'data-arnsmesu-dn-add-choice' ) ) {
				choices = button.closest( '[data-arnsmesu-dn-group]' ).querySelector( '[data-arnsmesu-dn-choices]' );
				choices.appendChild( document.importNode( choiceTemplate.content, true ) );
				field( choices.lastElementChild, 'name' ).focus();
			} else if ( button.hasAttribute( 'data-arnsmesu-dn-remove' ) ) {
				row = button.closest( '[data-arnsmesu-dn-choice], [data-arnsmesu-dn-group]' );
				row.parentNode.removeChild( row );
			} else if ( button.hasAttribute( 'data-arnsmesu-dn-move' ) ) {
				move( button.closest( '[data-arnsmesu-dn-choice], [data-arnsmesu-dn-group]' ), button.getAttribute( 'data-arnsmesu-dn-move' ) );
				button.focus();
			}
		} );

		if ( form ) {
			form.addEventListener( 'submit', function () {
				json.value = JSON.stringify( collect( list ) );
			} );
		}
	}

	/* Products → Menu ------------------------------------------------------------------ */

	function menuPage( root ) {
		var status = root.querySelector( '[data-arnsmesu-dn-status]' );
		var failed = root.getAttribute( 'data-failed' ) || '';

		function say( message ) {
			status.textContent = '';
			window.setTimeout( function () {
				status.textContent = message || '';
			}, 60 );
		}

		function post( route, body ) {
			return window.fetch( root.getAttribute( 'data-rest' ) + route, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': root.getAttribute( 'data-nonce' ) || ''
				},
				body: JSON.stringify( body )
			} ).then( function ( response ) {
				return response.json().then( function ( data ) {
					return { ok: response.ok, data: data || {} };
				} );
			} );
		}

		function soldOut( button ) {
			var pressed = 'true' === button.getAttribute( 'aria-pressed' );
			button.disabled = true;
			post( 'soldout', {
				product: parseInt( button.getAttribute( 'data-arnsmesu-dn-soldout' ), 10 ),
				sold_out: ! pressed
			} ).then( function ( result ) {
				button.disabled = false;
				if ( result.ok ) {
					button.setAttribute( 'aria-pressed', result.data.sold_out ? 'true' : 'false' );
				}
				say( result.ok ? result.data.message : result.data.message || failed );
				button.focus();
			} ).catch( function () {
				button.disabled = false;
				say( failed );
			} );
		}

		function order( button ) {
			var direction = button.getAttribute( 'data-arnsmesu-dn-order' );
			post( 'move', {
				type: button.getAttribute( 'data-type' ),
				id: parseInt( button.getAttribute( 'data-id' ), 10 ),
				section: parseInt( button.getAttribute( 'data-section' ), 10 ) || 0,
				direction: direction
			} ).then( function ( result ) {
				if ( ! result.ok ) {
					say( result.data.message || failed );
					return;
				}
				move( button.closest( '[data-arnsmesu-dn-row]' ), direction );
				button.focus();
				say( root.getAttribute( 'data-moved' ) );
			} ).catch( function () {
				say( failed );
			} );
		}

		root.addEventListener( 'click', function ( event ) {
			var soldOutButton = event.target.closest( '[data-arnsmesu-dn-soldout]' );
			var orderButton = event.target.closest( '[data-arnsmesu-dn-order]' );
			if ( soldOutButton ) {
				soldOut( soldOutButton );
			} else if ( orderButton ) {
				order( orderButton );
			}
		} );
	}

	each( document.querySelectorAll( '[data-arnsmesu-dn-editor]' ), editor );
	each( document.querySelectorAll( '[data-arnsmesu-dn-admin]' ), menuPage );
}() );
