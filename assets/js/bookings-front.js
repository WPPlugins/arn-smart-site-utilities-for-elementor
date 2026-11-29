/**
 * Appointment booking form (.arnsmesu-booking, templates/bookings/booking-form.php):
 * the service, then the free days and times from the REST route
 * arnsmesu/v1/bookings/slots, the visitor's details, and the booking through
 * arnsmesu/v1/bookings/book (ARNSMESU_Bookings_Rest).
 *
 * - A step shows once the step before it is answered; days and times are radio
 *   buttons (arrow keys move between them), and the status line (aria-live)
 *   says what was found.
 * - Free times load when a service is chosen, or when the form first comes into
 *   view for a form with one service; the server sends two weeks at a time.
 *   Dates without a free time offer a jump to the first day that has one (the
 *   server's "next"); the first of its days then gets the focus. The server
 *   looks a few months ahead at most: when that finds none, the button says so
 *   and looks on from the day after ("searched"), keeping the focus while none
 *   turns up; at the last bookable day the status line says there is none.
 * - The month view (data-calendar, the widget's "Month calendar") shows the
 *   dates as a month grid instead: one request of free times per month (its
 *   first to its last day), the days with free times marked and named with
 *   their count, the others aria-disabled. The grid has one tab stop; arrow
 *   keys move by a day or a week (left and right follow the reading
 *   direction), Home and End to the ends of the week, Page Up and Page Down to
 *   the same day of the month before or after (loading it), Enter, Space or a
 *   click chooses a free day (aria-selected), and its times show as in the
 *   list. The previous and next month buttons are aria-disabled where the
 *   server has no dates. The jump to the first free day opens its month.
 * - A day's times are grouped by the part of the day (morning before 12:00,
 *   afternoon before 17:00, evening), each group named, when they fall in more
 *   than one part; the radio buttons stay one group for the arrow keys.
 * - The time from the moment the form was shown to the click goes with the
 *   booking ("elapsed", seconds): the server's shortest fill time.
 * - A wrong field gets its message in the line under it (aria-describedby),
 *   aria-invalid, and the first one gets the focus. A time taken meanwhile
 *   reloads the free times.
 * - A booking that needs a payment opens the checkout; a confirmed one replaces
 *   the form with its confirmation (focused).
 * - A link that names the form's service and a start (?arnvx_service=&arnvx_start=,
 *   ARNSMESU_Bookings_Front::ARG_SERVICE and ARG_START; the class timetable's
 *   "Book this class") chooses that day and time once the free times are in,
 *   when they offer it; only for a form of that one service.
 * - A group service (data-capacity) asks how many people come, at most its
 *   capacity and the seats left of the chosen time; they go with the booking.
 * - A tour and its departures (data-kind="tour") are a booking: in a list of
 *   both kinds the texts of the chosen service's kind show (data-wording), the
 *   button takes the tour's default text (data-tour-label) and the confirmation's
 *   link says "booking".
 *
 * Addresses, the signed-in visitor's nonce and texts: window.arnsmesuBooking
 * (ARNSMESU_Bookings_Front::register_assets()).
 */
