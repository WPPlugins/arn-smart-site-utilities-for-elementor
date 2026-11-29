/**
 * Menu & Orders (ARN Smart Site Utilities, VDX-F-080 f2a): Products → Menu orders
 * ([data-arnsmesu-dn-orders], ARNSMESU_Dining_Order_List). No library.
 *
 * - Refreshing: asks GET dining/orders every few seconds with the highest order ID it has
 *   looked at (since), adds the cards of new orders in order (oldest first) and drops the cards
 *   of orders that are no longer open. An open order it has not seen below since (paid after a
 *   newer one) is asked for again at once from just below it.
 * - "Turn on sound": a short tone for every refresh that brings a new order, made with WebAudio
 *   (no sound file); browsers play sound only after a press on the page.
 * - "Print receipt": the card alone in a hidden frame with dining-receipt.css, printed at
 *   80 mm.
 * - "Complete": POST dining/orders/<id>/complete; the card leaves the list.
 * - A REST nonce that has expired (a screen left open for a day) is renewed through WordPress's
 *   admin-ajax.php?action=rest-nonce and the request is sent again once.
 */
( function () {
	'use strict';

	function each( list, callback ) {
		Array.prototype.forEach.call( list, callback );
	}

	function screen( root ) {
		var base = root.getAttribute( 'data-rest' ) || '';
		var nonce = root.getAttribute( 'data-nonce' ) || '';
		var interval = ( parseInt( root.getAttribute( 'data-interval' ), 10 ) || 10 ) * 1000;
		var tickets = root.querySelector( '[data-arnsmesu-dn-tickets]' );
		var empty = root.querySelector( '[data-arnsmesu-dn-empty]' );
		var error = root.querySelector( '[data-arnsmesu-dn-error]' );
		var status = root.querySelector( '[data-arnsmesu-dn-status]' );
		var soundButton = root.querySelector( '[data-arnsmesu-dn-sound]' );
		var AudioContext = window.AudioContext || window.webkitAudioContext;
		var audio = null;
		var soundOn = false;
		var since = 0;
		var loaded = false;
		var other = {};
		var timer = 0;
		var printFrame = null;

		function text( name ) {
			return root.getAttribute( 'data-text-' + name ) || '';
		}

		function say( message ) {
			status.textContent = '';
			window.setTimeout( function () {
				status.textContent = message || '';
			}, 60 );
		}

		function showError( message ) {
			if ( error.textContent !== message ) {
				error.textContent = message;
			}
			error.hidden = '' === message;
		}

		/* Requests ------------------------------------------------------------------------- */

		function renewNonce() {
			return window.fetch( root.getAttribute( 'data-nonce-url' ), {
				credentials: 'same-origin'
			} ).then( function ( response ) {
				return response.ok ? response.text() : '';
			} ).then( function ( value ) {
				value = value.trim();
				if ( ! /^[a-f0-9]{10}$/.test( value ) ) {
					return false;
				}
				nonce = value;
				return true;
			} ).catch( function () {
				return false;
			} );
		}

		function request( method, url, renewed ) {
			return window.fetch( url, {
				method: method,
				credentials: 'same-origin',
				headers: {
					'X-WP-Nonce': nonce
				}
			} ).then( function ( response ) {
				return response.json().catch( function () {
					return {};
				} ).then( function ( data ) {
					data = data || {};
					if ( ! renewed && 403 === response.status && 'rest_cookie_invalid_nonce' === data.code ) {
						return renewNonce().then( function ( done ) {
							return done ? request( method, url, true ) : {
								ok: false,
								data: {
									message: text( 'session' )
								}
							};
						} );
					}
					return {
						ok: response.ok,
						data: data
					};
				} );
			} );
		}

		/* Sound ---------------------------------------------------------------------------- */

		function tone() {
			var start;
			if ( ! soundOn || ! audio ) {
				return;
			}
			start = audio.currentTime;
			[ 0, 0.3 ].forEach( function ( offset ) {
				var oscillator = audio.createOscillator();
				var gain = audio.createGain();
				oscillator.type = 'sine';
				oscillator.frequency.value = 880;
				gain.gain.setValueAtTime( 0.0001, start + offset );
				gain.gain.exponentialRampToValueAtTime( 0.4, start + offset + 0.02 );
				gain.gain.exponentialRampToValueAtTime( 0.0001, start + offset + 0.25 );
				oscillator.connect( gain );
				gain.connect( audio.destination );
				oscillator.start( start + offset );
				oscillator.stop( start + offset + 0.26 );
			} );
		}

		function toggleSound() {
			soundOn = ! soundOn;
			if ( soundOn ) {
				if ( ! audio ) {
					audio = new AudioContext();
				}
				audio.resume();
				tone();
			}
			soundButton.textContent = text( soundOn ? 'sound-off' : 'sound-on' );
		}

		/* Cards ------------------------------------------------------------------------------ */

		function cardOf( id ) {
			return tickets.querySelector( '[data-arnsmesu-dn-order="' + id + '"]' );
		}

		function idOf( card ) {
			return parseInt( card.getAttribute( 'data-arnsmesu-dn-order' ), 10 );
		}

		function insert( html ) {
			var template = document.createElement( 'template' );
			var card;
			var id;
			var next = null;
			template.innerHTML = html.trim();
			card = template.content.firstElementChild;
			if ( ! card ) {
				return;
			}
			id = idOf( card );
			each( tickets.children, function ( sibling ) {
				if ( ! next && idOf( sibling ) > id ) {
					next = sibling;
				}
			} );
			tickets.insertBefore( card, next );
		}

		function remove( card ) {
			var neighbour = card.nextElementSibling || card.previousElementSibling;
			var hadFocus = card.contains( document.activeElement );
			if ( ! card.parentNode ) {
				// A refresh dropped it while "Complete" was on its way.
				return;
			}
			card.parentNode.removeChild( card );
			if ( hadFocus ) {
				( neighbour ? neighbour.querySelector( '[data-arnsmesu-dn-complete]' ) : soundButton ).focus();
			}
		}

		function showEmpty() {
			empty.textContent = text( 'empty' );
			empty.hidden = 0 !== tickets.children.length;
		}

		/* Refreshing ------------------------------------------------------------------------- */

		function schedule( delay ) {
			window.clearTimeout( timer );
			timer = window.setTimeout( refresh, delay );
		}

		function update( data ) {
			var open = {};
			var fresh = [];
			var missing = [];
			var highest = since;
			( data.other || [] ).forEach( function ( id ) {
				other[ id ] = true;
			} );
			( data.orders || [] ).forEach( function ( order ) {
				if ( ! cardOf( order.id ) ) {
					insert( order.html );
					fresh.push( text( 'new' ).replace( '%s', order.number ) );
				}
			} );
			( data.open || [] ).forEach( function ( id ) {
				open[ id ] = true;
				highest = Math.max( highest, id );
				if ( ! cardOf( id ) && ! other[ id ] ) {
					missing.push( id );
				}
			} );
			each( tickets.querySelectorAll( '[data-arnsmesu-dn-order]' ), function ( card ) {
				if ( ! open[ idOf( card ) ] ) {
					remove( card );
				}
			} );
			showEmpty();
			if ( loaded && fresh.length ) {
				tone();
				say( fresh.join( ' ' ) );
			}
			loaded = true;
			if ( missing.length ) {
				since = Math.min.apply( null, missing ) - 1;
				schedule( 0 );
			} else {
				since = highest;
				schedule( interval );
			}
		}

		function refresh() {
			var url = base + ( -1 === base.indexOf( '?' ) ? '?' : '&' ) + 'since=' + since;
			request( 'GET', url, false ).then( function ( result ) {
				if ( ! result.ok ) {
					showError( result.data.message || text( 'offline' ) );
					schedule( interval );
					return;
				}
				showError( '' );
				update( result.data );
			} ).catch( function () {
				showError( text( 'offline' ) );
				schedule( interval );
			} );
		}

		/* Buttons -------------------------------------------------------------------------------- */

		function printCard( card ) {
			var frame = document.createElement( 'iframe' );
			if ( printFrame && printFrame.parentNode ) {
				printFrame.parentNode.removeChild( printFrame );
			}
			printFrame = frame;
			frame.className = 'arnsmesu-dn-print-frame';
			frame.setAttribute( 'aria-hidden', 'true' );
			frame.setAttribute( 'tabindex', '-1' );
			frame.addEventListener( 'load', function () {
				var page = frame.contentDocument;
				var style = page.createElement( 'link' );
				var heading = card.querySelector( '.arnsmesu-dn-ticket-title' );
				var printed = false;
				function go() {
					if ( printed ) {
						return;
					}
					printed = true;
					frame.contentWindow.focus();
					frame.contentWindow.print();
				}
				style.rel = 'stylesheet';
				style.href = root.getAttribute( 'data-receipt-css' );
				style.addEventListener( 'load', go );
				style.addEventListener( 'error', go );
				page.title = heading ? heading.textContent.trim() : '';
				page.head.appendChild( style );
				page.body.className = 'arnsmesu-dn-receipt';
				page.body.appendChild( page.importNode( card, true ) );
			} );
			frame.srcdoc = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body></body></html>';
			document.body.appendChild( frame );
		}

		function complete( button ) {
			var card = button.closest( '[data-arnsmesu-dn-order]' );
			button.disabled = true;
			request( 'POST', base + '/' + idOf( card ) + '/complete', false ).then( function ( result ) {
				if ( ! result.ok ) {
					button.disabled = false;
					button.focus();
					say( result.data.message || text( 'failed' ) );
					return;
				}
				remove( card );
				showEmpty();
				say( result.data.message );
			} ).catch( function () {
				button.disabled = false;
				say( text( 'failed' ) );
			} );
		}

		root.addEventListener( 'click', function ( event ) {
			var printButton = event.target.closest( '[data-arnsmesu-dn-print]' );
			var completeButton = event.target.closest( '[data-arnsmesu-dn-complete]' );
			if ( event.target.closest( '[data-arnsmesu-dn-sound]' ) ) {
				toggleSound();
			} else if ( printButton ) {
				printCard( printButton.closest( '[data-arnsmesu-dn-order]' ) );
			} else if ( completeButton ) {
				complete( completeButton );
			}
		} );

		if ( ! AudioContext ) {
			soundButton.hidden = true;
		}
		refresh();
	}

	each( document.querySelectorAll( '[data-arnsmesu-dn-orders]' ), screen );
}() );
