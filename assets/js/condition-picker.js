/**
 * Condition picker: the search field that picks the single pages, posts and terms
 * of the Display rules of Header & Footer (ARNSMESU_Condition_Picker).
 *
 * A WAI-ARIA combobox with a listbox: the focus stays in the text field and the
 * active option is announced with aria-activedescendant; a live region says how
 * many results came and which value was added or removed. The chosen values are
 * chips with a remove button; with the field empty, Backspace and the arrow key
 * towards them go to the last chip.
 *
 * The field asks the server as one types (config.url with the REST nonce): from
 * the second letter, or from the first for an ID ("412", "#412"), 250 ms after the
 * last key. A newer search cancels the request of the older one, so an old answer
 * never shows over a newer one. The most used items of an empty field are asked
 * once per kind and kept for the page. A nonce that no longer fits the session (a
 * new login, a page open for a day) is renewed once (config.nonceUrl) and the
 * request asked again; WordPress's heartbeat brings a fresh one too.
 *
 * window.arnsmesuConditionPicker.create( options ) returns { element, values(), items() }:
 *   type         "header-footer" (the screen the requests come from)
 *   kind         what is picked (a key of config.kinds)
 *   values       saved values (strings)
 *   names        their names: value => { label, context, missing }
 *   label        name of the field for screen readers
 *   onChange     function( values, items ) after a value is added or removed
 */
