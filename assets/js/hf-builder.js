/**
 * Site Utilities Header & Footer Builder — the editor screen.
 *
 *   top bar     name, status, device width of the preview, save
 *   sidebar     Structure (rows → columns → elements, drag elements between
 *               columns), Layout settings, Display rules; clicking an item
 *               opens its settings form, drawn from the PHP field schemas
 *   preview     the real site in a frame; every change is sent to the server
 *               as an unsaved preview model and the frame reloads
 *
 * The model mirrors ARNSMESU_HF_Model; the server sanitizes it on save.
 */
( function () {
	'use strict';

	var cfg = window.arnsmesuHfBuilder;
	var root = document.getElementById( 'arnsmesu-hf-builder' );
	if ( ! cfg || ! root ) {
		return;
	}
	var t = cfg.i18n;
	var schema = cfg.schema;
	var state = {
		id: cfg.layout.id,
		type: cfg.layout.type,
		title: cfg.layout.title,
		status: cfg.layout.status,
		model: clone( cfg.layout.model ),
		rules: clone( cfg.layout.rules ),
		tab: 'structure',
		selected: null,
		device: 'desktop',
		previewPage: '/',
		dirty: false
	};
	var previewKey = randomId( 20 );
	var previewTimer = null;
	var dragId = null;
	var ui = {};

	if ( ! state.model.aside ) {
		state.model.aside = [];
	}

	/* Helpers ------------------------------------------------------------ */

	function clone( value ) {
		return JSON.parse( JSON.stringify( value ) );
	}

	function randomId( length ) {
		var chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
		var out = '';
		for ( var i = 0; i < ( length || 8 ); i++ ) {
			out += chars.charAt( Math.floor( Math.random() * chars.length ) );
		}
		return out;
	}

	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text !== undefined && text !== null ) {
			node.textContent = text;
		}
		return node;
	}

	function button( label, className, onClick, title ) {
		var b = el( 'button', className || 'button', label );
		b.type = 'button';
		if ( title ) {
			b.title = title;
			b.setAttribute( 'aria-label', title );
		}
		b.addEventListener( 'click', onClick );
		return b;
	}

	function defaults( fields ) {
		var out = {};
		Object.keys( fields ).forEach( function ( key ) {
			out[ key ] = fields[ key ][ 2 ];
		} );
		return out;
	}

	/** A new element; in a header, wide elements start hidden on phones (ARNSMESU_HF_Model::MOBILE_HIDDEN). */
	function newElement( type ) {
		var hidden = state.type === 'header' && cfg.mobileHidden.indexOf( type ) !== -1 ? [ 'mobile' ] : [];
		return { id: randomId( 8 ), type: type, settings: defaults( schema.elements[ type ].fields ), hide_on: hidden };
	}

	function newColumn() {
		return { id: randomId( 8 ), settings: defaults( schema.column ), elements: [] };
	}

	function newRow() {
		var row = { id: randomId( 8 ), settings: defaults( schema.row ), hide_on: [], columns: [] };
		var count = state.type === 'header' ? 3 : 4;
		for ( var i = 0; i < count; i++ ) {
			row.columns.push( newColumn() );
		}
		if ( state.type === 'header' ) {
			row.columns[ 1 ].settings.width = 'fill';
			row.columns[ 1 ].settings.align = 'center';
			row.columns[ 2 ].settings.align = 'end';
		} else {
			row.settings.height_desktop = 0;
			row.settings.padding_y = 48;
			row.columns.forEach( function ( column ) {
				column.settings.stack = 1;
				column.settings.width = 'fill';
			} );
		}
		return row;
	}

	/** Where an element lives: { list, index } (columns and the logo block). */
	function findElement( id ) {
		var found = null;
		state.model.rows.forEach( function ( row ) {
			row.columns.forEach( function ( column ) {
				column.elements.forEach( function ( element, index ) {
					if ( element.id === id ) {
						found = { list: column.elements, index: index, element: element };
					}
				} );
			} );
		} );
		state.model.aside.forEach( function ( element, index ) {
			if ( element.id === id ) {
				found = { list: state.model.aside, index: index, element: element };
			}
		} );
		return found;
	}

	function findColumn( id ) {
		var found = null;
		state.model.rows.forEach( function ( row ) {
			row.columns.forEach( function ( column, index ) {
				if ( column.id === id ) {
					found = { row: row, index: index, column: column };
				}
			} );
		} );
		return found;
	}

	function findRow( id ) {
		var found = null;
		state.model.rows.forEach( function ( row, index ) {
			if ( row.id === id ) {
				found = { index: index, row: row };
			}
		} );
		return found;
	}

	function move( list, index, step ) {
		var target = index + step;
		if ( target < 0 || target >= list.length ) {
			return;
		}
		var item = list.splice( index, 1 )[ 0 ];
		list.splice( target, 0, item );
	}

	function changed( keepPanel ) {
		state.dirty = true;
		ui.save.disabled = false;
		if ( ! keepPanel ) {
			renderPanel();
		}
		schedulePreview();
	}

	/* Requests ----------------------------------------------------------- */

	function post( action, fields ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( fields ).forEach( function ( name ) {
			body.append( name, fields[ name ] );
		} );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json().catch( function () {
					return null;
				} );
			} )
			.then( function ( payload ) {
				if ( ! payload || ! payload.success ) {
					throw new Error( payload && payload.data && payload.data.message ? payload.data.message : t.failed );
				}
				return payload.data;
			} );
	}

	function schedulePreview() {
		window.clearTimeout( previewTimer );
		ui.status.textContent = t.previewing;
		previewTimer = window.setTimeout( refreshPreview, 450 );
	}

	/**
	 * Address of the previewed page. A path is read from the site's home address,
	 * so "/" and "/about/" stay inside a site installed in a sub-folder or on a
	 * multisite path (/pro/ → /pro/about/). A full address must be on this site.
	 */
	function previewAddress() {
		var home = new URL( cfg.homeUrl );
		var raw = String( state.previewPage || '' ).trim();
		var url;
		try {
			url = /^https?:\/\//i.test( raw ) ? new URL( raw ) : new URL( raw.replace( /^\/+/, '' ), home );
		} catch ( error ) {
			url = new URL( home );
		}
		if ( url.origin !== home.origin || url.pathname.indexOf( home.pathname ) !== 0 ) {
			url = new URL( home );
		}
		url.searchParams.set( cfg.previewArg, previewKey );
		url.searchParams.set( 't', String( Date.now() ) );
		return url.toString();
	}

	function refreshPreview() {
		post( 'arnsmesu_hf_preview', { key: previewKey, type: state.type, model: JSON.stringify( state.model ) } )
			.then( function () {
				ui.frame.src = previewAddress();
			} )
			.catch( function ( problem ) {
				ui.status.textContent = problem.message;
			} );
	}

	function save() {
		ui.save.disabled = true;
		ui.status.textContent = t.saving;
		post( 'arnsmesu_hf_save', {
			id: state.id,
			type: state.type,
			title: state.title,
			status: state.status,
			model: JSON.stringify( state.model ),
			rules: JSON.stringify( state.rules )
		} )
			.then( function ( data ) {
				state.id = data.id;
				state.model = data.model;
				state.rules = data.rules;
				if ( ! state.model.aside ) {
					state.model.aside = [];
				}
				state.dirty = false;
				ui.status.textContent = t.saved;
				window.history.replaceState( null, '', cfg.editUrl.replace( /layout=0/, 'layout=' + data.id ) );
				renderPanel();
			} )
			.catch( function ( problem ) {
				ui.save.disabled = false;
				ui.status.textContent = problem.message;
			} );
	}

	/* Fields ------------------------------------------------------------- */

	/**
	 * One form control for a schema field; onChange gets the new value. A field's sixth
	 * part is a note (ARNSMESU_HF_Admin::multilingual_fields()): help text under the
	 * control, and whether the control is off.
	 */
	function field( key, def, value, onChange ) {
		var type = def[ 0 ];
		var extra = def[ 3 ] || {};
		var wrap = el( 'div', 'arnsmesu-hfb-field is-' + type );
		var label = el( 'label', 'arnsmesu-hfb-field__label', def[ 1 ] );
		var id = 'arnsmesu-hfb-' + randomId( 6 );
		label.htmlFor = id;
		var control;

		if ( type === 'toggle' ) {
			control = el( 'input' );
			control.type = 'checkbox';
			control.checked = !! Number( value );
			control.addEventListener( 'change', function () {
				onChange( control.checked ? 1 : 0 );
			} );
			control.id = id;
			label.prepend( control );
			wrap.appendChild( label );
			return wrap;
		}

		wrap.appendChild( label );
		if ( type === 'select' || type === 'menu' ) {
			control = el( 'select' );
			var options = type === 'menu' ? cfg.menus : extra;
			Object.keys( options ).forEach( function ( optionValue ) {
				var option = el( 'option', '', options[ optionValue ] );
				option.value = optionValue;
				option.selected = String( value ) === String( optionValue );
				control.appendChild( option );
			} );
			control.addEventListener( 'change', function () {
				onChange( type === 'menu' ? Number( control.value ) : control.value );
			} );
		} else if ( type === 'location' ) {
			control = locationControl( value, onChange );
		} else if ( type === 'textarea' ) {
			control = el( 'textarea' );
			control.rows = 4;
			control.value = value || '';
			control.addEventListener( 'input', function () {
				onChange( control.value );
			} );
		} else if ( type === 'number' ) {
			control = el( 'input' );
			control.type = 'number';
			control.min = extra[ 0 ];
			control.max = extra[ 1 ];
			control.value = value;
			control.addEventListener( 'input', function () {
				if ( control.value !== '' ) {
					onChange( Number( control.value ) );
				}
			} );
		} else if ( type === 'color' ) {
			control = colorControl( value, onChange );
		} else if ( type === 'media' ) {
			control = mediaControl( value, onChange );
		} else {
			control = el( 'input' );
			control.type = type === 'url' ? 'url' : 'text';
			control.value = value || '';
			control.addEventListener( 'input', function () {
				onChange( control.value );
			} );
		}
		control.id = id;
		wrap.appendChild( control );
		var note = def[ 5 ];
		if ( note ) {
			control.disabled = !! note.disabled;
			wrap.appendChild( el( 'p', 'description', note.help ) );
		}
		if ( type === 'location' && cfg.locationMenus ) {
			wrap.appendChild( locationMenus( control ) );
		}
		if ( type === 'menu' ) {
			wrap.appendChild( menuLink( control ) );
		}
		return wrap;
	}

	/**
	 * Under the menu field: the chosen menu on Appearance → Menus, or the menu
	 * locations while the field shows the menu of the main location (0). A new tab,
	 * so the layout being edited stays open.
	 */
	function menuLink( select ) {
		var box = el( 'p', 'description' );
		var link = el( 'a' );
		var text = el( 'span' );
		link.target = '_blank';
		link.rel = 'noopener';
		link.appendChild( text );
		link.appendChild( el( 'span', 'screen-reader-text', ' ' + t.newTab ) );
		box.appendChild( link );

		function draw() {
			var menu = Number( select.value );
			link.href = cfg.menusUrl + ( menu ? '?action=edit&menu=' + menu : '?action=locations' );
			text.textContent = menu ? t.editMenu : t.manageMenus;
		}

		select.addEventListener( 'change', draw );
		draw();
		return box;
	}

	/**
	 * A theme menu location, in groups: the theme's and the plugin's own
	 * (cfg.locations). A saved location that is not in the list (the location of
	 * another theme) stays listed.
	 */
	function locationControl( value, onChange ) {
		var control = el( 'select' );
		var found = false;
		cfg.locations.forEach( function ( group ) {
			var parent = el( 'optgroup' );
			parent.label = group[ 0 ];
			group[ 1 ].forEach( function ( pair ) {
				var option = el( 'option', '', pair[ 1 ] );
				option.value = pair[ 0 ];
				option.selected = String( value ) === pair[ 0 ];
				found = found || option.selected;
				parent.appendChild( option );
			} );
			control.appendChild( parent );
		} );
		if ( ! found && value ) {
			var kept = el( 'option', '', String( value ) );
			kept.value = String( value );
			kept.selected = true;
			control.appendChild( kept );
		}
		control.addEventListener( 'change', function () {
			onChange( control.value );
		} );
		return control;
	}

	/**
	 * Under the theme menu location while WPML or Polylang runs: the menu that the
	 * plugin gives the chosen location in each language (cfg.locationMenus); a
	 * language without one ('') shows the default language's menu, and none shows
	 * while the location has no menu in the default language either (false).
	 */
	function locationMenus( select ) {
		var box = el( 'div', 'description arnsmesu-hfb-location-menus' );

		function draw() {
			box.textContent = t.locationNow;
			var list = el( 'ul' );
			( cfg.locationMenus[ select.value ] || [] ).forEach( function ( entry ) {
				var item = el( 'li' );
				// Names in their own language and direction, so an Arabic line keeps "language: menu".
				var language = el( 'span', '', entry[ 0 ] );
				language.lang = entry[ 1 ];
				language.dir = 'auto';
				item.appendChild( language );
				item.appendChild( document.createTextNode( ': ' ) );
				if ( entry[ 2 ] ) {
					var menu = el( 'span', '', entry[ 2 ] );
					menu.lang = entry[ 1 ];
					menu.dir = 'auto';
					item.appendChild( menu );
				} else {
					item.appendChild( document.createTextNode( entry[ 2 ] === '' ? t.locationNoMenu : t.locationEmpty ) );
				}
				list.appendChild( item );
			} );
			box.appendChild( list );
		}

		select.addEventListener( 'change', draw );
		draw();
		return box;
	}

	/** Design color tokens, or a custom color (picker + text). */
	function colorControl( value, onChange ) {
		var box = el( 'div', 'arnsmesu-hfb-color' );
		var select = el( 'select' );
		var picker = el( 'input' );
		var text = el( 'input' );
		picker.type = 'color';
		text.type = 'text';
		text.placeholder = '#1f2937';
		var none = el( 'option', '', '—' );
		none.value = '';
		select.appendChild( none );
		Object.keys( cfg.tokens ).forEach( function ( token ) {
			var option = el( 'option', '', cfg.tokens[ token ] );
			option.value = token;
			select.appendChild( option );
		} );
		var custom = el( 'option', '', t.custom );
		custom.value = '__custom';
		select.appendChild( custom );

		function sync( current ) {
			var isToken = current === '' || Object.prototype.hasOwnProperty.call( cfg.tokens, current );
			select.value = isToken ? current : '__custom';
			text.hidden = isToken;
			picker.hidden = isToken;
			text.value = isToken ? '' : current;
			if ( /^#[0-9a-f]{6}$/i.test( current ) ) {
				picker.value = current;
			}
		}
		select.addEventListener( 'change', function () {
			if ( select.value === '__custom' ) {
				text.hidden = false;
				picker.hidden = false;
				return;
			}
			onChange( select.value );
			sync( select.value );
		} );
		picker.addEventListener( 'input', function () {
			text.value = picker.value;
			onChange( picker.value );
		} );
		text.addEventListener( 'input', function () {
			onChange( text.value.trim() );
		} );
		box.appendChild( select );
		box.appendChild( picker );
		box.appendChild( text );
		sync( value || '' );
		return box;
	}

	function mediaControl( value, onChange ) {
		var box = el( 'div', 'arnsmesu-hfb-media' );
		var info = el( 'span', 'arnsmesu-hfb-media__info', value ? '#' + value : '' );
		box.appendChild( button( t.chooseImage, 'button', function () {
			if ( ! window.wp || ! wp.media ) {
				return;
			}
			var frame = wp.media( { title: t.chooseImage, multiple: false, library: { type: 'image' } } );
			frame.on( 'select', function () {
				var attachment = frame.state().get( 'selection' ).first().toJSON();
				info.textContent = attachment.filename || '#' + attachment.id;
				onChange( attachment.id );
			} );
			frame.open();
		} ) );
		box.appendChild( button( t.removeImage, 'button-link', function () {
			info.textContent = '';
			onChange( 0 );
		} ) );
		box.appendChild( info );
		return box;
	}

	/**
	 * Form of a settings object; every change updates the object and the preview.
	 * A field with a condition (its fifth part, field => value) shows only while
	 * the other fields have those values: the menu with "A menu", the theme menu
	 * location with "Theme menu location".
	 */
	function form( fields, settings ) {
		var box = el( 'div', 'arnsmesu-hfb-form' );
		var conditional = [];

		function refresh() {
			conditional.forEach( function ( item ) {
				item.wrap.hidden = Object.keys( item.condition ).some( function ( name ) {
					return String( settings[ name ] ) !== String( item.condition[ name ] );
				} );
			} );
		}

		Object.keys( fields ).forEach( function ( key ) {
			var wrap = field( key, fields[ key ], settings[ key ], function ( value ) {
				settings[ key ] = value;
				refresh();
				changed( true );
			} );
			if ( fields[ key ][ 4 ] ) {
				conditional.push( { wrap: wrap, condition: fields[ key ][ 4 ] } );
			}
			box.appendChild( wrap );
		} );
		refresh();
		return box;
	}

	function devicesForm( item ) {
		var box = el( 'fieldset', 'arnsmesu-hfb-devices' );
		box.appendChild( el( 'legend', '', t.hideOn ) );
		[ 'desktop', 'tablet', 'mobile' ].forEach( function ( device ) {
			var label = el( 'label' );
			var check = el( 'input' );
			check.type = 'checkbox';
			check.checked = item.hide_on.indexOf( device ) !== -1;
			check.addEventListener( 'change', function () {
				item.hide_on = item.hide_on.filter( function ( d ) {
					return d !== device;
				} );
				if ( check.checked ) {
					item.hide_on.push( device );
				}
				changed( true );
			} );
			label.appendChild( check );
			label.appendChild( document.createTextNode( ' ' + t[ device ] ) );
			box.appendChild( label );
		} );
		return box;
	}

	/* Panels ------------------------------------------------------------- */

	function renderPanel() {
		ui.panel.textContent = '';
		ui.tabs.querySelectorAll( 'button' ).forEach( function ( tab ) {
			tab.classList.toggle( 'is-active', tab.getAttribute( 'data-tab' ) === state.tab );
		} );
		if ( state.tab === 'layout' ) {
			ui.panel.appendChild( form( schema.layout, state.model.settings ) );
			return;
		}
		if ( state.tab === 'rules' ) {
			renderRules();
			return;
		}
		if ( state.selected ) {
			renderSelected();
			return;
		}
		renderStructure();
	}

	function renderSelected() {
		var sel = state.selected;
		var title;
		var body;
		ui.panel.appendChild( button( t.back, 'button-link arnsmesu-hfb-back', function () {
			state.selected = null;
			renderPanel();
		} ) );
		if ( sel.kind === 'element' ) {
			var found = findElement( sel.id );
			if ( ! found ) {
				state.selected = null;
				renderPanel();
				return;
			}
			title = schema.elements[ found.element.type ].label;
			body = form( schema.elements[ found.element.type ].fields, found.element.settings );
			body.appendChild( devicesForm( found.element ) );
		} else if ( sel.kind === 'column' ) {
			var column = findColumn( sel.id );
			title = t.column;
			body = form( schema.column, column.column.settings );
		} else {
			var row = findRow( sel.id );
			title = t.row + ' ' + ( row.index + 1 );
			body = form( schema.row, row.row.settings );
			body.appendChild( devicesForm( row.row ) );
		}
		ui.panel.appendChild( el( 'h3', 'arnsmesu-hfb-panel__title', title ) );
		ui.panel.appendChild( body );
	}

	function elementChip( element, list, index ) {
		var chip = el( 'div', 'arnsmesu-hfb-chip' );
		chip.draggable = true;
		chip.setAttribute( 'data-element', element.id );
		chip.title = t.drag;
		var name = el( 'button', 'arnsmesu-hfb-chip__name', schema.elements[ element.type ] ? schema.elements[ element.type ].label : element.type );
		name.type = 'button';
		name.addEventListener( 'click', function () {
			state.selected = { kind: 'element', id: element.id };
			renderPanel();
		} );
		chip.appendChild( name );
		if ( element.hide_on.length ) {
			chip.appendChild( el( 'span', 'arnsmesu-hfb-chip__hide', element.hide_on.map( function ( d ) {
				return t[ d ].charAt( 0 );
			} ).join( '' ) ) );
		}
		chip.appendChild( button( '⧉', 'arnsmesu-hfb-icon', function () {
			if ( list.length >= cfg.limits.elements ) {
				return;
			}
			var copy = clone( element );
			copy.id = randomId( 8 );
			list.splice( index + 1, 0, copy );
			changed();
		}, t.duplicate ) );
		chip.appendChild( button( '×', 'arnsmesu-hfb-icon is-danger', function () {
			list.splice( index, 1 );
			changed();
		}, t.remove ) );
		chip.addEventListener( 'dragstart', function ( event ) {
			dragId = element.id;
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData( 'text/plain', element.id );
			chip.classList.add( 'is-dragging' );
		} );
		chip.addEventListener( 'dragend', function () {
			dragId = null;
			chip.classList.remove( 'is-dragging' );
		} );
		return chip;
	}

	/** A drop zone that holds elements (a column or the logo block). */
	function elementList( list, className ) {
		var zone = el( 'div', 'arnsmesu-hfb-zone ' + ( className || '' ) );
		if ( ! list.length ) {
			zone.appendChild( el( 'p', 'arnsmesu-hfb-zone__empty', t.empty ) );
		}
		list.forEach( function ( element, index ) {
			zone.appendChild( elementChip( element, list, index ) );
		} );
		zone.addEventListener( 'dragover', function ( event ) {
			if ( dragId ) {
				event.preventDefault();
				zone.classList.add( 'is-over' );
			}
		} );
		zone.addEventListener( 'dragleave', function () {
			zone.classList.remove( 'is-over' );
		} );
		zone.addEventListener( 'drop', function ( event ) {
			event.preventDefault();
			zone.classList.remove( 'is-over' );
			var from = dragId ? findElement( dragId ) : null;
			if ( ! from || ( from.list !== list && list.length >= cfg.limits.elements ) ) {
				return;
			}
			// The drop position: before the first chip whose middle is below the pointer.
			var chips = Array.prototype.slice.call( zone.querySelectorAll( '.arnsmesu-hfb-chip' ) );
			var target = chips.length;
			for ( var i = 0; i < chips.length; i++ ) {
				var box = chips[ i ].getBoundingClientRect();
				if ( event.clientY < box.top + box.height / 2 ) {
					target = i;
					break;
				}
			}
			var element = from.list.splice( from.index, 1 )[ 0 ];
			if ( from.list === list && from.index < target ) {
				target--;
			}
			list.splice( target, 0, element );
			changed();
		} );
		var add = el( 'select', 'arnsmesu-hfb-add' );
		add.appendChild( el( 'option', '', t.addElement ) );
		add.firstChild.value = '';
		Object.keys( schema.elements ).forEach( function ( type ) {
			var option = el( 'option', '', schema.elements[ type ].label );
			option.value = type;
			add.appendChild( option );
		} );
		add.addEventListener( 'change', function () {
			if ( add.value && list.length < cfg.limits.elements ) {
				var element = newElement( add.value );
				list.push( element );
				state.selected = { kind: 'element', id: element.id };
				changed();
			}
		} );
		zone.appendChild( add );
		return zone;
	}

	function renderStructure() {
		if ( state.type === 'header' && Number( state.model.settings.aside ) ) {
			var aside = el( 'section', 'arnsmesu-hfb-row is-aside' );
			aside.appendChild( el( 'header', 'arnsmesu-hfb-row__head', t.aside ) );
			aside.appendChild( elementList( state.model.aside, 'is-aside' ) );
			ui.panel.appendChild( aside );
		}
		state.model.rows.forEach( function ( row, rowIndex ) {
			var box = el( 'section', 'arnsmesu-hfb-row' );
			var head = el( 'header', 'arnsmesu-hfb-row__head' );
			var name = button( t.row + ' ' + ( rowIndex + 1 ), 'arnsmesu-hfb-row__name', function () {
				state.selected = { kind: 'row', id: row.id };
				renderPanel();
			}, t.settings );
			head.appendChild( name );
			head.appendChild( button( '↑', 'arnsmesu-hfb-icon', function () {
				move( state.model.rows, rowIndex, -1 );
				changed();
			}, t.moveUp ) );
			head.appendChild( button( '↓', 'arnsmesu-hfb-icon', function () {
				move( state.model.rows, rowIndex, 1 );
				changed();
			}, t.moveDown ) );
			head.appendChild( button( '⧉', 'arnsmesu-hfb-icon', function () {
				if ( state.model.rows.length >= cfg.limits.rows ) {
					return;
				}
				var copy = clone( row );
				copy.id = randomId( 8 );
				copy.columns.forEach( function ( column ) {
					column.id = randomId( 8 );
					column.elements.forEach( function ( element ) {
						element.id = randomId( 8 );
					} );
				} );
				state.model.rows.splice( rowIndex + 1, 0, copy );
				changed();
			}, t.duplicate ) );
			head.appendChild( button( '×', 'arnsmesu-hfb-icon is-danger', function () {
				if ( window.confirm( t.confirmRemove ) ) {
					state.model.rows.splice( rowIndex, 1 );
					changed();
				}
			}, t.remove ) );
			box.appendChild( head );

			var columns = el( 'div', 'arnsmesu-hfb-columns' );
			row.columns.forEach( function ( column, columnIndex ) {
				var col = el( 'div', 'arnsmesu-hfb-col' );
				var colHead = el( 'div', 'arnsmesu-hfb-col__head' );
				colHead.appendChild( button( t.column + ' ' + ( columnIndex + 1 ), 'arnsmesu-hfb-col__name', function () {
					state.selected = { kind: 'column', id: column.id };
					renderPanel();
				}, t.settings ) );
				colHead.appendChild( button( '↑', 'arnsmesu-hfb-icon', function () {
					move( row.columns, columnIndex, -1 );
					changed();
				}, t.moveUp ) );
				colHead.appendChild( button( '↓', 'arnsmesu-hfb-icon', function () {
					move( row.columns, columnIndex, 1 );
					changed();
				}, t.moveDown ) );
				colHead.appendChild( button( '×', 'arnsmesu-hfb-icon is-danger', function () {
					if ( window.confirm( t.confirmRemove ) ) {
						row.columns.splice( columnIndex, 1 );
						changed();
					}
				}, t.remove ) );
				col.appendChild( colHead );
				col.appendChild( elementList( column.elements ) );
				columns.appendChild( col );
			} );
			box.appendChild( columns );
			if ( row.columns.length < cfg.limits.columns ) {
				box.appendChild( button( t.addColumn, 'button-link arnsmesu-hfb-addcol', function () {
					row.columns.push( newColumn() );
					changed();
				} ) );
			}
			ui.panel.appendChild( box );
		} );
		if ( state.model.rows.length < cfg.limits.rows ) {
			ui.panel.appendChild( button( t.addRow, 'button arnsmesu-hfb-addrow', function () {
				state.model.rows.push( newRow() );
				changed();
			} ) );
		}
	}

	/* Display rules ------------------------------------------------------ */

	function ruleList( listName, title ) {
		var box = el( 'fieldset', 'arnsmesu-hfb-rules' );
		box.appendChild( el( 'legend', '', title ) );
		var list = state.rules[ listName ];
		Object.keys( cfg.ruleChoices ).forEach( function ( rule ) {
			var label = el( 'label' );
			var check = el( 'input' );
			check.type = 'checkbox';
			check.checked = list.indexOf( rule ) !== -1;
			check.addEventListener( 'change', function () {
				state.rules[ listName ] = state.rules[ listName ].filter( function ( r ) {
					return r !== rule;
				} );
				if ( check.checked ) {
					state.rules[ listName ].push( rule );
				}
				state.dirty = true;
				ui.save.disabled = false;
			} );
			label.appendChild( check );
			label.appendChild( document.createTextNode( ' ' + cfg.ruleChoices[ rule ] ) );
			box.appendChild( label );
		} );
		// Single pages and terms with the condition picker (searched by name or "#ID"); saved as before, post:<ID> and term:<ID>.
		[ [ 'post', 'hf_post', t.ids ], [ 'term', 'hf_term', t.terms ] ].forEach( function ( pair ) {
			var prefix = pair[ 0 ] + ':';
			var values = list.filter( function ( r ) {
				return r.indexOf( prefix ) === 0;
			} ).map( function ( r ) {
				return r.slice( prefix.length );
			} );
			var names = {};
			values.forEach( function ( value ) {
				names[ value ] = cfg.ruleNames[ prefix + value ];
			} );
			var picker = window.arnsmesuConditionPicker.create( {
				type: 'header-footer',
				kind: pair[ 1 ],
				values: values,
				names: names,
				label: pair[ 2 ],
				onChange: function ( picked, items ) {
					// The names stay known when the panel draws the rules again.
					items.forEach( function ( item ) {
						cfg.ruleNames[ prefix + item.value ] = item;
					} );
					state.rules[ listName ] = state.rules[ listName ].filter( function ( r ) {
						return r.indexOf( prefix ) !== 0;
					} ).concat( picked.map( function ( id ) {
						return prefix + id;
					} ) );
					state.dirty = true;
					ui.save.disabled = false;
				}
			} );
			box.appendChild( el( 'span', 'arnsmesu-hfb-field__label', pair[ 2 ] ) );
			box.appendChild( picker.element );
		} );
		return box;
	}

	function renderRules() {
		ui.panel.appendChild( ruleList( 'include', t.include ) );
		ui.panel.appendChild( ruleList( 'exclude', t.exclude ) );
	}

	/* Shell -------------------------------------------------------------- */

	function setDevice( device ) {
		state.device = device;
		ui.devices.querySelectorAll( 'button' ).forEach( function ( b ) {
			b.classList.toggle( 'is-active', b.getAttribute( 'data-device' ) === device );
		} );
		ui.stage.setAttribute( 'data-device', device );
	}

	function renderShell() {
		root.textContent = '';
		var bar = el( 'div', 'arnsmesu-hfb-bar' );
		var back = el( 'a', 'arnsmesu-hfb-bar__back', '←' );
		back.href = cfg.listUrl;
		back.setAttribute( 'aria-label', t.back );
		bar.appendChild( back );
		var title = el( 'input', 'arnsmesu-hfb-bar__title' );
		title.type = 'text';
		title.value = state.title;
		title.setAttribute( 'aria-label', t.title );
		title.addEventListener( 'input', function () {
			state.title = title.value;
			state.dirty = true;
			ui.save.disabled = false;
		} );
		bar.appendChild( title );
		bar.appendChild( el( 'span', 'arnsmesu-hfb-bar__type', state.type === 'footer' ? 'Footer' : 'Header' ) );

		ui.devices = el( 'div', 'arnsmesu-hfb-devices-bar' );
		[ 'desktop', 'tablet', 'mobile' ].forEach( function ( device ) {
			var b = button( t[ device ], 'arnsmesu-hfb-device', function () {
				setDevice( device );
			} );
			b.setAttribute( 'data-device', device );
			ui.devices.appendChild( b );
		} );
		bar.appendChild( ui.devices );

		var page = el( 'input', 'arnsmesu-hfb-bar__page' );
		page.type = 'text';
		page.value = state.previewPage;
		page.placeholder = '/';
		page.title = t.previewPage;
		page.setAttribute( 'aria-label', t.previewPage );
		page.addEventListener( 'change', function () {
			state.previewPage = page.value.trim() || '/';
			refreshPreview();
		} );
		bar.appendChild( page );

		var status = el( 'select', 'arnsmesu-hfb-bar__status' );
		[ [ 'publish', t.published ], [ 'draft', t.draft ] ].forEach( function ( pair ) {
			var option = el( 'option', '', pair[ 1 ] );
			option.value = pair[ 0 ];
			option.selected = state.status === pair[ 0 ];
			status.appendChild( option );
		} );
		status.addEventListener( 'change', function () {
			state.status = status.value;
			state.dirty = true;
			ui.save.disabled = false;
		} );
		bar.appendChild( status );
		ui.status = el( 'span', 'arnsmesu-hfb-bar__msg' );
		ui.status.setAttribute( 'role', 'status' );
		bar.appendChild( ui.status );
		ui.save = button( t.save, 'button button-primary', save );
		ui.save.disabled = state.id !== 0;
		bar.appendChild( ui.save );
		root.appendChild( bar );

		var body = el( 'div', 'arnsmesu-hfb-body' );
		var side = el( 'aside', 'arnsmesu-hfb-side' );
		ui.tabs = el( 'nav', 'arnsmesu-hfb-tabs' );
		[ [ 'structure', t.structure ], [ 'layout', t.layout ], [ 'rules', t.rules ] ].forEach( function ( pair ) {
			var tab = button( pair[ 1 ], 'arnsmesu-hfb-tab', function () {
				state.tab = pair[ 0 ];
				state.selected = null;
				renderPanel();
			} );
			tab.setAttribute( 'data-tab', pair[ 0 ] );
			ui.tabs.appendChild( tab );
		} );
		side.appendChild( ui.tabs );
		ui.panel = el( 'div', 'arnsmesu-hfb-panel' );
		side.appendChild( ui.panel );
		body.appendChild( side );

		ui.stage = el( 'div', 'arnsmesu-hfb-stage' );
		ui.frame = el( 'iframe', 'arnsmesu-hfb-frame' );
		ui.frame.title = 'Preview';
		ui.frame.addEventListener( 'load', function () {
			ui.status.textContent = state.dirty ? t.unsaved : '';
			// A footer is at the bottom of the page: show it.
			if ( state.type === 'footer' ) {
				try {
					var doc = ui.frame.contentDocument;
					ui.frame.contentWindow.scrollTo( 0, doc.documentElement.scrollHeight );
				} catch ( error ) {
					// Another origin: the frame stays at the top.
				}
			}
		} );
		ui.stage.appendChild( ui.frame );
		body.appendChild( ui.stage );
		root.appendChild( body );

		setDevice( 'desktop' );
		renderPanel();
		refreshPreview();
	}

	window.addEventListener( 'beforeunload', function ( event ) {
		if ( state.dirty ) {
			event.preventDefault();
			event.returnValue = t.unsaved;
		}
	} );

	renderShell();
}() );
