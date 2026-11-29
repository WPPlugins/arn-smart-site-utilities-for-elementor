/**
 * Stays and rentals (ARNSMESU_Bookings_Stay_Front, templates/bookings/stay-*.php):
 * the search, the results list, the availability calendar and the booking form,
 * on the routes of ARNSMESU_Bookings_Stay_Rest (never cached). No jQuery.
 *
 * - Search (.arnsmesu-stay-search): a plain GET form; the end date is kept after
 *   the start date. A button above the dates opens a range picker (two months,
 *   the first day chosen is the start, the next later one the end) that fills
 *   the two date inputs; the adults and children fields open from a button that
 *   sums them up (the guest window).
 * - Results (.arnsmesu-stay-results[data-query]): asks for the units free on the
 *   dates of the address and draws them from the card template (text only),
 *   with the total for the stay, "few left" and the button of a booking or a
 *   request; the status line (aria-live) says how many were found.
 * - Calendar (.arnsmesu-stay-calendar): the months as tables; with data-select
 *   every day is a button of one grid (one tab stop, arrow keys move by a day
 *   or a week, Home and End to the row's ends, Enter or Space chooses). A
 *   check-in date, then a check-out date with every night between free, fill
 *   the booking form of the same unit (the event arnsmesu:stay-dates). The status
 *   line names the check-in's minimum nights (days of a rental), the count of
 *   the chosen ones, and why a date cannot end the stay: too short, the first
 *   taken night (day) on the way, or no check-out on that date.
 * - Booking (.arnsmesu-stay-booking): the quote is asked whenever the plan, the
 *   dates or the guests change; the nights (or days) and the total are written
 *   into an aria-live region. A wrong field gets its message under it
 *   (aria-describedby), aria-invalid, and the first one the focus. A booking
 *   that needs a payment opens the checkout; a confirmed booking or a request
 *   replaces the form with its confirmation (focused). The time from the moment
 *   the form was shown to the click goes with the booking ("elapsed", seconds):
 *   the server's shortest fill time.
 *
 * Addresses, the signed-in visitor's nonce, weekday names and texts:
 * window.arnsmesuStay (ARNSMESU_Bookings_Stay_Front::register_assets()); the
 * widgets' own texts are in their data-texts.
 */