( function () {
	'use strict';

	const config = window.arnsmesuConditionPicker;
	if ( ! config ) {
		return;
	}
	const DELAY = 250;
	const text = config.text;
	// The most used items of an empty field, per type and kind, for the page.
	const mostUsed = {};
	let counter = 0;

	// WordPress's heartbeat brings a fresh REST nonce when the old one runs out or the login changed.
	if ( window.jQuery ) {
		window.jQuery( document ).on( 'heartbeat-tick.arnsmesuConditionPicker', ( event, data ) => {
			if ( data && data.rest_nonce ) {
				config.nonce = data.rest_nonce;
			}
		} );
	}

	/** An error of a request with the HTTP status of its answer. */
	function failure( status ) {
		const error = new Error( 'HTTP ' + status );
		error.status = status;
		return error;
	}

	/** A fresh REST nonce of the session (WordPress's rest-nonce action); it fails when the session ended. */
	function renewNonce() {
		return window.fetch( config.nonceUrl, { credentials: 'same-origin' } ).then( ( response ) => {
			if ( ! response.ok ) {
				throw failure( response.status );
			}
			return response.text();
		} ).then( ( nonce ) => {
			config.nonce = nonce.trim();
		} );
	}

	/** sprintf with %s and %1$s placeholders. */
	function format( pattern ) {
		const args = Array.prototype.slice.call( arguments, 1 );
		let next = 0;
		return String( pattern ).replace( /%(?:(\d+)\$)?s/g, ( match, position ) => String( args[ position ? Number( position ) - 1 : next++ ] ) );
	}

	function el( tag, className, content ) {
		const element = document.createElement( tag );
		if ( className ) {
			element.className = className;
		}
		if ( undefined !== content ) {
			element.textContent = content;
		}
		return element;
	}

	/** Whether a search text asks for an ID: digits, or # and digits. */
	function isId( query ) {
		return /^#?\d+$/.test( query );
	}

	/** The text with the parts that match the search marked (case does not matter). */
	function marked( value, query ) {
		const fragment = document.createDocumentFragment();
		const lower = value.toLowerCase();
		const needle = query.replace( /^#/, '' ).toLowerCase();
		// A letter whose lower case is longer (İ) would shift the marks: no mark then.
		if ( ! needle || lower.length !== value.length ) {
			fragment.append( value );
			return fragment;
		}
		let from = 0;
		let at = lower.indexOf( needle );
		while ( -1 !== at ) {
			fragment.append( value.slice( from, at ), el( 'mark', '', value.slice( at, at + needle.length ) ) );
			from = at + needle.length;
			at = lower.indexOf( needle, from );
		}
		fragment.append( value.slice( from ) );
		return fragment;
	}

	function create( options ) {
		const id = 'arnsmesu-picker-' + ( ++counter );
		const kind = config.kinds[ options.kind ] || {};
		const label = options.label;
		const names = options.names || {};
		// The chosen values: { value, label, context, missing }.
		const chosen = ( options.values || [] ).map( ( value ) => {
			const name = names[ value ] || {};
			return {
				value: String( value ),
				label: name.label || '#' + value,
				context: name.context || '',
				missing: !! name.missing,
			};
		} );
		// What the list shows: the answer of the last search, its options and the active one.
		let shown = null;
		let lines = [];
		let active = -1;
		let open = false;
		let timer = 0;
		let slow = 0;
		let controller = null;
		let request = 0;

		const root = el( 'div', 'arnsmesu-picker' );
		const combo = el( 'div', 'arnsmesu-picker__combo' );
		const chips = el( 'ul', 'arnsmesu-picker__chips' );
		const input = el( 'input', 'arnsmesu-picker__input' );
		input.type = 'text';
		input.id = id + '-input';
		input.autocomplete = 'off';
		input.spellcheck = false;
		input.placeholder = text.add;
		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-autocomplete', 'list' );
		input.setAttribute( 'aria-expanded', 'false' );
		input.setAttribute( 'aria-controls', id + '-list' );
		input.setAttribute( 'aria-label', label );
		input.setAttribute( 'aria-describedby', id + '-chosen' );
		const popup = el( 'div', 'arnsmesu-picker__popup' );
		popup.hidden = true;
		const list = el( 'div', 'arnsmesu-picker__list' );
		list.id = id + '-list';
		list.setAttribute( 'role', 'listbox' );
		list.setAttribute( 'aria-label', label );
		const foot = el( 'div', 'arnsmesu-picker__foot' );
		foot.setAttribute( 'aria-hidden', 'true' );
		const described = el( 'span', 'screen-reader-text' );
		described.id = id + '-chosen';
		const live = el( 'span', 'screen-reader-text' );
		live.setAttribute( 'aria-live', 'polite' );
		const notice = el( 'p', 'arnsmesu-picker__notice' );
		notice.hidden = true;

		combo.append( chips, input );
		popup.append( list, foot );
		root.append( combo, popup, notice, described, live );

		function say( message ) {
			live.textContent = '';
			window.setTimeout( () => {
				live.textContent = message;
			}, 50 );
		}

		function isRtl() {
			return 'rtl' === window.getComputedStyle( root ).direction;
		}

		/* Chips ------------------------------------------------------------- */

		function drawChips() {
			chips.replaceChildren();
			chosen.forEach( ( item, index ) => {
				const chip = el( 'li', 'arnsmesu-picker__chip' + ( item.missing ? ' is-missing' : '' ) );
				chip.append( el( 'span', 'arnsmesu-picker__chip-label', item.label ) );
				if ( item.context ) {
					chip.append( ' ', el( 'small', '', item.context ) );
				}
				if ( item.missing ) {
					chip.title = text.missingTitle;
				}
				const remove = el( 'button', 'arnsmesu-picker__chip-remove', '×' );
				remove.type = 'button';
				remove.setAttribute( 'aria-label', item.missing ? format( text.missingRemove, item.value ) : format( text.remove, item.label ) );
				remove.addEventListener( 'click', () => removeAt( index, true ) );
				remove.addEventListener( 'keydown', ( event ) => chipKey( event, index ) );
				chip.append( remove );
				chips.append( chip );
			} );
			described.textContent = chosen.length ? format( text.chosen, label, chosen.map( ( item ) => item.label ).join( ', ' ) ) : format( text.noneChosen, label );
			const missing = chosen.filter( ( item ) => item.missing ).map( ( item ) => '#' + item.value );
			notice.hidden = ! missing.length;
			notice.textContent = 1 === missing.length ? format( text.missingOne, missing[ 0 ] ) : format( text.missingMany, missing.length, missing.join( ', ' ) );
		}

		function chipButton( index ) {
			const chip = chips.children[ index ];
			return chip ? chip.querySelector( 'button' ) : null;
		}

		/** Keys on the remove button of a chip: Backspace and Delete remove it, the arrows move between the chips and back to the field. */
		function chipKey( event, index ) {
			const back = isRtl() ? 'ArrowRight' : 'ArrowLeft';
			const forth = isRtl() ? 'ArrowLeft' : 'ArrowRight';
			if ( 'Backspace' === event.key || 'Delete' === event.key ) {
				event.preventDefault();
				removeAt( index, true );
			} else if ( back === event.key && index > 0 ) {
				event.preventDefault();
				chipButton( index - 1 ).focus();
			} else if ( forth === event.key ) {
				event.preventDefault();
				if ( index < chosen.length - 1 ) {
					chipButton( index + 1 ).focus();
				} else {
					input.focus();
				}
			}
		}

		/** Draws the chips again and tells the screen (onChange). */
		function changed() {
			drawChips();
			options.onChange( chosen.map( ( item ) => item.value ), chosen.slice() );
		}

		function removeAt( index, focusNext ) {
			const item = chosen[ index ];
			if ( ! item ) {
				return;
			}
			chosen.splice( index, 1 );
			changed();
			say( format( text.removedLive, item.label ) );
			if ( focusNext ) {
				const button = chipButton( Math.max( 0, index - 1 ) );
				( index > 0 && button ? button : input ).focus();
			}
			if ( open ) {
				draw();
			}
		}

		function add( item ) {
			chosen.push( {
				value: String( item.value ),
				label: item.label,
				context: item.context || '',
				missing: false,
			} );
			changed();
			say( format( text.addedLive, item.label ) );
			input.value = '';
			search();
		}

		function isChosen( value ) {
			return chosen.some( ( item ) => item.value === String( value ) );
		}

		/* The list ------------------------------------------------------------ */

		function show() {
			if ( open ) {
				return;
			}
			open = true;
			popup.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
			search();
		}

		function hide() {
			open = false;
			popup.hidden = true;
			input.setAttribute( 'aria-expanded', 'false' );
			input.removeAttribute( 'aria-activedescendant' );
			window.clearTimeout( timer );
		}

		/** One line of the list: the item, the "Show more" line or the "Try again" line. */
		function optionLine( item, query, index ) {
			const option = el( 'div', 'arnsmesu-picker__option' );
			option.id = id + '-option-' + index;
			option.setAttribute( 'role', 'option' );
			option.setAttribute( 'aria-selected', 'false' );
			const picked = item.value !== undefined && isChosen( item.value );
			const lead = el( 'span', 'arnsmesu-picker__lead' );
			if ( picked ) {
				option.classList.add( 'is-picked' );
				option.setAttribute( 'aria-disabled', 'true' );
				lead.textContent = '✓';
			} else if ( item.thumb ) {
				const image = el( 'img', 'arnsmesu-picker__thumb' );
				image.src = item.thumb;
				image.alt = '';
				image.loading = 'lazy';
				lead.append( image );
			}
			const body = el( 'span', 'arnsmesu-picker__text' );
			body.append( marked( item.label, query ) );
			// The most used terms are not grouped by taxonomy: their line says it ("Category · News › Sports").
			const path = shown && shown.heading && item.group ? [ item.type, item.path ].filter( Boolean ).join( ' · ' ) : item.path;
			if ( path ) {
				const line = el( 'span', 'arnsmesu-picker__path' );
				line.append( marked( path, query ) );
				body.append( line );
			}
			if ( item.status ) {
				body.append( el( 'span', 'arnsmesu-picker__status', item.status ) );
			}
			const meta = el( 'span', 'arnsmesu-picker__meta', picked ? text.added : ( item.meta || '' ) );
			// An ID reads left to right in a right-to-left screen too (#412).
			if ( ! picked && /^#\d+$/.test( item.meta || '' ) ) {
				meta.dir = 'ltr';
			}
			option.append( lead, body, meta );
			option.title = item.label;
			option.addEventListener( 'mousedown', ( event ) => event.preventDefault() );
			option.addEventListener( 'click', () => choose( index ) );
			option.addEventListener( 'mousemove', () => {
				if ( active !== index && ! picked ) {
					activate( index );
				}
			} );
			return option;
		}

		function actionLine( caption, className, index ) {
			const option = el( 'div', 'arnsmesu-picker__option ' + className );
			option.id = id + '-option-' + index;
			option.setAttribute( 'role', 'option' );
			option.setAttribute( 'aria-selected', 'false' );
			option.append( el( 'span', 'arnsmesu-picker__lead' ), el( 'span', 'arnsmesu-picker__text', caption ), el( 'span', 'arnsmesu-picker__meta' ) );
			option.addEventListener( 'mousedown', ( event ) => event.preventDefault() );
			option.addEventListener( 'click', () => choose( index ) );
			return option;
		}

		function keysLine() {
			const keys = el( 'span', 'arnsmesu-picker__keys' );
			keys.append( el( 'kbd', '', '↑' ), ' ', el( 'kbd', '', '↓' ), ' ' + text.keysMove + ' · ', el( 'kbd', '', 'Enter' ), ' ' + text.keysAdd + ' · ', el( 'kbd', '', 'Esc' ), ' ' + text.keysClose );
			return keys;
		}

		/** What the foot of the list and the live region say: how many there are, are shown, or came. */
		function summary() {
			if ( shown.heading ) {
				return format( kind.all || '', shown.total.toLocaleString() );
			}
			if ( shown.more ) {
				return format( text.showing, shown.items.length.toLocaleString(), shown.total.toLocaleString() );
			}
			return format( 1 === shown.items.length ? text.result : text.results, shown.items.length.toLocaleString() );
		}

		/**
		 * The list from the last answer (shown), or a line that says why there is none
		 * (message: title, hint, retry). The options sit in groups named by their
		 * heading (Most used, Categories, Tags) for screen readers too. After a search
		 * the first line from "from" that can be added is active (the first of the page
		 * "Show more" added).
		 */
		function draw( message, from ) {
			list.replaceChildren();
			foot.replaceChildren();
			lines = [];
			active = -1;
			input.removeAttribute( 'aria-activedescendant' );
			if ( message ) {
				const empty = el( 'div', 'arnsmesu-picker__empty' );
				empty.setAttribute( 'role', 'presentation' );
				empty.append( el( 'b', '', message.title ) );
				if ( message.hint ) {
					empty.append( el( 'span', 'description', message.hint ) );
				}
				list.append( empty );
				if ( message.retry ) {
					lines.push( { retry: true } );
					list.append( actionLine( text.retry, 'is-action', 0 ) );
					// Enter tries again.
					activate( 0 );
				}
				return;
			}
			if ( ! shown ) {
				return;
			}
			const query = shown.query;
			// The options go into the group of the last heading (options without a heading into the list).
			// The group carries the name as written; the heading shows it in capitals and is not read twice.
			let set = list;
			const openGroup = ( caption ) => {
				const heading = el( 'div', 'arnsmesu-picker__group', caption );
				heading.setAttribute( 'aria-hidden', 'true' );
				set = el( 'div' );
				set.setAttribute( 'role', 'group' );
				set.setAttribute( 'aria-label', caption );
				set.append( heading );
				list.append( set );
			};
			if ( shown.heading ) {
				openGroup( shown.heading );
			}
			let group = '';
			shown.items.forEach( ( item ) => {
				if ( ! shown.heading && item.group && item.group !== group ) {
					group = item.group;
					openGroup( group );
				}
				set.append( optionLine( item, query, lines.length ) );
				lines.push( item );
			} );
			if ( shown.more ) {
				const left = Math.min( config.perPage, shown.total - shown.items.length );
				list.append( actionLine( format( text.more, left ), 'is-action is-more', lines.length ) );
				lines.push( { more: true } );
			}
			if ( ! shown.items.length ) {
				const empty = el( 'div', 'arnsmesu-picker__empty' );
				empty.setAttribute( 'role', 'presentation' );
				if ( shown.heading ) {
					empty.append( el( 'b', '', text.noResults ) );
				} else {
					empty.append( el( 'b', '', format( kind.none || '', query ) ), el( 'span', 'description', kind.hint || '' ) );
				}
				list.append( empty );
			}
			foot.append( el( 'span', '', summary() ), keysLine() );
			// Enter adds the active line.
			if ( ! shown.heading ) {
				active = ( from || 0 ) - 1;
				move( 1 );
			}
		}

		function enabled( index ) {
			const line = list.querySelector( '#' + id + '-option-' + index );
			return line && 'true' !== line.getAttribute( 'aria-disabled' );
		}

		function activate( index ) {
			const old = list.querySelector( '.is-active' );
			if ( old ) {
				old.classList.remove( 'is-active' );
				old.setAttribute( 'aria-selected', 'false' );
			}
			active = index;
			const line = list.querySelector( '#' + id + '-option-' + index );
			if ( ! line ) {
				input.removeAttribute( 'aria-activedescendant' );
				return;
			}
			line.classList.add( 'is-active' );
			line.setAttribute( 'aria-selected', 'true' );
			input.setAttribute( 'aria-activedescendant', line.id );
			line.scrollIntoView( { block: 'nearest' } );
		}

		/** The next (1) or previous (-1) line that can be chosen; past the end it starts again. */
		function move( step ) {
			const count = lines.length;
			for ( let tries = 1; tries <= count; tries++ ) {
				const index = ( ( active + step * tries ) % count + count ) % count;
				if ( enabled( index ) ) {
					activate( index );
					return;
				}
			}
		}

		/** Home: the first line that can be chosen; End: the last one. */
		function edge( first ) {
			active = first ? -1 : 0;
			move( first ? 1 : -1 );
		}

		function choose( index ) {
			const item = lines[ index ];
			if ( ! item || ! enabled( index ) ) {
				return;
			}
			if ( item.retry ) {
				search( true );
			} else if ( item.more ) {
				fetchPage( shown.query, shown.page + 1, true );
			} else {
				add( item );
			}
		}

		/* Searching ------------------------------------------------------------ */

		function cancel() {
			window.clearTimeout( timer );
			window.clearTimeout( slow );
			if ( controller ) {
				controller.abort();
			}
			controller = null;
			request++;
			list.classList.remove( 'is-loading' );
			// The "Searching…" line goes with its request; the next slow one shows its own.
			const searching = list.querySelector( '.arnsmesu-picker__searching' );
			if ( searching ) {
				searching.remove();
			}
		}

		/** What the field asks for now: the most used items, a message, or a search after the pause. */
		function search( now ) {
			cancel();
			if ( ! open ) {
				return;
			}
			const query = input.value.trim();
			const key = options.type + '|' + options.kind;
			if ( '' === query ) {
				if ( mostUsed[ key ] ) {
					shown = mostUsed[ key ];
					draw();
				} else {
					fetchPage( '', 1, false );
				}
				return;
			}
			if ( ! isId( query ) && query.length < 2 ) {
				shown = null;
				draw( { title: text.short } );
				return;
			}
			if ( now ) {
				fetchPage( query, 1, false );
			} else {
				timer = window.setTimeout( () => fetchPage( query, 1, false ), DELAY );
			}
		}

		function fetchPage( query, page, append ) {
			cancel();
			const mine = request;
			controller = window.AbortController ? new window.AbortController() : null;
			// A slow answer: "Searching…" after the pause; the old lines stay, dimmed.
			slow = window.setTimeout( () => {
				list.classList.add( 'is-loading' );
				const line = el( 'div', 'arnsmesu-picker__searching', text.searching );
				line.setAttribute( 'role', 'presentation' );
				list.prepend( line );
				say( text.searching );
			}, DELAY );
			const url = new window.URL( config.url, window.location.href );
			url.searchParams.set( 'type', options.type );
			url.searchParams.set( 'kind', options.kind );
			url.searchParams.set( 'search', query );
			url.searchParams.set( 'page', String( page ) );
			const signal = controller ? controller.signal : undefined;
			const ask = ( renewed ) => window.fetch( url.toString(), {
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': config.nonce },
				signal: signal,
			} ).then( ( response ) => {
				if ( response.ok ) {
					return response.json();
				}
				return response.json().catch( () => ( {} ) ).then( ( body ) => {
					// A nonce of an older login or day: once a fresh nonce and the same request; without one (the session ended) it fails as it came.
					if ( ! renewed && 403 === response.status && body && 'rest_cookie_invalid_nonce' === body.code ) {
						return renewNonce().then( () => ask( true ), () => {
							throw failure( response.status );
						} );
					}
					throw failure( response.status );
				} );
			} );
			ask( false ).then( ( data ) => {
				if ( mine !== request ) {
					return;
				}
				window.clearTimeout( slow );
				list.classList.remove( 'is-loading' );
				const answer = {
					query: query,
					page: Number( data.page ) || 1,
					total: Number( data.total ) || 0,
					more: !! data.more,
					heading: data.heading || '',
					items: Array.isArray( data.items ) ? data.items : [],
				};
				const before = append && shown ? shown.items.length : 0;
				if ( before ) {
					answer.items = shown.items.concat( answer.items );
				}
				shown = answer;
				if ( '' === query ) {
					mostUsed[ options.type + '|' + options.kind ] = answer;
				}
				draw( null, before );
				// The number of results of a search ("Showing 20 of 257…" when there are more); the most used items come without a word (after "Sports added").
				if ( '' !== query ) {
					say( answer.items.length ? summary() : text.noResults );
				}
			} ).catch( ( error ) => {
				if ( mine !== request || ( error && 'AbortError' === error.name ) ) {
					return;
				}
				window.clearTimeout( slow );
				list.classList.remove( 'is-loading' );
				// A session that ended: WordPress's own login window opens (wp-auth-check through the heartbeat).
				if ( error && ( 401 === error.status || 403 === error.status ) && window.wp && window.wp.heartbeat ) {
					window.wp.heartbeat.connectNow();
				}
				shown = null;
				draw( { title: text.failed, hint: text.failedHint, retry: true } );
				say( text.failed );
			} );
		}

		/* Keys and focus ---------------------------------------------------------- */

		input.addEventListener( 'focus', show );
		input.addEventListener( 'click', show );
		input.addEventListener( 'input', () => {
			if ( open ) {
				search();
			} else {
				show();
			}
		} );
		input.addEventListener( 'keydown', ( event ) => {
			const back = isRtl() ? 'ArrowRight' : 'ArrowLeft';
			switch ( event.key ) {
				case 'ArrowDown':
				case 'ArrowUp':
					event.preventDefault();
					if ( ! open ) {
						show();
					} else {
						move( 'ArrowDown' === event.key ? 1 : -1 );
					}
					break;
				case 'Enter':
					// Adds the active line; never sends a form.
					event.preventDefault();
					if ( open && active >= 0 ) {
						choose( active );
					}
					break;
				case 'Escape':
					// Closes the list only.
					if ( open ) {
						event.preventDefault();
						event.stopPropagation();
						hide();
					}
					break;
				case 'Home':
				case 'End':
					if ( open && lines.length ) {
						event.preventDefault();
						edge( 'Home' === event.key );
					}
					break;
				case 'Tab':
					hide();
					break;
				case 'Backspace':
					if ( '' === input.value && chosen.length ) {
						event.preventDefault();
						chipButton( chosen.length - 1 ).focus();
					}
					break;
				default:
					if ( back === event.key && '' === input.value && chosen.length ) {
						event.preventDefault();
						chipButton( chosen.length - 1 ).focus();
					}
			}
		} );
		combo.addEventListener( 'mousedown', ( event ) => {
			if ( event.target === combo || event.target === chips ) {
				event.preventDefault();
				input.focus();
			}
		} );
		root.addEventListener( 'focusout', ( event ) => {
			if ( ! event.relatedTarget || ! root.contains( event.relatedTarget ) ) {
				hide();
			}
		} );

		drawChips();
		return {
			element: root,
			values: () => chosen.map( ( item ) => item.value ),
			items: () => chosen.slice(),
		};
	}

	config.create = create;
}() );
