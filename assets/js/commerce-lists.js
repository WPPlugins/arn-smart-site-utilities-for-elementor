/**
 * Basic wishlist and comparison (class-arnsmesu-commerce-lists.php).
 *
 * Visitors keep their lists in this browser (localStorage); logged-in customers
 * in their account, through the nonce-checked lists endpoint, and a browser list
 * is added to the account at the next login.
 *
 * Toggle buttons ([data-arnsmesu-list-toggle]) show with aria-pressed whether
 * their product is in the list, and list pages ([data-arnsmesu-list-view]) are
 * drawn again after every change. A polite status message tells what happened,
 * with a link to the list page when one is chosen.
 */
( function () {
	'use strict';

	var config = window.arnsmesuLists || {};
	var i18n = config.i18n || {};
	var STORAGE_KEY = config.storageKey || 'arnvx_lists';
	var LISTS = [ 'wishlist', 'compare' ];
	var state = {
		wishlist: [],
		compare: []
	};
	var status = null;
	var statusTimer = 0;

	function limit( list ) {
		return config.limits && config.limits[ list ] ? Number( config.limits[ list ] ) : 0;
	}

	// Whole positive numbers, each once, at most the list's limit.
	function cleanIds( ids, list ) {
		var clean = [];
		( Array.isArray( ids ) ? ids : [] ).forEach( function ( id ) {
			var number = parseInt( id, 10 );
			if ( number > 0 && -1 === clean.indexOf( number ) ) {
				clean.push( number );
			}
		} );
		return clean.slice( 0, limit( list ) || clean.length );
	}

	function readLocal() {
		try {
			var data = JSON.parse( window.localStorage.getItem( STORAGE_KEY ) || '{}' );
			return data && 'object' === typeof data ? data : {};
		} catch ( error ) {
			return {};
		}
	}

	function writeLocal() {
		try {
			window.localStorage.setItem( STORAGE_KEY, JSON.stringify( state ) );
			return true;
		} catch ( error ) {
			return false;
		}
	}

	function clearLocal() {
		try {
			window.localStorage.removeItem( STORAGE_KEY );
		} catch ( error ) {
			// Nothing was kept in a browser that blocks storage.
		}
	}

	function updateButtons() {
		document.querySelectorAll( '[data-arnsmesu-list-toggle]' ).forEach( function ( button ) {
			var list = button.getAttribute( 'data-arnsmesu-list-toggle' );
			var id = parseInt( button.getAttribute( 'data-product-id' ), 10 );
			if ( state[ list ] ) {
				button.setAttribute( 'aria-pressed', -1 !== state[ list ].indexOf( id ) ? 'true' : 'false' );
			}
		} );
	}

	// The message stays until the next one, or 8 seconds while it holds no focus.
	function announce( text, list ) {
		var page = config.pages && config.pages[ list ] ? config.pages[ list ] : '';
		var link;
		if ( ! status ) {
			return;
		}
		window.clearTimeout( statusTimer );
		status.textContent = text;
		if ( text && page && i18n.view && i18n.view[ list ] ) {
			link = document.createElement( 'a' );
			link.href = page;
			link.textContent = i18n.view[ list ];
			status.appendChild( document.createTextNode( ' ' ) );
			status.appendChild( link );
		}
		statusTimer = window.setTimeout( function clear() {
			if ( status.contains( document.activeElement ) ) {
				statusTimer = window.setTimeout( clear, 2000 );
				return;
			}
			status.textContent = '';
		}, 8000 );
	}

	function request( url, method, data ) {
		var options = {
			method: method,
			credentials: 'same-origin'
		};
		if ( data ) {
			options.body = new URLSearchParams( data );
		}
		return window.fetch( url, options ).then( function ( response ) {
			return response.json().then( function ( json ) {
				return json;
			}, function () {
				return { success: false, data: {} };
			} );
		} );
	}

	function renderViews() {
		document.querySelectorAll( '[data-arnsmesu-list-view]' ).forEach( function ( view ) {
			var list = view.getAttribute( 'data-arnsmesu-list-view' );
			var url = String( config.viewEndpoint || '' );
			if ( ! url || ! state[ list ] ) {
				return;
			}
			url += ( -1 === url.indexOf( '?' ) ? '?' : '&' ) + 'list=' + encodeURIComponent( list ) + '&ids=' + encodeURIComponent( state[ list ].join( ',' ) );
			request( url, 'GET' ).then( function ( json ) {
				if ( json && json.success && json.data && 'string' === typeof json.data.html ) {
					view.innerHTML = json.data.html;
				}
			} );
		} );
	}

	function changed() {
		updateButtons();
		renderViews();
	}

	function fullMessage( list ) {
		return i18n.full && i18n.full[ list ] ? i18n.full[ list ].replace( '%d', String( limit( list ) ) ) : '';
	}

	/**
	 * Keeps the changed list: in this browser for visitors, in the account for
	 * logged-in customers. Resolves with ok and, from the account, the saved list.
	 */
	function save( list, op, id ) {
		if ( ! config.loggedIn ) {
			return Promise.resolve( {
				ok: writeLocal(),
				list: null,
				message: i18n.storage || ''
			} );
		}
		return request( config.endpoint, 'POST', {
			list: list,
			op: op,
			product_id: String( id ),
			nonce: config.nonce || ''
		} ).then( function ( json ) {
			var data = json && json.data ? json.data : {};
			return {
				ok: !! ( json && json.success ),
				list: Array.isArray( data.list ) ? cleanIds( data.list, list ) : null,
				message: 'full' === data.code ? fullMessage( list ) : ( i18n.error || '' )
			};
		}, function () {
			return {
				ok: false,
				list: null,
				message: i18n.error || ''
			};
		} );
	}

	function toggle( list, id ) {
		var index = state[ list ].indexOf( id );
		var adding = -1 === index;
		var before = state[ list ].slice();
		if ( adding && state[ list ].length >= limit( list ) ) {
			announce( fullMessage( list ), list );
			return;
		}
		if ( adding ) {
			state[ list ].push( id );
		} else {
			state[ list ].splice( index, 1 );
		}
		save( list, adding ? 'add' : 'remove', id ).then( function ( result ) {
			// A failed change goes back to the account's list, or to the list before the change.
			state[ list ] = result.list || ( result.ok ? state[ list ] : before );
			announce( result.ok ? ( adding ? i18n.added[ list ] : i18n.removed[ list ] ) : result.message, list );
			changed();
		} );
	}

	// A browser list kept before logging in goes to the account; it is cleared once every list is saved there.
	function mergeLocal() {
		var local = readLocal();
		var merges = LISTS.filter( function ( list ) {
			return cleanIds( local[ list ], list ).length > 0;
		} ).map( function ( list ) {
			return request( config.endpoint, 'POST', {
				list: list,
				op: 'merge',
				ids: cleanIds( local[ list ], list ).join( ',' ),
				nonce: config.nonce || ''
			} ).then( function ( json ) {
				if ( json && json.success && json.data && Array.isArray( json.data.list ) ) {
					state[ list ] = cleanIds( json.data.list, list );
					return true;
				}
				return false;
			}, function () {
				return false;
			} );
		} );
		if ( ! merges.length ) {
			return;
		}
		Promise.all( merges ).then( function ( results ) {
			if ( results.every( Boolean ) ) {
				clearLocal();
			}
			changed();
		} );
	}

	function start() {
		var local;
		// An empty live region from the start, so the first message is read too.
		status = document.createElement( 'div' );
		status.className = 'arnsmesu-list-status';
		status.setAttribute( 'role', 'status' );
		document.body.appendChild( status );
		if ( config.loggedIn ) {
			LISTS.forEach( function ( list ) {
				state[ list ] = cleanIds( config.saved ? config.saved[ list ] : [], list );
			} );
			updateButtons();
			mergeLocal();
			return;
		}
		local = readLocal();
		LISTS.forEach( function ( list ) {
			state[ list ] = cleanIds( local[ list ], list );
		} );
		changed();
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '[data-arnsmesu-list-toggle], [data-arnsmesu-list-remove]' ) : null;
		var list;
		var id;
		if ( ! button ) {
			return;
		}
		list = button.getAttribute( 'data-arnsmesu-list-toggle' ) || button.getAttribute( 'data-arnsmesu-list-remove' );
		id = parseInt( button.getAttribute( 'data-product-id' ), 10 );
		if ( ! state[ list ] || ! ( id > 0 ) ) {
			return;
		}
		event.preventDefault();
		if ( button.hasAttribute( 'data-arnsmesu-list-remove' ) && -1 === state[ list ].indexOf( id ) ) {
			return;
		}
		toggle( list, id );
	} );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