( function () {
	'use strict';

	var config = window.arnsmesuBooking || {};
	var texts = config.texts || {};
	var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

	function format( text, values ) {
		var index = 0;
		return String( text || '' ).replace( /%(?:(\d)\$)?[sd]/g, function ( match, position ) {
			var value = position ? values[ position - 1 ] : values[ index++ ];
			return undefined === value ? '' : String( value );
		} );
	}

	function withQuery( address, params ) {
		var query = Object.keys( params ).map( function ( key ) {
			return encodeURIComponent( key ) + '=' + encodeURIComponent( params[ key ] );
		} ).join( '&' );
		return address + ( -1 === address.indexOf( '?' ) ? '?' : '&' ) + query;
	}

	function send( address, body ) {
		var headers = { Accept: 'application/json' };
		if ( body ) {
			headers[ 'Content-Type' ] = 'application/json';
		}
		if ( config.nonce ) {
			headers[ 'X-WP-Nonce' ] = config.nonce;
		}
		return window.fetch( address, {
			method: body ? 'POST' : 'GET',
			credentials: 'same-origin',
			headers: headers,
			body: body ? JSON.stringify( body ) : undefined,
		} ).then( function ( response ) {
			return response.json().then( function ( data ) {
				data = data || {};
				data.httpStatus = response.status;
				return data;
			} );
		} );
	}

	// The start a link names for a form of one service (its hidden service input): '' for none.
	function linkedStart( serviceInput ) {
		var query = window.URLSearchParams ? new window.URLSearchParams( window.location.search ) : null;
		var start = query ? String( query.get( 'arnvx_start' ) || '' ) : '';
		if ( ! /^\d+$/.test( start ) || 'SELECT' === serviceInput.tagName || query.get( 'arnvx_service' ) !== serviceInput.value ) {
			return '';
		}
		return start;
	}

	function makeChoice( name, value, label, extra ) {
		var id = name + '-' + value;
		var wrap = document.createElement( 'span' );
		var input = document.createElement( 'input' );
		var text = document.createElement( 'label' );
		wrap.className = 'arnsmesu-booking__choice';
		input.type = 'radio';
		input.name = name;
		input.id = id;
		input.value = value;
		text.htmlFor = id;
		text.textContent = label;
		if ( extra ) {
			var small = document.createElement( 'small' );
			small.textContent = extra;
			text.appendChild( small );
		}
		wrap.appendChild( input );
		wrap.appendChild( text );
		return wrap;
	}

	// Dates are local calendar dates (Y-m-d); they are counted on UTC days, so no clock change moves them.
	function toDay( date ) {
		var parts = date.split( '-' );
		return new Date( Date.UTC( +parts[ 0 ], +parts[ 1 ] - 1, +parts[ 2 ] ) );
	}

	function addDays( date, count ) {
		var day = toDay( date );
		day.setUTCDate( day.getUTCDate() + count );
		return day.toISOString().slice( 0, 10 );
	}

	// The first day of the month a date falls in, some months later.
	function monthOf( date, months ) {
		var day = toDay( date.slice( 0, 7 ) + '-01' );
		day.setUTCMonth( day.getUTCMonth() + ( months || 0 ) );
		return day.toISOString().slice( 0, 10 );
	}

	// Today on the visitor's clock; the server's days are those of its own time zone.
	function today() {
		var now = new Date();
		return new Date( Date.UTC( now.getFullYear(), now.getMonth(), now.getDate() ) ).toISOString().slice( 0, 10 );
	}

	// A date in the page's language: the whole day (weekday, day, month, year) or its month and year.
	function dateText( date, monthOnly ) {
		var parts = monthOnly ? { timeZone: 'UTC', month: 'long', year: 'numeric' } : { timeZone: 'UTC', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' };
		try {
			return toDay( date ).toLocaleDateString( document.documentElement.lang || undefined, parts );
		} catch ( error ) {
			return monthOnly ? date.slice( 0, 7 ) : date;
		}
	}

	function setup( root ) {
		if ( ! root || root.getAttribute( 'data-arnsmesu-ready' ) || ! window.fetch ) {
			return;
		}
		root.setAttribute( 'data-arnsmesu-ready', '1' );

		var form = root.querySelector( 'form' );
		var serviceInput = form.querySelector( '[data-service]' );
		var steps = {};
		Array.prototype.forEach.call( form.querySelectorAll( '[data-step]' ), function ( step ) {
			steps[ step.getAttribute( 'data-step' ) ] = step;
		} );
		// The list of days and its pages, or the month view's grid and its buttons (one or the other is drawn).
		var days = form.querySelector( '[data-days]' );
		var earlier = form.querySelector( '[data-earlier]' );
		var later = form.querySelector( '[data-later]' );
		var calendar = form.querySelector( '[data-calendar]' );
		var monthTitle = form.querySelector( '[data-month-title]' );
		var previousMonth = form.querySelector( '[data-month-previous]' );
		var nextMonth = form.querySelector( '[data-month-next]' );
		var times = form.querySelector( '[data-times]' );
		var first = form.querySelector( '[data-first]' );
		var status = form.querySelector( '[data-status]' );
		var submit = form.querySelector( '[type="submit"]' );
		var submitLabel = submit.textContent;
		var tourLabel = submit.getAttribute( 'data-tour-label' ) || '';
		// Drawn only while a service is a group service.
		var seatsField = form.querySelector( '[data-field="seats"]' );
		var shownAt = Date.now();
		var current = null;
		var shown = [];
		var start = '';
		var loading = 0;
		// The first day of the month the month view shows (Y-m-d).
		var month = '';
		var linked = linkedStart( serviceInput );

		function say( message ) {
			status.textContent = message || '';
		}

		function show( name, visible ) {
			steps[ name ].hidden = ! visible;
		}

		function chosenService() {
			return serviceInput.options ? serviceInput.options[ serviceInput.selectedIndex ] : serviceInput;
		}

		function isTour() {
			var source = chosenService();
			return !! source && 'tour' === source.getAttribute( 'data-kind' );
		}

		// A list of both kinds: the texts and the button of the chosen service's kind.
		function showWording() {
			var kind = isTour() ? 'tour' : 'appointment';
			Array.prototype.forEach.call( root.querySelectorAll( '[data-wording]' ), function ( text ) {
				text.hidden = kind !== text.getAttribute( 'data-wording' );
			} );
			submit.textContent = tourLabel && isTour() ? tourLabel : submitLabel;
		}

		// The people of a group service: from 1 to its capacity.
		function fillSeats() {
			if ( ! seatsField ) {
				return;
			}
			var source = chosenService();
			var capacity = Number( ( source && source.getAttribute( 'data-capacity' ) ) || 0 );
			seatsField.hidden = capacity < 2;
			form.elements.seats.max = capacity;
			form.elements.seats.value = 1;
		}

		function seating() {
			return !! seatsField && ! seatsField.hidden;
		}

		function resetFrom( stepName ) {
			start = '';
			if ( 'date' === stepName ) {
				if ( days ) {
					days.textContent = '';
					earlier.hidden = true;
					later.hidden = true;
				}
				first.hidden = true;
			}
			times.textContent = '';
			show( 'time', false );
			show( 'details', false );
		}

		// The part of the day of a local time ("HH:MM"): the key of its name in texts.parts.
		function partOf( time ) {
			var hour = parseInt( time, 10 );
			if ( hour < 12 ) {
				return 'morning';
			}
			return hour < 17 ? 'afternoon' : 'evening';
		}

		function showTimes( day ) {
			times.textContent = '';
			var parts = {};
			var order = [];
			day.slots.forEach( function ( slot ) {
				var part = partOf( slot.time );
				if ( ! parts[ part ] ) {
					parts[ part ] = [];
					order.push( part );
				}
				parts[ part ].push( slot );
			} );
			order.forEach( function ( part ) {
				var list = document.createElement( 'div' );
				list.className = 'arnsmesu-booking__choices arnsmesu-booking__choices--times';
				if ( order.length > 1 ) {
					var group = document.createElement( 'div' );
					var title = document.createElement( 'p' );
					group.className = 'arnsmesu-booking__part';
					group.setAttribute( 'role', 'group' );
					title.className = 'arnsmesu-booking__part-title';
					title.id = root.id + '-part-' + part;
					title.textContent = texts.parts[ part ];
					group.setAttribute( 'aria-labelledby', title.id );
					group.appendChild( title );
					group.appendChild( list );
					times.appendChild( group );
				} else {
					times.appendChild( list );
				}
				parts[ part ].forEach( function ( slot ) {
					var extra = current && current.group && slot.seats ? format( texts.seats, [ slot.seats ] ) : '';
					list.appendChild( makeChoice( root.id + '-time', slot.start, slot.label, extra ) );
				} );
			} );
			shown = day.slots;
			start = '';
			show( 'time', true );
			show( 'details', false );
			say( format( texts.day, [ day.slots.length, day.label ] ) );
		}

		/* The month view ------------------------------------------------------------- */

		function cells() {
			return Array.prototype.slice.call( calendar.querySelectorAll( 'td[data-date]' ) );
		}

		function cellOf( date ) {
			return calendar.querySelector( 'td[data-date="' + date + '"]' );
		}

		// The grid's one tab stop: the day wanted, else the chosen day, else the first free one, else the first day.
		function stopAt( date ) {
			var list = cells();
			var stop = ( date && cellOf( date ) ) || calendar.querySelector( 'td[aria-selected="true"]' ) || calendar.querySelector( 'td.is-free' ) || list[ 0 ];
			list.forEach( function ( cell ) {
				cell.tabIndex = cell === stop ? 0 : -1;
			} );
			return stop;
		}

		// The days of the month shown, each unavailable until the free times are in.
		function drawMonth() {
			var body = calendar.tBodies[ 0 ];
			var row = document.createElement( 'tr' );
			var blank = ( toDay( month ).getUTCDay() - Number( calendar.getAttribute( 'data-week-start' ) || 0 ) + 7 ) % 7;
			var end = monthOf( month, 1 );
			body.textContent = '';
			monthTitle.textContent = dateText( month, true );
			for ( var i = 0; i < blank; i++ ) {
				row.appendChild( blankCell() );
			}
			for ( var date = month; date < end; date = addDays( date, 1 ) ) {
				if ( 7 === row.children.length ) {
					body.appendChild( row );
					row = document.createElement( 'tr' );
				}
				var cell = document.createElement( 'td' );
				var number = document.createElement( 'span' );
				var label = document.createElement( 'span' );
				cell.className = 'arnsmesu-booking__day';
				cell.setAttribute( 'data-date', date );
				cell.setAttribute( 'aria-selected', 'false' );
				cell.setAttribute( 'aria-disabled', 'true' );
				number.setAttribute( 'aria-hidden', 'true' );
				number.textContent = String( +date.slice( 8 ) );
				label.className = 'arnsmesu-booking__sr';
				label.textContent = dateText( date );
				cell.appendChild( number );
				cell.appendChild( label );
				row.appendChild( cell );
			}
			while ( row.children.length < 7 ) {
				row.appendChild( blankCell() );
			}
			body.appendChild( row );
			stopAt( '' );
		}

		// A cell of the grid before the month's first day or after its last.
		function blankCell() {
			var cell = document.createElement( 'td' );
			cell.className = 'arnsmesu-booking__blank';
			return cell;
		}

		// The free days of the month: marked and named with their count of free times; the buttons go where the server has dates.
		function markMonth( data ) {
			var counts = {};
			data.days.forEach( function ( day ) {
				counts[ day.date ] = day.slots.length;
			} );
			cells().forEach( function ( cell ) {
				var date = cell.getAttribute( 'data-date' );
				var count = counts[ date ] || 0;
				cell.classList.toggle( 'is-free', count > 0 );
				cell.setAttribute( 'aria-disabled', count ? 'false' : 'true' );
				cell.lastChild.textContent = count ? format( texts.monthDay, [ dateText( date ), count ] ) : dateText( date );
			} );
			previousMonth.setAttribute( 'aria-disabled', data.earlier ? 'false' : 'true' );
			nextMonth.setAttribute( 'aria-disabled', data.later ? 'false' : 'true' );
			var active = document.activeElement;
			stopAt( active && calendar.contains( active ) ? active.getAttribute( 'data-date' ) : '' );
		}

		// Chooses a free day of the month shown; its times show as in the list.
		function pick( date ) {
			var cell = cellOf( date );
			if ( ! cell || 'true' === cell.getAttribute( 'aria-disabled' ) ) {
				return;
			}
			cells().forEach( function ( other ) {
				other.setAttribute( 'aria-selected', other === cell ? 'true' : 'false' );
			} );
			stopAt( date );
			current.days.forEach( function ( day ) {
				if ( day.date === date ) {
					showTimes( day );
				}
			} );
		}

		// Moves the focus to a day, loading its month first when it is the one before or after and the server has dates there.
		function goTo( date ) {
			var other = monthOf( date );
			if ( other !== month ) {
				if ( 'true' === ( other < month ? previousMonth : nextMonth ).getAttribute( 'aria-disabled' ) ) {
					return;
				}
				load( other );
			}
			stopAt( date ).focus();
		}

		// A key on a day of the grid; true when the key was the grid's.
		function move( cell, key ) {
			var date = cell.getAttribute( 'data-date' );
			var step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[ key ];
			if ( step ) {
				if ( 1 === Math.abs( step ) && 'rtl' === window.getComputedStyle( calendar ).direction ) {
					step = -step;
				}
				goTo( addDays( date, step ) );
			} else if ( 'Home' === key || 'End' === key ) {
				var week = cell.parentNode.querySelectorAll( 'td[data-date]' );
				goTo( week[ 'Home' === key ? 0 : week.length - 1 ].getAttribute( 'data-date' ) );
			} else if ( 'PageUp' === key || 'PageDown' === key ) {
				// The same day of the month before or after, or that month's last day.
				var other = monthOf( date, 'PageUp' === key ? -1 : 1 );
				var last = addDays( monthOf( other, 1 ), -1 );
				var target = other.slice( 0, 8 ) + date.slice( 8 );
				goTo( target > last ? last : target );
			} else if ( 'Enter' === key || ' ' === key ) {
				pick( date );
			} else {
				return false;
			}
			return true;
		}

		/* Free times ------------------------------------------------------------------ */

		// focusDay: move the focus to the first day once they are in, else back to the jump while it shows (it hides while loading).
		function load( from, focusDay ) {
			if ( ! serviceInput.value ) {
				return;
			}
			var ticket = ++loading;
			var dates = calendar || days;
			resetFrom( 'date' );
			show( 'date', true );
			dates.setAttribute( 'aria-busy', 'true' );
			say( texts.loading );
			var params = { service: serviceInput.value };
			if ( calendar ) {
				// One request per month: its first day to its last (at most 31 days, the route's limit).
				month = monthOf( from || today() );
				params.from = month;
				params.to = addDays( monthOf( month, 1 ), -1 );
				drawMonth();
			} else if ( from ) {
				params.from = from;
			}
			send( withQuery( config.slots, params ) ).then( function ( data ) {
				if ( ticket !== loading ) {
					return;
				}
				dates.removeAttribute( 'aria-busy' );
				if ( ! data.ok ) {
					say( data.message || texts.failed );
					return;
				}
				// A month that has passed where the service is (a visitor's clock behind its time zone): the month of its today.
				if ( calendar && params.to < data.from ) {
					load( data.from, focusDay );
					return;
				}
				current = data;
				current.group = data.days.some( function ( day ) {
					return day.slots.some( function ( slot ) {
						return slot.seats > 1;
					} );
				} );
				if ( calendar ) {
					markMonth( data );
				} else {
					data.days.forEach( function ( day ) {
						days.appendChild( makeChoice( root.id + '-day', day.date, day.label ) );
					} );
					earlier.hidden = ! data.earlier;
					later.hidden = ! data.later;
				}
				// The jump goes to the first free day, or past the days the server looked at without finding one.
				var further = data.searched && data.searched.after ? data.searched : null;
				if ( data.next ) {
					first.textContent = format( texts.first, [ data.next.label ] );
					first.setAttribute( 'data-date', data.next.date );
				} else if ( further ) {
					first.textContent = format( texts.further, [ further.label ] );
					first.setAttribute( 'data-date', further.after );
				}
				first.hidden = ! data.next && ! further;
				var firstDay = calendar ? calendar.querySelector( 'td.is-free' ) : days.querySelector( 'input' );
				if ( focusDay && firstDay ) {
					if ( calendar ) {
						stopAt( firstDay.getAttribute( 'data-date' ) );
					}
					firstDay.focus();
				} else if ( focusDay && ! first.hidden ) {
					first.focus();
				}
				var count = data.days.reduce( function ( sum, day ) {
					return sum + day.slots.length;
				}, 0 );
				if ( count ) {
					say( format( texts.found, [ count ] ) );
				} else if ( data.searched && ! further ) {
					say( format( texts.noneLast, [ data.searched.label ] ) );
				} else {
					say( texts.none );
				}
				if ( linked ) {
					chooseLinked( linked );
					linked = '';
				}
			} ).catch( function () {
				if ( ticket === loading ) {
					dates.removeAttribute( 'aria-busy' );
					say( texts.failed );
				}
			} );
		}

		// Chooses the linked day and time as a visitor would (the same change handlers run).
		function chooseLinked( wanted ) {
			current.days.forEach( function ( day ) {
				var offered = day.slots.some( function ( slot ) {
					return String( slot.start ) === wanted;
				} );
				if ( ! offered ) {
					return;
				}
				if ( calendar ) {
					pick( day.date );
				} else {
					var dayInput = days.querySelector( 'input[value="' + day.date + '"]' );
					dayInput.checked = true;
					dayInput.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
				}
				var timeInput = times.querySelector( 'input[value="' + wanted + '"]' );
				timeInput.checked = true;
				timeInput.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
			} );
		}

		function fieldOf( name ) {
			return form.querySelector( '[data-field="' + name + '"]' );
		}

		function setError( name, message ) {
			var field = fieldOf( name );
			if ( ! field ) {
				return false;
			}
			var line = field.querySelector( '.arnsmesu-booking__error' );
			var control = field.querySelector( 'input' );
			line.textContent = message || '';
			line.hidden = ! message;
			field.classList.toggle( 'is-error', !! message );
			if ( message ) {
				control.setAttribute( 'aria-invalid', 'true' );
			} else {
				control.removeAttribute( 'aria-invalid' );
			}
			return !! message;
		}

		function value( name ) {
			var control = form.elements[ name ];
			return control ? String( control.value || '' ).trim() : '';
		}

		function check() {
			var errors = {};
			errors.name = value( 'name' ) ? '' : texts.required;
			errors.email = ! value( 'email' ) ? texts.required : ( EMAIL.test( value( 'email' ) ) ? '' : texts.email );
			errors.phone = '';
			errors.seats = seating() && ! value( 'seats' ) ? texts.required : '';
			errors.consent = form.elements.consent.checked ? '' : texts.consent;
			return errors;
		}

		function markErrors( errors ) {
			var first = null;
			Object.keys( errors ).forEach( function ( name ) {
				if ( setError( name, errors[ name ] ) && ! first ) {
					first = fieldOf( name ).querySelector( 'input' );
				}
			} );
			if ( errors.start ) {
				say( errors.start );
			}
			if ( first ) {
				first.focus();
			}
			return !! first || !! errors.start;
		}

		function finish( data ) {
			var done = root.querySelector( '[data-done]' );
			var link = done.querySelector( '[data-done-link]' );
			var address = data.checkout_url || data.manage_url || '';
			done.querySelector( '[data-done-title]' ).textContent = data.when || '';
			done.querySelector( '[data-done-text]' ).textContent = data.message || '';
			link.hidden = ! address;
			if ( address ) {
				link.href = address;
				link.textContent = data.checkout_url ? texts.pay : ( isTour() ? texts.tourLink : texts.manage );
			}
			form.hidden = true;
			done.hidden = false;
			done.focus();
			if ( data.checkout_url ) {
				window.location.assign( data.checkout_url );
			}
		}

		function book( event ) {
			event.preventDefault();
			if ( ! start ) {
				say( texts.time );
				return;
			}
			if ( markErrors( check() ) ) {
				say( texts.invalid );
				return;
			}
			submit.disabled = true;
			say( texts.sending );
			var trap = form.querySelector( '.arnsmesu-booking__trap input' );
			var body = {
				service: serviceInput.value,
				start: start,
				seats: seating() ? value( 'seats' ) : '',
				name: value( 'name' ),
				email: value( 'email' ),
				phone: value( 'phone' ),
				consent: form.elements.consent.checked ? '1' : '',
				elapsed: Math.round( ( Date.now() - shownAt ) / 1000 ),
			};
			body[ trap.name ] = trap.value;
			send( config.book, body ).then( function ( data ) {
				submit.disabled = false;
				if ( data.ok ) {
					finish( data );
					return;
				}
				say( data.message || texts.failed );
				if ( data.errors ) {
					markErrors( data.errors );
				}
				if ( 'taken' === data.code ) {
					load( current ? current.from : '' );
				}
			} ).catch( function () {
				submit.disabled = false;
				say( texts.failed );
			} );
		}

		fillSeats();
		showWording();
		if ( 'SELECT' === serviceInput.tagName ) {
			serviceInput.addEventListener( 'change', function () {
				fillSeats();
				showWording();
				if ( serviceInput.value ) {
					load( '' );
				} else {
					resetFrom( 'date' );
					show( 'date', false );
					say( '' );
				}
			} );
		} else if ( 'IntersectionObserver' in window ) {
			var observer = new window.IntersectionObserver( function ( entries ) {
				if ( entries[ 0 ].isIntersecting ) {
					observer.disconnect();
					load( '' );
				}
			} );
			observer.observe( root );
		} else {
			load( '' );
		}

		first.addEventListener( 'click', function () {
			load( first.getAttribute( 'data-date' ), true );
		} );
		if ( calendar ) {
			previousMonth.addEventListener( 'click', function () {
				if ( 'true' !== previousMonth.getAttribute( 'aria-disabled' ) ) {
					load( monthOf( month, -1 ) );
				}
			} );
			nextMonth.addEventListener( 'click', function () {
				if ( 'true' !== nextMonth.getAttribute( 'aria-disabled' ) ) {
					load( monthOf( month, 1 ) );
				}
			} );
			calendar.addEventListener( 'click', function ( event ) {
				var cell = event.target.closest( 'td[data-date]' );
				if ( cell ) {
					stopAt( cell.getAttribute( 'data-date' ) ).focus();
					pick( cell.getAttribute( 'data-date' ) );
				}
			} );
			calendar.addEventListener( 'keydown', function ( event ) {
				var cell = event.target.closest( 'td[data-date]' );
				if ( cell && move( cell, event.key ) ) {
					event.preventDefault();
				}
			} );
		} else {
			earlier.addEventListener( 'click', function () {
				load( current ? current.earlier : '' );
			} );
			later.addEventListener( 'click', function () {
				load( current ? current.later : '' );
			} );
			days.addEventListener( 'change', function ( event ) {
				var date = event.target.value;
				current.days.forEach( function ( day ) {
					if ( day.date === date ) {
						showTimes( day );
					}
				} );
			} );
		}
		times.addEventListener( 'change', function ( event ) {
			start = event.target.value;
			// The people of a group service: at most the seats left at this time.
			shown.forEach( function ( slot ) {
				if ( seatsField && String( slot.start ) === start && slot.seats > 0 ) {
					form.elements.seats.max = Math.min( Number( chosenService().getAttribute( 'data-capacity' ) || slot.seats ), slot.seats );
				}
			} );
			show( 'details', true );
		} );
		form.addEventListener( 'input', function ( event ) {
			var field = event.target.closest ? event.target.closest( '[data-field]' ) : null;
			if ( field && field.classList.contains( 'is-error' ) ) {
				setError( field.getAttribute( 'data-field' ), '' );
			}
		} );
		form.addEventListener( 'submit', book );
	}

	function setupAll( scope ) {
		Array.prototype.forEach.call( ( scope || document ).querySelectorAll( '.arnsmesu-booking' ), setup );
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
			window.elementorFrontend.hooks.addAction( 'frontend/element_ready/arnsmesu-booking.default', function ( $scope ) {
				setupAll( $scope[ 0 ] );
			} );
		} );
	}
}() );
