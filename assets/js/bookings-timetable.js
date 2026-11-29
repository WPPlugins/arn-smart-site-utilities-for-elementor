/**
 * Class timetable (.arnsmesu-timetable, templates/bookings/timetable.php,
 * ARNSMESU_Bookings_Timetable).
 *
 * - Week view: "This week" and "Next week" show one week at a time (aria-pressed);
 *   the class filter hides the sessions of the other classes, a day without any
 *   says so, and a week without any says the empty text (a status line).
 * - Where the stylesheet shows the day tabs (a narrow timetable), the days are tab
 *   panels: one day at a time; arrow keys, Home and End move between the tabs.
 * - A session is a button: Enter (or a click) opens the dialog with its facts and,
 *   while it can be booked online, "Book this class" to the booking page; Esc or
 *   Close closes the dialog and the focus goes back to the session.
 * - Once the page has loaded, the current spaces of the sessions shown come from
 *   GET arnsmesu/v1/bookings/timetable (never cached): a page cache does not keep
 *   old spaces; a session cancelled since is taken away, and one that has started
 *   leaves the today view.
 *
 * The route: window.arnsmesuTimetable (ARNSMESU_Bookings_Timetable::register_assets());
 * the widget's texts: the root's data-texts.
 */
( function () {
	'use strict';

	var config = window.arnsmesuTimetable || {};

	function fill( text, values ) {
		return String( text || '' ).replace( /\{(\w+)\}/g, function ( match, key ) {
			return Object.prototype.hasOwnProperty.call( values, key ) ? String( values[ key ] ) : match;
		} );
	}

	function each( list, callback ) {
		Array.prototype.forEach.call( list, callback );
	}

	function setup( root ) {
		if ( ! root || root.getAttribute( 'data-arnsmesu-ready' ) ) {
			return;
		}
		root.setAttribute( 'data-arnsmesu-ready', '1' );

		var texts = {};
		try {
			texts = JSON.parse( root.getAttribute( 'data-texts' ) || '{}' );
		} catch ( error ) {
			texts = {};
		}
		var today = 'today' === root.getAttribute( 'data-view' );
		var items = Array.prototype.slice.call( root.querySelectorAll( '[data-session]' ) );
		var weeks = Array.prototype.slice.call( root.querySelectorAll( '[data-week]' ) );
		var weekButtons = root.querySelectorAll( '[data-week-button]' );
		var filter = root.querySelector( '[data-filter="class"]' );
		var dialog = root.querySelector( '[data-dialog]' );
		var opener = null;

		function part( name ) {
			return dialog.querySelector( '[data-dialog-' + name + ']' );
		}

		/* Sessions --------------------------------------------------------------- */

		function seatsOf( item ) {
			return parseInt( item.getAttribute( 'data-seats' ), 10 ) || 0;
		}

		function stateText( state, seats ) {
			if ( 'past' === state ) {
				return texts.past;
			}
			if ( 'full' === state ) {
				return texts.full;
			}
			return fill( 1 === seats ? texts.spacesOne : texts.spaces, { n: seats } );
		}

		// The same text as ARNSMESU_Bookings_Timetable::screen_reader_text().
		function screenReaderText( item ) {
			var state = item.getAttribute( 'data-state' );
			var seats = seatsOf( item );
			var text = fill( item.getAttribute( 'data-sr-text' ), { n: seats } );
			return 'open' === state ? text : text + ' ' + stateText( state, seats );
		}

		function redraw( item ) {
			var state = item.getAttribute( 'data-state' );
			var chip = item.querySelector( '[data-chip]' );
			chip.textContent = stateText( state, seatsOf( item ) );
			chip.className = 'arnsmesu-timetable__chip is-' + state;
			item.querySelector( '[data-sr]' ).textContent = screenReaderText( item );
			item.classList.toggle( 'is-past', 'past' === state );
		}

		/* Filter and empty texts ------------------------------------------------- */

		function showEmpty( scope ) {
			var visible = 0;
			each( scope.querySelectorAll( '[data-day]' ), function ( day ) {
				var count = day.querySelectorAll( '[data-session]:not([hidden])' ).length;
				day.querySelector( '[data-none]' ).hidden = count > 0;
				visible += count;
			} );
			if ( today ) {
				visible = scope.querySelectorAll( '[data-session]:not([hidden])' ).length;
			}
			scope.querySelector( '[data-empty]' ).textContent = visible ? '' : texts.empty;
		}

		function applyFilter() {
			var service = filter ? filter.value : '';
			items.forEach( function ( item ) {
				var match = ! service || item.getAttribute( 'data-class' ) === service;
				item.hidden = ! match || item.hasAttribute( 'data-gone' );
			} );
			if ( today ) {
				showEmpty( root );
			} else {
				weeks.forEach( showEmpty );
			}
		}

		/* Weeks and day tabs ------------------------------------------------------ */

		function tabsShown( week ) {
			var tabs = week.querySelector( '[data-tabs]' );
			return !! tabs && 'none' !== window.getComputedStyle( tabs ).display;
		}

		// Days are tab panels only while their tabs show.
		function layout() {
			weeks.forEach( function ( week ) {
				var narrow = tabsShown( week );
				each( week.querySelectorAll( '[data-day]' ), function ( day ) {
					var tab = week.querySelector( '[data-tab="' + day.getAttribute( 'data-day' ) + '"]' );
					if ( narrow ) {
						day.setAttribute( 'role', 'tabpanel' );
						day.setAttribute( 'aria-labelledby', tab.id );
					} else {
						day.removeAttribute( 'role' );
						day.setAttribute( 'aria-labelledby', day.querySelector( 'h4' ).id );
					}
				} );
			} );
		}

		function selectDay( week, tab, focus ) {
			var date = tab.getAttribute( 'data-tab' );
			each( week.querySelectorAll( '[data-tab]' ), function ( other ) {
				var on = other === tab;
				other.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				other.tabIndex = on ? 0 : -1;
			} );
			each( week.querySelectorAll( '[data-day]' ), function ( day ) {
				day.classList.toggle( 'is-selected', day.getAttribute( 'data-day' ) === date );
			} );
			if ( focus ) {
				tab.focus();
			}
		}

		function showWeek( index ) {
			weeks.forEach( function ( week ) {
				week.hidden = String( index ) !== week.getAttribute( 'data-week' );
			} );
			each( weekButtons, function ( button ) {
				button.setAttribute( 'aria-pressed', String( index ) === button.getAttribute( 'data-week-button' ) ? 'true' : 'false' );
			} );
			layout();
		}

		weeks.forEach( function ( week ) {
			var tabs = Array.prototype.slice.call( week.querySelectorAll( '[data-tab]' ) );
			tabs.forEach( function ( tab, index ) {
				tab.addEventListener( 'click', function () {
					selectDay( week, tab, false );
				} );
				tab.addEventListener( 'keydown', function ( event ) {
					// The arrows follow the reading direction and wrap around.
					var forward = 'rtl' === window.getComputedStyle( week ).direction ? -1 : 1;
					var next;
					if ( 'ArrowRight' === event.key ) {
						next = index + forward;
					} else if ( 'ArrowLeft' === event.key ) {
						next = index - forward;
					} else if ( 'Home' === event.key ) {
						next = 0;
					} else if ( 'End' === event.key ) {
						next = tabs.length - 1;
					} else {
						return;
					}
					event.preventDefault();
					selectDay( week, tabs[ ( next + tabs.length ) % tabs.length ], true );
				} );
			} );
		} );

		each( weekButtons, function ( button ) {
			button.addEventListener( 'click', function () {
				showWeek( button.getAttribute( 'data-week-button' ) );
			} );
		} );
		if ( filter ) {
			filter.addEventListener( 'change', applyFilter );
		}

		/* Dialog ------------------------------------------------------------------- */

		function openDialog( item, button ) {
			var state = item.getAttribute( 'data-state' );
			var url = item.getAttribute( 'data-url' );
			var online = '1' === item.getAttribute( 'data-book' );
			// Without a booking page set in the widget there is nothing to link to.
			var bookable = online && !! url;
			var book = part( 'book' );
			if ( ! dialog.showModal ) {
				// No dialog element: the booking page itself.
				if ( bookable ) {
					window.location.assign( url );
				}
				return;
			}
			part( 'title' ).textContent = item.getAttribute( 'data-title' );
			part( 'when' ).textContent = item.getAttribute( 'data-when' );
			part( 'chip' ).textContent = stateText( state, seatsOf( item ) );
			part( 'chip' ).className = 'arnsmesu-timetable__chip is-' + state;
			part( 'pay' ).hidden = ! bookable || '1' !== item.getAttribute( 'data-pay' );
			// Not booked online although it has not started and has a space: notice or days ahead.
			part( 'closed' ).hidden = online || 'open' !== state;
			book.hidden = ! bookable;
			book.href = bookable ? url : '#';
			opener = button;
			dialog.showModal();
		}

		if ( dialog ) {
			items.forEach( function ( item ) {
				var button = item.querySelector( 'button' );
				button.addEventListener( 'click', function () {
					openDialog( item, button );
				} );
			} );
			part( 'close' ).addEventListener( 'click', function () {
				dialog.close();
			} );
			// A click on the backdrop (the dialog element itself, outside its body) closes it.
			dialog.addEventListener( 'click', function ( event ) {
				if ( event.target === dialog ) {
					dialog.close();
				}
			} );
			dialog.addEventListener( 'close', function () {
				if ( opener ) {
					opener.focus();
				}
				opener = null;
			} );
		}

		/* Current spaces ------------------------------------------------------------- */

		function update( data, asked ) {
			items.forEach( function ( item ) {
				var id = item.getAttribute( 'data-session' );
				if ( -1 === asked.indexOf( id ) ) {
					return;
				}
				var fresh = data.sessions ? data.sessions[ id ] : null;
				if ( ! fresh || ( today && 'past' === fresh.state ) ) {
					item.setAttribute( 'data-gone', '1' );
					return;
				}
				item.setAttribute( 'data-state', fresh.state );
				item.setAttribute( 'data-seats', String( fresh.seats ) );
				item.setAttribute( 'data-book', fresh.book ? '1' : '' );
				redraw( item );
			} );
			applyFilter();
		}

		function refresh() {
			var ids = items.map( function ( item ) {
				return item.getAttribute( 'data-session' );
			} );
			var size = parseInt( config.chunk, 10 ) || 100;
			if ( ! config.spaces || ! window.fetch ) {
				return;
			}
			for ( var start = 0; start < ids.length; start += size ) {
				( function ( asked ) {
					var address = config.spaces + ( -1 === config.spaces.indexOf( '?' ) ? '?' : '&' ) + 'sessions=' + encodeURIComponent( asked.join( ',' ) );
					window.fetch( address, {
						credentials: 'same-origin',
						headers: { Accept: 'application/json' },
					} ).then( function ( response ) {
						return response.ok ? response.json() : null;
					} ).then( function ( data ) {
						if ( data && data.ok ) {
							update( data, asked );
						}
					} ).catch( function () {} );
				}( ids.slice( start, start + size ) ) );
			}
		}

		layout();
		if ( window.ResizeObserver ) {
			new window.ResizeObserver( layout ).observe( root );
		} else {
			window.addEventListener( 'resize', layout );
		}
		refresh();
	}

	function setupAll( scope ) {
		each( ( scope || document ).querySelectorAll( '.arnsmesu-timetable' ), setup );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			setupAll();
		} );
	} else {
		setupAll();
	}

	// Widgets drawn later by the Elementor editor's preview (Elementor fires its init through jQuery).
	if ( window.jQuery ) {
		window.jQuery( window ).on( 'elementor/frontend/init', function () {
			window.elementorFrontend.hooks.addAction( 'frontend/element_ready/arnsmesu-booking-timetable.default', function ( $scope ) {
				setupAll( $scope[ 0 ] );
			} );
		} );
	}
}() );
