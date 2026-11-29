/**
 * Listings (ARN Smart Site Utilities, VDX-F-072 b): saved listings and the comparison, the
 * make and model selects and the clean address of the search form, the photo gallery of a
 * listing and the loan calculators. No library. Settings and texts come in
 * window.arnsmesuListings (ARNSMESU_Listings_Frontend::script_data()).
 *
 * Lists: a signed-in visitor's lists are kept on the site (REST POST lists, with the REST
 * nonce); a visitor without an account keeps them in localStorage (key config.storageKey; a
 * cookie of the same name when storage is not available) and they are merged into the
 * account after signing in. The comparison holds listings of one type, at most
 * config.compareMax. Saved listings and comparison blocks reload their content from REST
 * (GET lists, GET compare) when a list changes.
 */
( function () {
	'use strict';

	var config = window.arnsmesuListings || {};
	var text = config.text || {};
	var MAX_FAVORITES = 200;
	var COOKIE_DAYS = 180;
	var lists = { favorites: [], compare: [] };
	var compareType = '';
	var live = null;

	/* Messages ------------------------------------------------------------------------- */

	function announce( message ) {
		if ( ! message ) {
			return;
		}
		if ( ! live ) {
			live = document.createElement( 'div' );
			live.className = 'arnsmesu-lst-sr';
			live.setAttribute( 'role', 'status' );
			document.body.appendChild( live );
		}
		live.textContent = '';
		window.setTimeout( function () {
			live.textContent = message;
		}, 60 );
	}

	function format( template ) {
		var values = Array.prototype.slice.call( arguments, 1 );
		return String( template || '' ).replace( /%(\d)\$[sd]/g, function ( match, index ) {
			return String( values[ index - 1 ] );
		} );
	}

	/* Lists ------------------------------------------------------------------------------ */

	function ids( value ) {
		return Array.isArray( value ) ? value.map( Number ).filter( function ( id ) {
			return id > 0 && id % 1 === 0;
		} ) : [];
	}

	function readCookie() {
		var prefix = config.storageKey + '=';
		var found = document.cookie.split( '; ' ).filter( function ( part ) {
			return part.indexOf( prefix ) === 0;
		} )[ 0 ];
		return found ? decodeURIComponent( found.slice( prefix.length ) ) : null;
	}

	function writeCookie( value, days ) {
		document.cookie = config.storageKey + '=' + encodeURIComponent( value ) + '; max-age=' + ( days * 86400 ) + '; path=/; SameSite=Lax' + ( window.location.protocol === 'https:' ? '; Secure' : '' );
	}

	function readBrowser() {
		var raw;
		var data;
		try {
			raw = window.localStorage.getItem( config.storageKey );
		} catch ( error ) {
			raw = readCookie();
		}
		try {
			data = JSON.parse( raw || '{}' ) || {};
		} catch ( error ) {
			data = {};
		}
		return {
			favorites: ids( data.favorites ),
			compare: ids( data.compare ),
			type: typeof data.type === 'string' ? data.type : ''
		};
	}

	function writeBrowser() {
		var raw = JSON.stringify( { favorites: lists.favorites, compare: lists.compare, type: compareType } );
		try {
			window.localStorage.setItem( config.storageKey, raw );
		} catch ( error ) {
			writeCookie( raw, COOKIE_DAYS );
		}
	}

	function clearBrowser() {
		try {
			window.localStorage.removeItem( config.storageKey );
		} catch ( error ) {
			writeCookie( '', 0 );
		}
	}

	function restUrl( path, query ) {
		var url = String( config.rest || '' ) + path;
		return query ? url + ( url.indexOf( '?' ) > -1 ? '&' : '?' ) + query : url;
	}

	function request( method, path, query, body ) {
		var options = {
			method: method,
			credentials: 'same-origin',
			headers: { Accept: 'application/json' }
		};
		if ( config.nonce ) {
			options.headers[ 'X-WP-Nonce' ] = config.nonce;
		}
		if ( body ) {
			options.headers[ 'Content-Type' ] = 'application/json';
			options.body = JSON.stringify( body );
		}
		return window.fetch( restUrl( path, query ), options ).then( function ( response ) {
			return response.json().then( function ( data ) {
				if ( ! response.ok ) {
					throw data;
				}
				return data;
			} );
		} );
	}

	function setLists( data ) {
		lists.favorites = ids( data && data.favorites );
		lists.compare = ids( data && data.compare );
	}

	function sync() {
		document.querySelectorAll( '[data-arnsmesu-list]' ).forEach( function ( button ) {
			var list = lists[ button.getAttribute( 'data-arnsmesu-list' ) ] || [];
			button.setAttribute( 'aria-pressed', list.indexOf( Number( button.getAttribute( 'data-id' ) ) ) > -1 ? 'true' : 'false' );
		} );
	}

	// Reloads the saved listings and comparison blocks of a list from REST.
	function refresh( list ) {
		var selector = list === 'compare' ? '[data-arnsmesu-compare]' : '[data-arnsmesu-favorites]';
		document.querySelectorAll( selector ).forEach( function ( block ) {
			var target = block.querySelector( '[data-arnsmesu-target]' );
			var empty = block.querySelector( '[data-arnsmesu-empty]' );
			var chosen = list === 'compare' ? lists.compare : lists.favorites.slice().reverse();
			var done = function ( html ) {
				target.innerHTML = html;
				if ( empty ) {
					empty.hidden = html !== '';
				}
				sync();
			};
			if ( ! target ) {
				return;
			}
			if ( ! chosen.length ) {
				done( '' );
				return;
			}
			request( 'GET', list === 'compare' ? 'compare' : 'lists', 'ids=' + chosen.join( ',' ) ).then( function ( data ) {
				done( data && typeof data.html === 'string' ? data.html : '' );
			} ).catch( function () {
				announce( text.failed );
			} );
		} );
	}

	function message( list, added ) {
		if ( list === 'compare' ) {
			return added ? text.compared : text.uncompared;
		}
		return added ? text.saved : text.unsaved;
	}

	function toggle( button ) {
		var list = button.getAttribute( 'data-arnsmesu-list' ) === 'compare' ? 'compare' : 'favorites';
		var id = Number( button.getAttribute( 'data-id' ) );
		var type = button.getAttribute( 'data-type' ) || '';
		var added = lists[ list ].indexOf( id ) === -1;

		if ( ! config.loggedIn && list === 'favorites' && ! config.guests ) {
			window.location.href = config.loginUrl;
			return;
		}
		if ( config.loggedIn ) {
			button.setAttribute( 'aria-busy', 'true' );
			request( 'POST', 'lists', '', { op: added ? 'add' : 'remove', list: list, id: id } ).then( function ( data ) {
				setLists( data );
				sync();
				announce( message( list, added ) );
				refresh( list );
			} ).catch( function ( error ) {
				announce( error && error.message ? error.message : text.failed );
			} ).then( function () {
				button.removeAttribute( 'aria-busy' );
			} );
			return;
		}

		if ( ! added ) {
			lists[ list ] = lists[ list ].filter( function ( item ) {
				return item !== id;
			} );
		} else if ( list === 'compare' && lists.compare.length && compareType && compareType !== type ) {
			announce( text.compareType );
			return;
		} else if ( list === 'compare' && lists.compare.length >= ( config.compareMax || 4 ) ) {
			announce( text.compareFull );
			return;
		} else if ( list === 'favorites' && lists.favorites.length >= MAX_FAVORITES ) {
			announce( text.listFull );
			return;
		} else {
			lists[ list ].push( id );
		}
		if ( list === 'compare' ) {
			compareType = lists.compare.length ? ( compareType || type ) : '';
		}
		writeBrowser();
		sync();
		announce( message( list, added ) );
		refresh( list );
	}

	function startLists() {
		var stored = readBrowser();
		if ( ! config.loggedIn ) {
			lists.favorites = stored.favorites;
			lists.compare = stored.compare;
			compareType = stored.type;
			return;
		}
		setLists( config.lists );
		if ( stored.favorites.length || stored.compare.length ) {
			// Lists kept in the browser before signing in go to the account once.
			request( 'POST', 'lists', '', { op: 'merge', favorites: stored.favorites, compare: stored.compare } ).then( function ( data ) {
				setLists( data );
				clearBrowser();
				sync();
				refresh( 'favorites' );
				refresh( 'compare' );
			} ).catch( function () {} );
		}
	}

	/* Search form --------------------------------------------------------------------------- */

	function search( form ) {
		form.querySelectorAll( 'select[data-arnsmesu-parent]' ).forEach( function ( child ) {
			var parent = document.getElementById( child.getAttribute( 'data-arnsmesu-parent' ) );
			var tree = {};
			try {
				tree = JSON.parse( child.getAttribute( 'data-arnsmesu-tree' ) || '{}' ) || {};
			} catch ( error ) {
				tree = {};
			}
			if ( ! parent ) {
				return;
			}
			parent.addEventListener( 'change', function () {
				var models = tree[ parent.value ] || [];
				while ( child.options.length > 1 ) {
					child.remove( 1 );
				}
				models.forEach( function ( model ) {
					child.add( new Option( model[ 1 ], model[ 0 ] ) );
				} );
				child.value = '';
				child.disabled = ! models.length;
			} );
		} );
		// Only the fields in use go into the address.
		form.addEventListener( 'submit', function ( event ) {
			var params = new URLSearchParams();
			new FormData( form ).forEach( function ( value, name ) {
				if ( value !== '' ) {
					params.append( name, value );
				}
			} );
			event.preventDefault();
			window.location.href = form.action + ( params.toString() ? '?' + params.toString() : '' );
		} );
	}

	/* Gallery ---------------------------------------------------------------------------------- */

	function gallery( root ) {
		var main = root.querySelector( '.arnsmesu-lst-gallery__img' );
		var thumbs = Array.prototype.slice.call( root.querySelectorAll( '.arnsmesu-lst-gallery__thumb' ) );
		var status = root.querySelector( '[data-arnsmesu-gallery-status]' );
		var rtl = window.getComputedStyle( root ).direction === 'rtl';
		var index = 0;

		function show( next, focus ) {
			var thumb;
			index = ( next + thumbs.length ) % thumbs.length;
			thumb = thumbs[ index ];
			main.removeAttribute( 'srcset' );
			main.src = thumb.getAttribute( 'data-src' );
			if ( thumb.getAttribute( 'data-srcset' ) ) {
				main.srcset = thumb.getAttribute( 'data-srcset' );
				main.sizes = thumb.getAttribute( 'data-sizes' );
			}
			main.width = Number( thumb.getAttribute( 'data-width' ) ) || main.width;
			main.height = Number( thumb.getAttribute( 'data-height' ) ) || main.height;
			main.alt = thumb.getAttribute( 'data-alt' ) || '';
			thumbs.forEach( function ( item, position ) {
				if ( position === index ) {
					item.setAttribute( 'aria-current', 'true' );
				} else {
					item.removeAttribute( 'aria-current' );
				}
			} );
			if ( status ) {
				status.textContent = format( text.photo, index + 1, thumbs.length );
			}
			if ( focus ) {
				thumb.focus();
			}
		}

		if ( ! main || thumbs.length < 2 ) {
			return;
		}
		thumbs.forEach( function ( thumb, position ) {
			thumb.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				show( position, false );
			} );
			thumb.addEventListener( 'keydown', function ( event ) {
				var forward = rtl ? 'ArrowLeft' : 'ArrowRight';
				var back = rtl ? 'ArrowRight' : 'ArrowLeft';
				var targets = { Home: 0, End: thumbs.length - 1 };
				targets[ forward ] = position + 1;
				targets[ back ] = position - 1;
				if ( targets[ event.key ] === undefined ) {
					return;
				}
				event.preventDefault();
				show( targets[ event.key ], true );
			} );
		} );
		root.querySelectorAll( '[data-arnsmesu-step]' ).forEach( function ( button ) {
			button.hidden = false;
			button.addEventListener( 'click', function () {
				show( index + Number( button.getAttribute( 'data-arnsmesu-step' ) ), false );
			} );
		} );
	}

	/* Calculators -------------------------------------------------------------------------------- */

	function calculator( form ) {
		var output = form.querySelector( '[data-arnsmesu-result]' );
		var perYear = form.getAttribute( 'data-arnsmesu-calc' ) === 'mortgage' ? 12 : 1;

		function number( name ) {
			var field = form.elements[ name ];
			return field && field.value !== '' ? parseFloat( String( field.value ).replace( ',', '.' ) ) : NaN;
		}

		function money( amount ) {
			try {
				return new Intl.NumberFormat( document.documentElement.lang || undefined, {
					style: 'currency',
					currency: form.getAttribute( 'data-currency' ) || 'USD'
				} ).format( amount );
			} catch ( error ) {
				return amount.toFixed( 2 );
			}
		}

		function run() {
			var price = number( 'price' );
			var down = number( 'down' ) || 0;
			var rate = number( 'rate' );
			var months = Math.round( number( 'term' ) * perYear );
			var principal = price - down;
			var monthly;
			var list;
			if ( ! ( price > 0 ) || down < 0 || ! ( principal > 0 ) || ! ( rate >= 0 ) || ! ( months > 0 ) ) {
				output.textContent = text.invalid || '';
				return;
			}
			rate = rate / 100 / 12;
			monthly = rate > 0 ? principal * rate / ( 1 - Math.pow( 1 + rate, -months ) ) : principal / months;
			list = document.createElement( 'dl' );
			list.className = 'arnsmesu-lst-calc__list';
			[ [ text.monthly, monthly ], [ text.interest, monthly * months - principal ], [ text.total, monthly * months + down ] ].forEach( function ( row ) {
				var term = document.createElement( 'dt' );
				var value = document.createElement( 'dd' );
				term.textContent = row[ 0 ];
				value.textContent = money( row[ 1 ] );
				list.appendChild( term );
				list.appendChild( value );
			} );
			output.textContent = '';
			output.appendChild( list );
		}

		if ( ! output ) {
			return;
		}
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			run();
		} );
		form.addEventListener( 'change', run );
	}

	/* Start ------------------------------------------------------------------------------------- */

	function bind( scope ) {
		scope.querySelectorAll( 'form[data-arnsmesu-search]:not([data-arnsmesu-bound])' ).forEach( function ( form ) {
			form.setAttribute( 'data-arnsmesu-bound', '1' );
			search( form );
		} );
		scope.querySelectorAll( '[data-arnsmesu-gallery]:not([data-arnsmesu-bound])' ).forEach( function ( root ) {
			root.setAttribute( 'data-arnsmesu-bound', '1' );
			gallery( root );
		} );
		scope.querySelectorAll( 'form[data-arnsmesu-calc]:not([data-arnsmesu-bound])' ).forEach( function ( form ) {
			form.setAttribute( 'data-arnsmesu-bound', '1' );
			calculator( form );
		} );
		sync();
	}

	function start() {
		startLists();
		document.addEventListener( 'click', function ( event ) {
			var button = event.target.closest ? event.target.closest( '[data-arnsmesu-list]' ) : null;
			if ( button ) {
				event.preventDefault();
				toggle( button );
			}
		} );
		bind( document );
		if ( ! config.loggedIn ) {
			refresh( 'favorites' );
			refresh( 'compare' );
		}
		window.addEventListener( 'elementor/frontend/init', function () {
			if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
				window.elementorFrontend.hooks.addAction( 'frontend/element_ready/global', function ( scope ) {
					bind( scope && scope[ 0 ] ? scope[ 0 ] : document );
				} );
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
