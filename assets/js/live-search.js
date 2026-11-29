/**
 * Live search: live results under a search form.
 *
 * A form gets live results when it carries data-arnsmesu-live-search with the
 * JSON that ARNSMESU_Live_Search::form_config() prints: ARN Header Search with
 * "Live results". Without this script the form stays an ordinary search form
 * that opens the search results page.
 *
 * The field is a combobox and the results are a listbox (WAI-ARIA 1.2): the
 * arrow keys move through the results, Home and End jump to the first and last
 * result while one is active, Enter opens the active result (or sends the
 * form), Escape closes the list and a second Escape empties the field. A polite
 * status line reads the number of results once, when they arrive.
 *
 * Requests: GET to the REST endpoint DELAY ms after the last key; a newer
 * query aborts the older request; answers are kept per query for the page.
 */
( function () {
	'use strict';

	var SELECTOR = 'form[data-arnsmesu-live-search]';
	var DELAY = 250;
	var SEARCHING_DELAY = 600;
	var CACHE_SIZE = 50;
	var PRICE_TAGS = [ 'SPAN', 'DEL', 'INS', 'BDI', 'SMALL', 'STRONG' ];
	var forms = 0;
	var suggestionProviders = [];

	/**
	 * The settings of a form, null when the attribute is missing or broken.
	 *
	 * @param {HTMLFormElement} form Search form.
	 * @return {Object|null}
	 */
	function readConfig( form ) {
		var config;
		try {
			config = JSON.parse( form.getAttribute( 'data-arnsmesu-live-search' ) || '' );
		} catch ( problem ) {
			return null;
		}
		if ( ! config || 'string' !== typeof config.endpoint || '' === config.endpoint ) {
			return null;
		}
		config.minChars = Math.max( 1, parseInt( config.minChars, 10 ) || 2 );
		config.limit = Math.max( 1, parseInt( config.limit, 10 ) || 8 );
		config.i18n = config.i18n || {};
		return config;
	}

	/**
	 * A translated text with its %s or %d filled in.
	 *
	 * @param {string} text  Text from the configuration.
	 * @param {*}      value Value for the placeholder.
	 * @return {string}
	 */
	function fill( text, value ) {
		return String( text || '' ).replace( /%[sd]/, String( value ) );
	}

	/**
	 * The words of a query, for highlighting them in the titles.
	 *
	 * @param {string} query Query as typed.
	 * @return {string[]}
	 */
	function queryWords( query ) {
		return query.toLocaleLowerCase().split( /\s+/ ).filter( function ( word ) {
			return word.length > 1;
		} );
	}

	/**
	 * Writes a title into an element as text, with the typed words in <mark>.
	 * Only text nodes are created, so a title can never add markup.
	 *
	 * @param {HTMLElement} element Target.
	 * @param {string}      title   Plain text title.
	 * @param {string[]}    words   Lower-case words of the query.
	 */
	function writeHighlighted( element, title, words ) {
		// Lower-cased letter by letter: some letters change length ('İ' becomes 'i' + U+0307),
		// so every position of the lower-case copy keeps where its letter starts in the title.
		var lower = '';
		var origin = [];
		var at = 0;
		Array.from( title ).forEach( function ( letter ) {
			var small = letter.toLocaleLowerCase();
			for ( var unit = 0; unit < small.length; unit++ ) {
				origin.push( at );
			}
			lower += small;
			at += letter.length;
		} );
		origin.push( title.length );
		var position = 0;
		while ( position < lower.length ) {
			var next = -1;
			var length = 0;
			words.forEach( function ( word ) {
				var found = lower.indexOf( word, position );
				if ( -1 !== found && ( -1 === next || found < next ) ) {
					next = found;
					length = word.length;
				}
			} );
			if ( -1 === next ) {
				element.appendChild( document.createTextNode( title.slice( origin[ position ] ) ) );
				return;
			}
			if ( next > position ) {
				element.appendChild( document.createTextNode( title.slice( origin[ position ], origin[ next ] ) ) );
			}
			var mark = document.createElement( 'mark' );
			mark.textContent = title.slice( origin[ next ], origin[ next + length ] );
			element.appendChild( mark );
			position = next + length;
		}
	}

	/**
	 * Copies WooCommerce's price HTML (already filtered on the server) into an
	 * element, keeping only the inline tags a price uses and their class and
	 * aria-hidden attributes; everything else becomes its text.
	 *
	 * @param {HTMLElement} element Target.
	 * @param {string}      html    Price HTML.
	 */
	function writePrice( element, html ) {
		var template = document.createElement( 'template' );
		template.innerHTML = String( html || '' );

		function copy( source, target ) {
			source.childNodes.forEach( function ( node ) {
				if ( 3 === node.nodeType ) {
					target.appendChild( document.createTextNode( node.nodeValue ) );
					return;
				}
				if ( 1 !== node.nodeType ) {
					return;
				}
				if ( -1 === PRICE_TAGS.indexOf( node.tagName ) ) {
					target.appendChild( document.createTextNode( node.textContent ) );
					return;
				}
				var clean = document.createElement( node.tagName.toLowerCase() );
				if ( node.getAttribute( 'class' ) ) {
					clean.setAttribute( 'class', node.getAttribute( 'class' ) );
				}
				if ( 'true' === node.getAttribute( 'aria-hidden' ) ) {
					clean.setAttribute( 'aria-hidden', 'true' );
				}
				copy( node, clean );
				target.appendChild( clean );
			} );
		}

		copy( template.content, element );
	}

	/**
	 * An element with a class and, when given, a text.
	 *
	 * @param {string} tag       Tag name.
	 * @param {string} className Class.
	 * @param {string} [text]    Text.
	 * @return {HTMLElement}
	 */
	function make( tag, className, text ) {
		var element = document.createElement( tag );
		element.className = className;
		if ( undefined !== text ) {
			element.textContent = text;
		}
		return element;
	}

	/**
	 * Live results for one form.
	 *
	 * @param {HTMLFormElement} form   Search form.
	 * @param {Object}          config readConfig().
	 */
	function LiveSearch( form, config ) {
		var self = this;
		forms += 1;
		this.form = form;
		this.config = config;
		this.id = 'arnsmesu-live-' + forms;
		this.input = form.querySelector( 'input[name="s"]' );
		this.cache = {};
		this.cacheKeys = [];
		this.options = [];
		this.active = -1;
		this.timer = 0;
		this.searchingTimer = 0;
		this.request = null;
		this.shown = null;
		this.finishedQuery = '';
		this.suggesting = false;

		this.build();

		this.input.addEventListener( 'input', function () {
			self.schedule();
		} );
		this.input.addEventListener( 'keydown', function ( event ) {
			self.keydown( event );
		} );
		form.addEventListener( 'submit', function () {
			self.done( self.query(), false );
		} );
		this.input.addEventListener( 'focus', function () {
			if ( self.query().length < self.config.minChars && self.suggestions() ) {
				return;
			}
			if ( self.shown && self.shown.query === self.query() ) {
				self.open();
			}
		} );
		form.addEventListener( 'focusout', function () {
			if ( self.shown && ! self.suggesting ) {
				self.done( self.shown.query, false );
			}
			window.setTimeout( function () {
				if ( ! form.contains( document.activeElement ) ) {
					self.close();
				}
			}, 0 );
		} );
		this.list.addEventListener( 'click', function ( event ) {
			var option = event.target.closest( '[role="option"]' );
			if ( option && self.pickQuery( option ) ) {
				event.preventDefault();
			} else if ( option && self.shown ) {
				self.done( self.shown.query, true );
			}
		} );
		this.list.addEventListener( 'mousedown', function ( event ) {
			// The field keeps the focus, so the list stays open until the link is followed.
			event.preventDefault();
		} );
	}

	/** Adds the combobox attributes, the result panel and the status line. */
	LiveSearch.prototype.build = function () {
		var i18n = this.config.i18n;

		this.input.setAttribute( 'role', 'combobox' );
		this.input.setAttribute( 'aria-autocomplete', 'list' );
		this.input.setAttribute( 'aria-expanded', 'false' );
		this.input.setAttribute( 'aria-controls', this.id + '-list' );
		this.input.setAttribute( 'autocomplete', 'off' );

		this.panel = make( 'div', 'arnsmesu-live-search__panel' );
		this.panel.hidden = true;
		this.list = make( 'div', 'arnsmesu-live-search__list' );
		this.list.id = this.id + '-list';
		this.list.setAttribute( 'role', 'listbox' );
		this.list.setAttribute( 'aria-label', i18n.label || '' );
		this.empty = make( 'p', 'arnsmesu-live-search__empty', i18n.noResults || '' );
		this.empty.hidden = true;
		this.panel.appendChild( this.list );
		this.panel.appendChild( this.empty );
		this.suggestionClear = make( 'button', 'arnsmesu-live-search__clear' );
		this.suggestionClear.type = 'button';
		this.suggestionClear.hidden = true;
		this.panel.appendChild( this.suggestionClear );

		this.status = make( 'div', 'arnsmesu-live-search__status' );
		this.status.setAttribute( 'role', 'status' );

		this.form.classList.add( 'arnsmesu-live-search' );
		this.form.appendChild( this.panel );
		this.form.appendChild( this.status );
	};

	/** The query as typed, without the spaces around it. */
	LiveSearch.prototype.query = function () {
		return this.input.value.trim();
	};

	/** Plans a search after the typing pause; a short query closes the list. */
	LiveSearch.prototype.schedule = function () {
		var self = this;
		window.clearTimeout( this.timer );
		if ( this.query().length < this.config.minChars ) {
			this.abort();
			if ( ! this.suggestions() ) {
				this.close();
			}
			return;
		}
		this.timer = window.setTimeout( function () {
			self.search();
		}, DELAY );
	};

	/** Optional local/server query groups share this form's single keyboard listbox. */
	LiveSearch.prototype.suggestions = function () {
		var self = this;
		var groups = Array.isArray( this.config.suggestionGroups ) ? this.config.suggestionGroups.slice( 0, 3 ) : [];
		suggestionProviders.forEach( function ( provider ) {
			try {
				var group = provider( { form: self.form, config: self.config, query: self.query() } );
				if ( group && Array.isArray( group.items ) ) {
					groups.unshift( group );
				}
			} catch ( problem ) {
				// An unavailable optional provider cannot break ordinary search.
			}
		} );
		if ( ! groups.some( function ( group ) { return group && Array.isArray( group.items ) && group.items.length; } ) ) {
			return false;
		}
		this.suggesting = true;
		this.shown = null;
		this.list.textContent = '';
		this.options = [];
		this.active = -1;
		this.input.removeAttribute( 'aria-activedescendant' );
		this.suggestionClear.hidden = true;
		groups.slice( 0, 3 ).forEach( function ( group, groupIndex ) {
			if ( ! group || ! Array.isArray( group.items ) ) {
				return;
			}
			var box = make( 'div', 'arnsmesu-live-search__group' );
			var label = make( 'div', 'arnsmesu-live-search__group-label', String( group.label || '' ) );
			label.id = self.id + '-queries-' + groupIndex;
			box.setAttribute( 'role', 'group' );
			box.setAttribute( 'aria-labelledby', label.id );
			box.appendChild( label );
			group.items.slice( 0, 10 ).forEach( function ( item ) {
				var query = item && 'string' === typeof item.query ? item.query.trim().slice( 0, 200 ) : '';
				if ( ! query || query.length < self.config.minChars ) {
					return;
				}
				var option = make( 'a', 'arnsmesu-live-search__all', query );
				option.href = '#';
				option.setAttribute( 'data-search-query', query );
				self.addOption( option );
				box.appendChild( option );
			} );
			self.list.appendChild( box );
			if ( 'function' === typeof group.clear && group.clearLabel ) {
				self.suggestionClear.textContent = String( group.clearLabel );
				self.suggestionClear.hidden = false;
				self.suggestionClear.onclick = function () {
					try {
						group.clear();
					} catch ( problem ) {
						// Storage may become unavailable after the form opened.
					}
					self.close( false );
					self.input.focus();
					self.suggestions();
				};
			}
		} );
		if ( ! this.options.length ) {
			this.suggestionClear.hidden = true;
			return false;
		}
		if ( this.note ) {
			this.note.hidden = true;
		}
		this.empty.hidden = true;
		this.list.hidden = false;
		this.open();
		return true;
	};

	/** A query choice starts normal search, never navigation to a supplied URL. */
	LiveSearch.prototype.pickQuery = function ( option ) {
		var query = option.getAttribute( 'data-search-query' );
		if ( null === query ) {
			return false;
		}
		this.input.value = query;
		this.close( false );
		this.schedule( false );
		return true;
	};

	/** A completed query event is independent of the optional server-side report. */
	LiveSearch.prototype.done = function ( query, clicked ) {
		query = String( query || '' ).trim().slice( 0, 200 );
		if ( ! query || this.finishedQuery === query ) {
			return;
		}
		this.finishedQuery = query;
		this.form.dispatchEvent( new CustomEvent( 'arnvx:live-search-done', { bubbles: true, detail: { query: query, clicked: !! clicked } } ) );
	};

	/** Stops the request on its way and the "Searching…" announcement. */
	LiveSearch.prototype.abort = function () {
		if ( this.request ) {
			this.request.abort();
			this.request = null;
		}
		window.clearTimeout( this.searchingTimer );
		this.form.classList.remove( 'is-loading' );
	};

	/** Asks the server (or the page's copy of an earlier answer). */
	LiveSearch.prototype.search = function () {
		var self = this;
		var query = this.query();
		var url = new URL( this.config.endpoint, window.location.href );
		url.searchParams.set( 'q', query );
		url.searchParams.set( 'limit', String( this.config.limit ) );
		var key = url.toString();

		this.abort();
		if ( this.cache[ key ] ) {
			this.show( this.cache[ key ] );
			return;
		}

		var controller = window.AbortController ? new window.AbortController() : null;
		this.request = controller;
		this.searchingTimer = window.setTimeout( function () {
			self.form.classList.add( 'is-loading' );
			self.announce( self.config.i18n.searching );
		}, SEARCHING_DELAY );

		window.fetch( key, {
			credentials: 'same-origin',
			headers: { Accept: 'application/json' },
			signal: controller ? controller.signal : undefined,
		} ).then( function ( response ) {
			if ( ! response.ok ) {
				throw new Error( 'HTTP ' + response.status );
			}
			return response.json();
		} ).then( function ( data ) {
			if ( self.request !== controller ) {
				return;
			}
			self.abort();
			self.remember( key, data );
			// A slow answer is dropped when the field changed meanwhile.
			if ( self.query() === query ) {
				self.show( data );
			}
		} ).catch( function ( problem ) {
			if ( problem && 'AbortError' === problem.name ) {
				return;
			}
			self.abort();
			self.close();
		} );
	};

	/**
	 * Keeps an answer for the page, at most CACHE_SIZE of them.
	 *
	 * @param {string} key  Request address.
	 * @param {Object} data Answer.
	 */
	LiveSearch.prototype.remember = function ( key, data ) {
		this.cache[ key ] = data;
		this.cacheKeys.push( key );
		if ( this.cacheKeys.length > CACHE_SIZE ) {
			delete this.cache[ this.cacheKeys.shift() ];
		}
	};

	/**
	 * Draws an answer and announces its number of results.
	 *
	 * @param {Object} data Answer of the endpoint.
	 */
	LiveSearch.prototype.show = function ( data ) {
		var self = this;
		var i18n = this.config.i18n;
		var words = queryWords( this.query() );
		var groups = Array.isArray( data.groups ) ? data.groups : [];
		var count = 0;

		this.suggesting = false;
		this.suggestionClear.hidden = true;
		this.shown = data;
		this.list.textContent = '';
		this.options = [];
		this.active = -1;
		this.input.removeAttribute( 'aria-activedescendant' );

		groups.forEach( function ( group, groupIndex ) {
			var items = Array.isArray( group.items ) ? group.items : [];
			if ( ! items.length ) {
				return;
			}
			var box = make( 'div', 'arnsmesu-live-search__group' );
			var labelId = self.id + '-group-' + groupIndex;
			var label = make( 'div', 'arnsmesu-live-search__group-label', String( group.label || '' ) );
			label.id = labelId;
			label.setAttribute( 'role', 'presentation' );
			box.setAttribute( 'role', 'group' );
			box.setAttribute( 'aria-labelledby', labelId );
			box.appendChild( label );
			items.forEach( function ( item ) {
				box.appendChild( self.option( item, words ) );
				count += 1;
			} );
			self.list.appendChild( box );
		} );

		if ( count && data.all_url ) {
			var all = make( 'a', 'arnsmesu-live-search__all', i18n.allResults || '' );
			all.href = data.all_url;
			this.addOption( all );
			this.list.appendChild( all );
		}

		this.empty.hidden = 0 !== count;
		this.list.hidden = 0 === count;
		this.open();
		// results holds the translated text of each count the form can show (1 to the widget's limit).
		this.announce( 0 === count ? i18n.noResults : fill( i18n.results[ count ] || String( count ), count ) );
	};

	/**
	 * One result: a link with the option role.
	 *
	 * @param {Object}   item  Result of the endpoint.
	 * @param {string[]} words Words of the query.
	 * @return {HTMLAnchorElement}
	 */
	LiveSearch.prototype.option = function ( item, words ) {
		var link = make( 'a', 'arnsmesu-live-search__item arnsmesu-live-search__item--' + String( item.type || 'post' ) );
		var thumb = make( 'span', 'arnsmesu-live-search__thumb' );
		var body = make( 'span', 'arnsmesu-live-search__body' );
		var title = make( 'span', 'arnsmesu-live-search__title' );

		link.href = String( item.url || '#' );
		thumb.setAttribute( 'aria-hidden', 'true' );
		if ( item.image ) {
			var image = document.createElement( 'img' );
			image.src = String( item.image );
			image.alt = '';
			image.width = 48;
			image.height = 48;
			image.loading = 'lazy';
			image.decoding = 'async';
			thumb.appendChild( image );
		}
		writeHighlighted( title, String( item.title || '' ), words );
		body.appendChild( title );
		link.appendChild( thumb );
		link.appendChild( body );

		if ( item.price_html ) {
			var price = make( 'span', 'arnsmesu-live-search__price' );
			writePrice( price, item.price_html );
			link.appendChild( price );
		}
		this.addOption( link );
		return link;
	};

	/**
	 * Gives an element the option role and a place in the keyboard order.
	 *
	 * @param {HTMLElement} element Result or "All results" link.
	 */
	LiveSearch.prototype.addOption = function ( element ) {
		element.id = this.id + '-option-' + this.options.length;
		element.setAttribute( 'role', 'option' );
		element.setAttribute( 'aria-selected', 'false' );
		element.tabIndex = -1;
		this.options.push( element );
	};

	/**
	 * Says something in the status line.
	 *
	 * @param {string} text Announcement.
	 */
	LiveSearch.prototype.announce = function ( text ) {
		this.status.textContent = text || '';
	};

	/** Opens the panel. */
	LiveSearch.prototype.open = function () {
		this.panel.hidden = false;
		this.input.setAttribute( 'aria-expanded', 'true' );
		this.form.classList.add( 'is-open' );
	};

	/** Closes the panel. */
	LiveSearch.prototype.close = function () {
		this.setActive( -1 );
		this.panel.hidden = true;
		this.input.setAttribute( 'aria-expanded', 'false' );
		this.form.classList.remove( 'is-open' );
	};

	/**
	 * Makes a result the active one (-1: none).
	 *
	 * @param {number} index Position in this.options.
	 */
	LiveSearch.prototype.setActive = function ( index ) {
		if ( this.options[ this.active ] ) {
			this.options[ this.active ].setAttribute( 'aria-selected', 'false' );
		}
		this.active = index;
		var option = this.options[ index ];
		if ( ! option ) {
			this.input.removeAttribute( 'aria-activedescendant' );
			return;
		}
		option.setAttribute( 'aria-selected', 'true' );
		this.input.setAttribute( 'aria-activedescendant', option.id );
		if ( option.scrollIntoView ) {
			option.scrollIntoView( { block: 'nearest' } );
		}
	};

	/**
	 * Moves the active result, wrapping around at both ends.
	 *
	 * @param {number} step +1 or -1.
	 */
	LiveSearch.prototype.move = function ( step ) {
		var total = this.options.length;
		if ( ! total ) {
			return;
		}
		var next = this.active + step;
		if ( -1 === this.active && step < 0 ) {
			next = total - 1;
		}
		this.setActive( ( next + total ) % total );
	};

	/**
	 * The keys of the combobox.
	 *
	 * @param {KeyboardEvent} event Key event of the field.
	 */
	LiveSearch.prototype.keydown = function ( event ) {
		var isOpen = ! this.panel.hidden;
		switch ( event.key ) {
			case 'ArrowDown':
				event.preventDefault();
				if ( ! isOpen ) {
					this.schedule();
					return;
				}
				this.move( 1 );
				return;
			case 'ArrowUp':
				if ( isOpen ) {
					event.preventDefault();
					this.move( -1 );
				}
				return;
			case 'Home':
			case 'End':
				// Without an active result the keys move the caret in the field, as usual.
				if ( isOpen && -1 !== this.active ) {
					event.preventDefault();
					this.setActive( 'Home' === event.key ? 0 : this.options.length - 1 );
				}
				return;
			case 'Enter':
				if ( isOpen && this.options[ this.active ] ) {
					event.preventDefault();
					if ( ! this.pickQuery( this.options[ this.active ] ) ) {
						this.done( this.shown ? this.shown.query : this.query(), true );
						window.location.assign( this.options[ this.active ].href );
					}
				}
				return;
			case 'Escape':
				if ( isOpen ) {
					event.preventDefault();
					this.close();
					return;
				}
				if ( '' !== this.input.value ) {
					event.preventDefault();
					this.input.value = '';
					this.abort();
					this.announce( '' );
				}
				return;
			case 'Tab':
				this.close();
				return;
		}
	};

	/**
	 * Starts the live results of the forms in a part of the page; a form is
	 * started once, so calling it again (Elementor's editor) is safe.
	 *
	 * @param {ParentNode} [scope] Part of the page, the whole document by default.
	 */
	function scan( scope ) {
		var root = scope && scope.querySelectorAll ? scope : document;
		var found = Array.prototype.slice.call( root.querySelectorAll( SELECTOR ) );
		if ( root.matches && root.matches( SELECTOR ) ) {
			found.unshift( root );
		}
		found.forEach( function ( form ) {
			if ( 'ready' === form.getAttribute( 'data-arnsmesu-live-state' ) ) {
				return;
			}
			var config = readConfig( form );
			if ( ! config || ! form.querySelector( 'input[name="s"]' ) || ! window.fetch || ! window.URL ) {
				return;
			}
			form.setAttribute( 'data-arnsmesu-live-state', 'ready' );
			new LiveSearch( form, config ); // eslint-disable-line no-new
		} );
	}

	/** Widgets that Elementor draws later (its editor, popups) start when they are ready. */
	function watchElementor() {
		if ( ! window.elementorFrontend || ! window.elementorFrontend.hooks ) {
			return;
		}
		window.elementorFrontend.hooks.addAction( 'frontend/element_ready/arnsmesu-header-search.default', function ( $scope ) {
			scan( $scope && $scope[ 0 ] ? $scope[ 0 ] : $scope );
		} );
	}

	window.arnsmesuLiveSearch = {
		scan: scan,
		addSuggestions: function ( provider ) {
			if ( 'function' === typeof provider && suggestionProviders.indexOf( provider ) < 0 && suggestionProviders.length < 5 ) {
				suggestionProviders.push( provider );
			}
		}
	};
	window.addEventListener( 'elementor/frontend/init', watchElementor );
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			scan( document );
		}, { once: true } );
	} else {
		scan( document );
	}
}() );