( function () {
	'use strict';

	var config = window.arnsmesuStay || {};
	var texts = config.texts || {};
	var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
	var DATE = /^\d{4}-\d{2}-\d{2}$/;

	function format( text, values ) {
		var index = 0;
		return String( text || '' ).replace( /%(?:(\d)\$)?[sd]/g, function ( match, position ) {
			var value = position ? values[ position - 1 ] : values[ index++ ];
			return undefined === value ? '' : String( value );
		} );
	}

	// Fills {name} places of a widget text.
	function fill( text, values ) {
		return String( text || '' ).replace( /\{(\w+)\}/g, function ( match, name ) {
			return undefined === values[ name ] ? match : String( values[ name ] );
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

	function readJson( element, name ) {
		try {
			return JSON.parse( element.getAttribute( name ) || 'null' );
		} catch ( error ) {
			return null;
		}
	}

	// Dates are local calendar dates (Y-m-d); they are counted on UTC days, so no clock change moves them.
	function toDay( date ) {
		var parts = date.split( '-' );
		return new Date( Date.UTC( +parts[ 0 ], +parts[ 1 ] - 1, +parts[ 2 ] ) );
	}

	function addDays( date, days ) {
		var day = toDay( date );
		day.setUTCDate( day.getUTCDate() + days );
		return day.toISOString().slice( 0, 10 );
	}

	function longDate( date ) {
		try {
			return toDay( date ).toLocaleDateString( document.documentElement.lang || undefined, {
				timeZone: 'UTC',
				weekday: 'long',
				day: 'numeric',
				month: 'long',
				year: 'numeric',
			} );
		} catch ( error ) {
			return date;
		}
	}

	// Keeps an end date input after its start date (a rental may end on its start date).
	function keepOrder( start, end, sameDay ) {
		if ( ! start || ! end ) {
			return;
		}
		start.addEventListener( 'change', function () {
			if ( ! DATE.test( start.value ) ) {
				return;
			}
			var first = sameDay ? start.value : addDays( start.value, 1 );
			end.min = first;
			if ( ! end.value || end.value < first ) {
				end.value = first;
			}
		} );
	}

	/* Search --------------------------------------------------------------------- */

	// The first day of the month a date (or a month, Y-m) falls in, some months later.
	function monthOf( date, months ) {
		var day = toDay( date.slice( 0, 7 ) + '-01' );
		day.setUTCMonth( day.getUTCMonth() + ( months || 0 ) );
		return day.toISOString().slice( 0, 10 );
	}

	/*
	 * The search's range picker: a button opens two months of days under it (a disclosure, not a
	 * dialog); the first day chosen is the start, the next later one the end. Both go into the date
	 * inputs, which stay the form's values (and work without the script). The days are one grid with
	 * one tab stop as in the availability calendar; Escape or the close button shuts it. Its messages
	 * go to a live region under the panel, not in it: the panel shuts with the end date, and a
	 * hidden region's message would not be read.
	 */
	function rangePicker( root, start, end, sameDay ) {
		var range = texts.range || {};
		var wrap = document.createElement( 'div' );
		var toggle = document.createElement( 'button' );
		var panel = document.createElement( 'div' );
		var head = document.createElement( 'div' );
		var previous = document.createElement( 'button' );
		var next = document.createElement( 'button' );
		var months = document.createElement( 'div' );
		var status = document.createElement( 'p' );
		var close = document.createElement( 'button' );
		var first = start.min || '';
		var shown = '';
		var focusDate = '';
		var waitingEnd = false;

		function link( button, text ) {
			button.type = 'button';
			button.className = 'arnsmesu-stay__link';
			button.textContent = text || '';
		}

		function say( message ) {
			status.textContent = message || '';
		}

		function table( month ) {
			var grid = document.createElement( 'table' );
			var caption = document.createElement( 'caption' );
			var headRow = document.createElement( 'tr' );
			var thead = document.createElement( 'thead' );
			var body = document.createElement( 'tbody' );
			var row = document.createElement( 'tr' );
			var blank = ( toDay( month ).getUTCDay() - ( config.startOfWeek || 0 ) + 7 ) % 7;
			grid.className = 'arnsmesu-stay-calendar__month';
			try {
				caption.textContent = toDay( month ).toLocaleDateString( document.documentElement.lang || undefined, { timeZone: 'UTC', month: 'long', year: 'numeric' } );
			} catch ( error ) {
				caption.textContent = month.slice( 0, 7 );
			}
			grid.appendChild( caption );
			( config.weekdays || [] ).forEach( function ( name, index ) {
				var th = document.createElement( 'th' );
				th.scope = 'col';
				th.textContent = name;
				if ( config.weekdaysLong ) {
					th.setAttribute( 'abbr', config.weekdaysLong[ index ] );
				}
				headRow.appendChild( th );
			} );
			thead.appendChild( headRow );
			grid.appendChild( thead );
			for ( var i = 0; i < blank; i++ ) {
				row.appendChild( document.createElement( 'td' ) );
			}
			for ( var date = month; date.slice( 0, 7 ) === month.slice( 0, 7 ); date = addDays( date, 1 ) ) {
				if ( 7 === row.children.length ) {
					body.appendChild( row );
					row = document.createElement( 'tr' );
				}
				var td = document.createElement( 'td' );
				var button = document.createElement( 'button' );
				var number = document.createElement( 'span' );
				var hidden = document.createElement( 'span' );
				button.type = 'button';
				button.className = 'arnsmesu-stay-calendar__day';
				button.tabIndex = -1;
				button.setAttribute( 'data-date', date );
				number.setAttribute( 'aria-hidden', 'true' );
				number.textContent = String( +date.slice( 8 ) );
				hidden.className = 'arnsmesu-stay__sr';
				hidden.textContent = longDate( date );
				button.appendChild( number );
				button.appendChild( hidden );
				if ( first && date < first ) {
					button.classList.add( 'is-past' );
					button.setAttribute( 'aria-disabled', 'true' );
				}
				td.appendChild( button );
				row.appendChild( td );
			}
			while ( row.children.length < 7 ) {
				row.appendChild( document.createElement( 'td' ) );
			}
			body.appendChild( row );
			grid.appendChild( body );
			return grid;
		}

		function buttons() {
			return Array.prototype.slice.call( months.querySelectorAll( 'button[data-date]' ) );
		}

		// Marks the chosen dates; the grid's one tab stop is the last focused date, else the start, else the first open one.
		function mark() {
			var stop = null;
			var from = start.value;
			var to = waitingEnd ? '' : end.value;
			var wanted = focusDate || from;
			buttons().forEach( function ( button ) {
				var date = button.getAttribute( 'data-date' );
				var picked = date === from || date === to;
				var inRange = !! from && !! to && date > from && date < to;
				button.classList.toggle( 'is-selected', picked );
				button.classList.toggle( 'is-in-range', inRange );
				button.setAttribute( 'aria-pressed', picked || inRange ? 'true' : 'false' );
				button.tabIndex = -1;
				if ( date === wanted ) {
					stop = button;
				}
			} );
			stop = stop || buttons().filter( function ( button ) {
				return 'true' !== button.getAttribute( 'aria-disabled' );
			} )[ 0 ];
			if ( stop ) {
				stop.tabIndex = 0;
			}
			return stop;
		}

		function draw( month ) {
			shown = monthOf( month );
			months.textContent = '';
			months.appendChild( table( shown ) );
			months.appendChild( table( monthOf( shown, 1 ) ) );
			previous.hidden = !! first && monthOf( first ) >= shown;
			return mark();
		}

		function setValue( input, date ) {
			input.value = date;
			input.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
		}

		function shut() {
			panel.hidden = true;
			toggle.setAttribute( 'aria-expanded', 'false' );
			toggle.focus();
		}

		function choose( date ) {
			var button = months.querySelector( 'button[data-date="' + date + '"]' );
			if ( ! button || 'true' === button.getAttribute( 'aria-disabled' ) ) {
				return;
			}
			focusDate = date;
			if ( waitingEnd && ( sameDay ? date >= start.value : date > start.value ) ) {
				waitingEnd = false;
				setValue( end, date );
				mark();
				say( format( range.picked, [ longDate( start.value ), longDate( date ) ] ) );
				shut();
				return;
			}
			// The start: keepOrder() moves an end before it; the next day chosen is the end.
			setValue( start, date );
			waitingEnd = true;
			mark();
			say( format( texts.pickedIn, [ longDate( date ) ] ) );
		}

		// Moves the focus by a key, drawing the next or earlier months when the day is not shown.
		function move( from, key ) {
			var date = from.getAttribute( 'data-date' );
			var target = '';
			if ( 'ArrowLeft' === key || 'ArrowRight' === key || 'ArrowUp' === key || 'ArrowDown' === key ) {
				var step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[ key ];
				if ( 'rtl' === window.getComputedStyle( root ).direction && 1 === Math.abs( step ) ) {
					step = -step;
				}
				target = addDays( date, step );
			} else if ( 'Home' === key || 'End' === key ) {
				var cells = from.closest( 'tr' ).querySelectorAll( 'button[data-date]' );
				target = cells[ 'Home' === key ? 0 : cells.length - 1 ].getAttribute( 'data-date' );
			}
			if ( ! target || ( first && target < first ) ) {
				return '' !== target;
			}
			focusDate = target;
			if ( target < shown || target >= monthOf( shown, 2 ) ) {
				draw( target < shown ? target : monthOf( target, -1 ) );
			} else {
				mark();
			}
			months.querySelector( 'button[data-date="' + target + '"]' ).focus();
			return true;
		}

		wrap.className = 'arnsmesu-stay-range';
		link( toggle, range.open );
		toggle.setAttribute( 'aria-expanded', 'false' );
		toggle.setAttribute( 'aria-controls', root.id + '-range' );
		panel.id = root.id + '-range';
		panel.className = 'arnsmesu-stay-range__panel';
		panel.setAttribute( 'role', 'group' );
		panel.setAttribute( 'aria-label', range.open || '' );
		panel.hidden = true;
		head.className = 'arnsmesu-stay-range__head';
		link( previous, range.previous );
		link( next, range.next );
		link( close, range.close );
		months.className = 'arnsmesu-stay-range__months';
		status.className = 'arnsmesu-stay-range__status';
		status.setAttribute( 'role', 'status' );
		status.setAttribute( 'aria-live', 'polite' );
		head.appendChild( previous );
		head.appendChild( next );
		panel.appendChild( head );
		panel.appendChild( months );
		panel.appendChild( close );
		wrap.appendChild( toggle );
		wrap.appendChild( panel );
		wrap.appendChild( status );
		start.closest( '.arnsmesu-stay__field' ).parentNode.insertBefore( wrap, start.closest( '.arnsmesu-stay__field' ) );

		toggle.addEventListener( 'click', function () {
			if ( ! panel.hidden ) {
				shut();
				return;
			}
			panel.hidden = false;
			toggle.setAttribute( 'aria-expanded', 'true' );
			waitingEnd = false;
			focusDate = '';
			say( '' );
			var stop = draw( DATE.test( start.value ) ? start.value : ( first || new Date().toISOString().slice( 0, 10 ) ) );
			if ( stop ) {
				stop.focus();
			}
		} );
		previous.addEventListener( 'click', function () {
			draw( monthOf( shown, -1 ) );
		} );
		next.addEventListener( 'click', function () {
			draw( monthOf( shown, 1 ) );
		} );
		close.addEventListener( 'click', shut );
		months.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( 'button[data-date]' );
			if ( button ) {
				choose( button.getAttribute( 'data-date' ) );
			}
		} );
		months.addEventListener( 'keydown', function ( event ) {
			var button = event.target.closest( 'button[data-date]' );
			if ( button && move( button, event.key ) ) {
				event.preventDefault();
			}
		} );
		panel.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key ) {
				event.preventDefault();
				shut();
			}
		} );
	}

	/*
	 * The search's guest window: the adults and children fields move into a panel under a button that
	 * sums them up (a disclosure; Escape or the done button shuts it while the numbers are right).
	 * Without the script they stay in the form's row. A wrong number keeps the panel open, or opens it
	 * when the search is sent, so the browser can show the field's message: in the closed panel it
	 * could not, and the search would stop without a word.
	 */
	function guestPicker( root, adults, children ) {
		var guests = texts.guests || {};
		var wrap = document.createElement( 'div' );
		var label = document.createElement( 'span' );
		var toggle = document.createElement( 'button' );
		var panel = document.createElement( 'div' );
		var done = document.createElement( 'button' );
		var adultsField = adults.closest( '.arnsmesu-stay__field' );
		var childrenField = children.closest( '.arnsmesu-stay__field' );

		function sum() {
			toggle.textContent = format( guests.summary, [ adults.value || '0', children.value || '0' ] );
		}

		// The first field whose number the browser would refuse (validity fires no invalid event).
		function wrongField() {
			if ( ! adults.validity.valid ) {
				return adults;
			}
			return children.validity.valid ? null : children;
		}

		function shut() {
			var wrong = wrongField();
			if ( wrong ) {
				wrong.reportValidity();
				return;
			}
			panel.hidden = true;
			toggle.setAttribute( 'aria-expanded', 'false' );
			toggle.focus();
		}

		wrap.className = 'arnsmesu-stay__field arnsmesu-stay-guests';
		label.className = 'arnsmesu-stay__label';
		label.id = root.id + '-guests-label';
		label.textContent = guests.label || '';
		toggle.type = 'button';
		toggle.id = root.id + '-guests';
		toggle.className = 'arnsmesu-stay__control arnsmesu-stay-guests__toggle';
		toggle.setAttribute( 'aria-labelledby', label.id + ' ' + toggle.id );
		toggle.setAttribute( 'aria-expanded', 'false' );
		toggle.setAttribute( 'aria-controls', root.id + '-guests-panel' );
		panel.id = root.id + '-guests-panel';
		panel.className = 'arnsmesu-stay-guests__panel';
		panel.setAttribute( 'role', 'group' );
		panel.setAttribute( 'aria-labelledby', label.id );
		panel.hidden = true;
		done.type = 'button';
		done.className = 'arnsmesu-stay__link';
		done.textContent = guests.done || '';
		adultsField.parentNode.insertBefore( wrap, adultsField );
		panel.appendChild( adultsField );
		panel.appendChild( childrenField );
		panel.appendChild( done );
		wrap.appendChild( label );
		wrap.appendChild( toggle );
		wrap.appendChild( panel );
		sum();

		toggle.addEventListener( 'click', function () {
			if ( ! panel.hidden ) {
				shut();
				return;
			}
			panel.hidden = false;
			toggle.setAttribute( 'aria-expanded', 'true' );
			adults.focus();
		} );
		done.addEventListener( 'click', shut );
		panel.addEventListener( 'input', sum );
		panel.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key ) {
				event.preventDefault();
				shut();
			}
		} );
		// Invalid does not bubble, so the form hears it in the capture phase. Only a closed panel is
		// opened: reportValidity() fires invalid again, and by then the panel is open.
		adults.form.addEventListener( 'invalid', function ( event ) {
			if ( ! panel.hidden || ! panel.contains( event.target ) ) {
				return;
			}
			panel.hidden = false;
			toggle.setAttribute( 'aria-expanded', 'true' );
			event.target.focus();
			event.target.reportValidity();
		}, true );
	}

	function setupSearch( root ) {
		var form = root.querySelector( '[data-stay-search]' );
		var start = form.querySelector( '[data-stay-start]' );
		var end = form.querySelector( '[data-stay-end]' );
		var sameDay = !! form.querySelector( 'input[type="time"]' );
		keepOrder( start, end, sameDay );
		if ( start && end ) {
			rangePicker( root, start, end, sameDay );
		}
		if ( form.querySelector( '[data-stay-adults]' ) && form.querySelector( '[data-stay-children]' ) ) {
			guestPicker( root, form.querySelector( '[data-stay-adults]' ), form.querySelector( '[data-stay-children]' ) );
		}
	}

	/* Results -------------------------------------------------------------------- */

	function setupResults( root ) {
		var query = readJson( root, 'data-query' );
		if ( ! query ) {
			return;
		}
		var widgetTexts = readJson( root, 'data-texts' ) || {};
		var list = root.querySelector( '[data-list]' );
		var empty = root.querySelector( '[data-empty]' );
		var status = root.querySelector( '[data-status]' );
		var template = root.querySelector( 'template[data-card]' );

		function card( result ) {
			var item = template.content.firstElementChild.cloneNode( true );
			var title = item.querySelector( '[data-card-title]' );
			var media = item.querySelector( '[data-card-media]' );
			var few = item.querySelector( '[data-card-few]' );
			var button = item.querySelector( '[data-card-button]' );
			if ( result.url ) {
				var link = document.createElement( 'a' );
				link.href = result.url;
				link.textContent = result.title;
				title.appendChild( link );
				button.href = result.url;
				button.textContent = result.request ? widgetTexts.button_request : widgetTexts.button;
				button.hidden = false;
			} else {
				title.textContent = result.title;
			}
			if ( media && result.image ) {
				var image = document.createElement( 'img' );
				image.src = result.image.url;
				image.width = result.image.width;
				image.height = result.image.height;
				image.alt = result.image.alt || '';
				image.loading = 'lazy';
				image.decoding = 'async';
				media.appendChild( image );
				media.hidden = false;
			}
			if ( result.few ) {
				few.textContent = fill( widgetTexts.few_left, { n: result.free } );
				few.hidden = false;
			}
			item.querySelector( '[data-card-price]' ).textContent = fill( 'day' === query.unit ? widgetTexts.price_day : widgetTexts.price_label, {
				nights: result.count,
				days: result.count,
				price: result.total_text,
			} );
			return item;
		}

		status.textContent = texts.loading;
		send( withQuery( config.search, query ) ).then( function ( data ) {
			list.removeAttribute( 'aria-busy' );
			if ( ! data.ok ) {
				status.textContent = data.message || texts.failed;
				return;
			}
			list.textContent = '';
			data.results.forEach( function ( result ) {
				list.appendChild( card( result ) );
			} );
			empty.hidden = data.results.length > 0;
			status.textContent = data.results.length ? data.message : '';
		} ).catch( function () {
			list.removeAttribute( 'aria-busy' );
			status.textContent = texts.failed;
		} );
	}

	/* Calendar ------------------------------------------------------------------- */

	function setupCalendar( root ) {
		var widgetTexts = readJson( root, 'data-texts' ) || {};
		var months = root.querySelector( '[data-months-list]' );
		var status = root.querySelector( '[data-status]' );
		var earlier = root.querySelector( '[data-earlier]' );
		var later = root.querySelector( '[data-later]' );
		var selectable = root.hasAttribute( 'data-select' );
		var day = 'day' === root.getAttribute( 'data-unit' );
		var days = {};
		var current = null;
		var chosen = { start: '', end: '' };
		var focusDate = '';
		var loading = 0;

		function say( message ) {
			status.textContent = message || '';
		}

		function stateText( row ) {
			var parts = [ widgetTexts[ row.state ] || '' ];
			if ( row.price_text ) {
				parts.push( row.price_text );
			}
			if ( selectable && ! row.checkin && ( 'available' === row.state || 'few' === row.state ) ) {
				parts.push( widgetTexts.no_checkin );
			}
			return parts.filter( Boolean ).join( ', ' );
		}

		function cell( row ) {
			var element = document.createElement( selectable ? 'button' : 'span' );
			var number = document.createElement( 'span' );
			var hidden = document.createElement( 'span' );
			element.className = 'arnsmesu-stay-calendar__day is-' + row.state;
			element.setAttribute( 'data-date', row.date );
			number.className = 'arnsmesu-stay-calendar__number';
			number.setAttribute( 'aria-hidden', 'true' );
			number.textContent = row.day;
			hidden.className = 'arnsmesu-stay__sr';
			hidden.textContent = longDate( row.date ) + ': ' + stateText( row );
			element.appendChild( number );
			element.appendChild( hidden );
			if ( row.price_text ) {
				var price = document.createElement( 'small' );
				price.setAttribute( 'aria-hidden', 'true' );
				price.textContent = row.price_text;
				element.appendChild( price );
			}
			if ( selectable ) {
				element.type = 'button';
				element.tabIndex = -1;
				if ( 'past' === row.state ) {
					element.setAttribute( 'aria-disabled', 'true' );
				}
			}
			return element;
		}

		function table( month ) {
			var grid = document.createElement( 'table' );
			var caption = document.createElement( 'caption' );
			var head = document.createElement( 'thead' );
			var headRow = document.createElement( 'tr' );
			var body = document.createElement( 'tbody' );
			var first = toDay( month.days[ 0 ].date ).getUTCDay();
			var blank = ( first - ( config.startOfWeek || 0 ) + 7 ) % 7;
			var row = document.createElement( 'tr' );
			grid.className = 'arnsmesu-stay-calendar__month';
			caption.textContent = month.label;
			grid.appendChild( caption );
			( config.weekdays || [] ).forEach( function ( name, index ) {
				var th = document.createElement( 'th' );
				th.scope = 'col';
				th.textContent = name;
				if ( config.weekdaysLong ) {
					th.setAttribute( 'abbr', config.weekdaysLong[ index ] );
				}
				headRow.appendChild( th );
			} );
			head.appendChild( headRow );
			grid.appendChild( head );
			for ( var i = 0; i < blank; i++ ) {
				row.appendChild( document.createElement( 'td' ) );
			}
			month.days.forEach( function ( dayRow ) {
				if ( 7 === row.children.length ) {
					body.appendChild( row );
					row = document.createElement( 'tr' );
				}
				var td = document.createElement( 'td' );
				td.appendChild( cell( dayRow ) );
				row.appendChild( td );
			} );
			while ( row.children.length < 7 ) {
				row.appendChild( document.createElement( 'td' ) );
			}
			body.appendChild( row );
			grid.appendChild( body );
			return grid;
		}

		function buttons() {
			return Array.prototype.slice.call( months.querySelectorAll( 'button[data-date]' ) );
		}

		// Marks the chosen dates; the grid's one tab stop is the last focused date, else its first open one.
		function mark() {
			var focused = null;
			var firstOpen = null;
			buttons().forEach( function ( button ) {
				var date = button.getAttribute( 'data-date' );
				var inRange = !! chosen.start && !! chosen.end && date > chosen.start && date < chosen.end;
				var picked = date === chosen.start || date === chosen.end;
				button.classList.toggle( 'is-selected', picked );
				button.classList.toggle( 'is-in-range', inRange );
				button.setAttribute( 'aria-pressed', picked || inRange ? 'true' : 'false' );
				button.tabIndex = -1;
				if ( date === focusDate ) {
					focused = button;
				}
				if ( ! firstOpen && 'true' !== button.getAttribute( 'aria-disabled' ) ) {
					firstOpen = button;
				}
			} );
			if ( focused || firstOpen ) {
				( focused || firstOpen ).tabIndex = 0;
			}
		}

		// The first night (or rental day) from the start up to the end that is not free ('' when all are).
		function firstTaken( start, end ) {
			for ( var date = start; day ? date <= end : date < end; date = addDays( date, 1 ) ) {
				var row = days[ date ];
				if ( ! row || ( 'available' !== row.state && 'few' !== row.state ) ) {
					return date;
				}
			}
			return '';
		}

		// Nights from the start to the end; a rental counts both its first and last day.
		function length( start, end ) {
			return Math.round( ( toDay( end ) - toDay( start ) ) / 86400000 ) + ( day ? 1 : 0 );
		}

		// Why a date cannot end the stay begun on chosen.start ('' when it can).
		function endProblem( date ) {
			var unit = texts[ day ? 'endDay' : 'endNight' ] || {};
			var least = days[ chosen.start ] ? days[ chosen.start ].min : 1;
			if ( length( chosen.start, date ) < least ) {
				return format( unit.short, [ longDate( chosen.start ), least, longDate( addDays( chosen.start, day ? least - 1 : least ) ) ] );
			}
			var taken = firstTaken( chosen.start, date );
			if ( taken && days[ taken ] ) {
				return format( unit.taken, [ longDate( taken ) ] );
			}
			return taken || ! days[ date ].checkout ? format( unit.noEnd, [ longDate( date ) ] ) : '';
		}

		function choose( date ) {
			var row = days[ date ];
			if ( ! row || 'past' === row.state ) {
				return;
			}
			var asEnd = chosen.start && ! chosen.end && ( day ? date >= chosen.start : date > chosen.start );
			if ( asEnd ) {
				var problem = endProblem( date );
				if ( problem ) {
					say( problem );
					return;
				}
				chosen.end = date;
				focusDate = date;
				mark();
				say( format( texts.pickedRange, [ longDate( chosen.start ), longDate( chosen.end ) ] ) + ' ' + format( ( texts[ day ? 'endDay' : 'endNight' ] || {} ).count, [ length( chosen.start, chosen.end ) ] ) );
				document.dispatchEvent( new window.CustomEvent( 'arnsmesu:stay-dates', {
					detail: {
						resource: root.getAttribute( 'data-resource' ),
						start: chosen.start,
						end: chosen.end,
					},
				} ) );
				return;
			}
			if ( ! row.checkin ) {
				say( widgetTexts.no_checkin );
				return;
			}
			chosen = { start: date, end: '' };
			focusDate = date;
			mark();
			say( format( texts.pickedIn, [ longDate( date ) ] ) + ( row.min > 1 ? ' ' + format( ( texts[ day ? 'endDay' : 'endNight' ] || {} ).minimum, [ row.min ] ) : '' ) );
		}

		// Moves the focus by a key; false when the key does not move it.
		function move( from, key ) {
			var target = null;
			if ( 'ArrowLeft' === key || 'ArrowRight' === key || 'ArrowUp' === key || 'ArrowDown' === key ) {
				var step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[ key ];
				if ( 'rtl' === window.getComputedStyle( root ).direction && 1 === Math.abs( step ) ) {
					step = -step;
				}
				target = months.querySelector( 'button[data-date="' + addDays( from.getAttribute( 'data-date' ), step ) + '"]' );
			} else if ( 'Home' === key || 'End' === key ) {
				var cells = from.closest( 'tr' ).querySelectorAll( 'button[data-date]' );
				target = cells[ 'Home' === key ? 0 : cells.length - 1 ];
			}
			if ( ! target ) {
				return false;
			}
			buttons().forEach( function ( button ) {
				button.tabIndex = button === target ? 0 : -1;
			} );
			focusDate = target.getAttribute( 'data-date' );
			target.focus();
			return true;
		}

		function load( month ) {
			var ticket = ++loading;
			months.setAttribute( 'aria-busy', 'true' );
			var params = {
				resource: root.getAttribute( 'data-resource' ),
				service: root.getAttribute( 'data-service' ),
				months: root.getAttribute( 'data-months' ),
				adults: root.getAttribute( 'data-adults' ),
				children: root.getAttribute( 'data-children' ),
			};
			if ( month ) {
				params.month = month;
			}
			send( withQuery( config.calendar, params ) ).then( function ( data ) {
				if ( ticket !== loading ) {
					return;
				}
				months.removeAttribute( 'aria-busy' );
				if ( ! data.ok ) {
					say( data.message || texts.failed );
					return;
				}
				current = data;
				days = {};
				months.textContent = '';
				data.months.forEach( function ( monthRow ) {
					monthRow.days.forEach( function ( dayRow ) {
						days[ dayRow.date ] = dayRow;
					} );
					months.appendChild( table( monthRow ) );
				} );
				earlier.hidden = ! data.earlier;
				later.hidden = ! data.later;
				if ( selectable ) {
					mark();
				}
			} ).catch( function () {
				if ( ticket === loading ) {
					months.removeAttribute( 'aria-busy' );
					say( texts.failed );
				}
			} );
		}

		earlier.addEventListener( 'click', function () {
			load( current ? current.earlier : '' );
		} );
		later.addEventListener( 'click', function () {
			load( current ? current.later : '' );
		} );
		if ( selectable ) {
			months.addEventListener( 'click', function ( event ) {
				var button = event.target.closest ? event.target.closest( 'button[data-date]' ) : null;
				if ( button ) {
					choose( button.getAttribute( 'data-date' ) );
				}
			} );
			months.addEventListener( 'keydown', function ( event ) {
				var button = event.target.closest ? event.target.closest( 'button[data-date]' ) : null;
				if ( button && move( button, event.key ) ) {
					event.preventDefault();
				}
			} );
		}

		if ( 'IntersectionObserver' in window ) {
			var observer = new window.IntersectionObserver( function ( entries ) {
				if ( entries[ 0 ].isIntersecting ) {
					observer.disconnect();
					load( '' );
				}
			}, { rootMargin: '200px' } );
			observer.observe( root );
		} else {
			load( '' );
		}
	}

	/* Booking -------------------------------------------------------------------- */

	function setupBooking( root ) {
		var form = root.querySelector( 'form' );
		var plan = form.querySelector( '[data-plan]' );
		var start = form.querySelector( '[data-stay-start]' );
		var end = form.querySelector( '[data-stay-end]' );
		var startTime = form.querySelector( '[data-stay-start-time]' );
		var endTime = form.querySelector( '[data-stay-end-time]' );
		var note = root.querySelector( '[data-price-note]' );
		var lines = root.querySelector( '[data-price-lines]' );
		var total = root.querySelector( '[data-price-total]' );
		var status = form.querySelector( '[data-status]' );
		var submit = form.querySelector( '[data-submit]' );
		var day = 'day' === root.getAttribute( 'data-unit' );
		var shownAt = Date.now();
		var timer = 0;
		var asked = 0;

		function say( message ) {
			status.textContent = message || '';
		}

		function value( name ) {
			var control = form.elements[ name ];
			return control ? String( control.value || '' ).trim() : '';
		}

		function isRequest() {
			var source = plan.options ? plan.options[ plan.selectedIndex ] : plan;
			return !! source && '1' === source.getAttribute( 'data-request' );
		}

		function labelSubmit() {
			submit.textContent = isRequest() ? root.getAttribute( 'data-request-button' ) : root.getAttribute( 'data-button' );
		}

		function dates() {
			if ( ! DATE.test( start.value ) || ! DATE.test( end.value ) ) {
				return null;
			}
			if ( day ) {
				return {
					pickup: start.value + ' ' + ( startTime.value || '10:00' ).slice( 0, 5 ),
					return: end.value + ' ' + ( endTime.value || '10:00' ).slice( 0, 5 ),
				};
			}
			return {
				checkin: start.value,
				checkout: end.value,
			};
		}

		function params() {
			var picked = dates() || {};
			picked.service = plan.value;
			picked.resource = root.getAttribute( 'data-resource' );
			picked.adults = value( 'adults' ) || '1';
			picked.children = value( 'children' ) || '0';
			return picked;
		}

		function showNote( message ) {
			note.textContent = message;
			note.hidden = ! message;
		}

		function showPrice( data ) {
			lines.textContent = '';
			( data.lines || [] ).forEach( function ( line ) {
				var term = document.createElement( 'dt' );
				var amount = document.createElement( 'dd' );
				term.textContent = line.label;
				amount.textContent = line.amount;
				lines.appendChild( term );
				lines.appendChild( amount );
			} );
			lines.hidden = ! data.available || ! lines.children.length;
			total.textContent = format( texts.total, [ data.total_text ] );
			total.hidden = ! data.available;
			showNote( data.available ? '' : data.message );
		}

		function quote() {
			window.clearTimeout( timer );
			var ticket = ++asked;
			if ( ! dates() ) {
				lines.hidden = true;
				total.hidden = true;
				showNote( texts.chooseDates );
				return;
			}
			timer = window.setTimeout( function () {
				showNote( texts.pricing );
				send( withQuery( config.quote, params() ) ).then( function ( data ) {
					if ( ticket !== asked ) {
						return;
					}
					if ( ! data.ok ) {
						lines.hidden = true;
						total.hidden = true;
						showNote( ( data.errors && data.errors.dates ) || data.message || texts.failed );
						return;
					}
					showPrice( data );
				} ).catch( function () {
					if ( ticket === asked ) {
						showNote( texts.failed );
					}
				} );
			}, 250 );
		}

		function fieldOf( name ) {
			return form.querySelector( '[data-field="' + name + '"]' );
		}

		function setError( name, message ) {
			var field = fieldOf( name );
			if ( ! field ) {
				return false;
			}
			var line = field.querySelector( '.arnsmesu-stay__error' );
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

		function check() {
			return {
				dates: dates() ? '' : texts.dates,
				guests: '',
				name: value( 'name' ) ? '' : texts.required,
				email: ! value( 'email' ) ? texts.required : ( EMAIL.test( value( 'email' ) ) ? '' : texts.email ),
				phone: '',
				consent: form.elements.consent.checked ? '' : texts.consent,
			};
		}

		function markErrors( errors ) {
			var first = null;
			Object.keys( errors ).forEach( function ( name ) {
				if ( setError( name, errors[ name ] ) && ! first ) {
					first = fieldOf( name ).querySelector( 'input' );
				}
			} );
			if ( first ) {
				first.focus();
			}
			return !! first;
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
				link.textContent = data.checkout_url ? texts.pay : texts.manage;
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
			if ( markErrors( check() ) ) {
				say( texts.invalid );
				return;
			}
			submit.disabled = true;
			say( texts.sending );
			var trap = form.querySelector( '.arnsmesu-stay__trap input' );
			var body = params();
			body.name = value( 'name' );
			body.email = value( 'email' );
			body.phone = value( 'phone' );
			body.consent = form.elements.consent.checked ? '1' : '';
			body.elapsed = Math.round( ( Date.now() - shownAt ) / 1000 );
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
					quote();
				}
			} ).catch( function () {
				submit.disabled = false;
				say( texts.failed );
			} );
		}

		keepOrder( start, end, day );
		labelSubmit();
		form.addEventListener( 'change', function ( event ) {
			if ( event.target === plan ) {
				labelSubmit();
			}
			if ( event.target.closest && event.target.closest( '[data-field="dates"], [data-field="guests"], [data-plan]' ) ) {
				setError( 'dates', '' );
				setError( 'guests', '' );
				quote();
			}
		} );
		form.addEventListener( 'input', function ( event ) {
			var field = event.target.closest ? event.target.closest( '[data-field]' ) : null;
			if ( field && field.classList.contains( 'is-error' ) && 'dates' !== field.getAttribute( 'data-field' ) ) {
				setError( field.getAttribute( 'data-field' ), '' );
			}
		} );
		form.addEventListener( 'submit', book );
		// The availability calendar of the same unit fills the dates.
		document.addEventListener( 'arnsmesu:stay-dates', function ( event ) {
			if ( ! event.detail || String( event.detail.resource ) !== root.getAttribute( 'data-resource' ) ) {
				return;
			}
			start.value = event.detail.start;
			end.min = day ? event.detail.start : addDays( event.detail.start, 1 );
			end.value = event.detail.end;
			setError( 'dates', '' );
			quote();
		} );
		quote();
	}

	/* Start ---------------------------------------------------------------------- */

	var SETUPS = {
		'arnsmesu-stay-search': setupSearch,
		'arnsmesu-stay-results': setupResults,
		'arnsmesu-stay-calendar': setupCalendar,
		'arnsmesu-stay-booking': setupBooking,
	};

	function setupAll( scope ) {
		if ( ! window.fetch ) {
			return;
		}
		Object.keys( SETUPS ).forEach( function ( name ) {
			Array.prototype.forEach.call( ( scope || document ).querySelectorAll( '.' + name ), function ( root ) {
				if ( root.getAttribute( 'data-arnsmesu-ready' ) ) {
					return;
				}
				root.setAttribute( 'data-arnsmesu-ready', '1' );
				SETUPS[ name ]( root );
			} );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			setupAll();
		} );
	} else {
		setupAll();
	}

	// Widgets drawn later by the Elementor editor's preview (Elementor fires its init through jQuery when it is there).
	if ( window.jQuery ) {
		window.jQuery( window ).on( 'elementor/frontend/init', function () {
			Object.keys( SETUPS ).forEach( function ( name ) {
				window.elementorFrontend.hooks.addAction( 'frontend/element_ready/' + name + '.default', function ( $scope ) {
					setupAll( $scope[ 0 ] );
				} );
			} );
		} );
	}
}() );
