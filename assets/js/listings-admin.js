/**
 * Listings (VDX-F-072 b): the image, gallery and file fields of the listing field editor
 * (ARNSMESU_Listings_Meta_Box). Each field keeps the chosen attachment IDs, comma
 * separated, in its hidden input; the Media Library chooses them, a button removes one.
 */
( function () {
	'use strict';

	var texts = window.arnsmesuListingsAdmin || {};

	function removeLabel( name ) {
		return ( texts.remove || '%s' ).replace( '%s', name );
	}

	function makeItem( attachment, type ) {
		var item = document.createElement( 'li' );
		var remove = document.createElement( 'button' );
		var name = attachment.title || attachment.filename || String( attachment.id );

		item.className = 'arnsmesu-lst-media__item';
		item.setAttribute( 'data-id', String( attachment.id ) );
		if ( 'file' === type ) {
			var file = document.createElement( 'span' );
			file.className = 'arnsmesu-lst-media__file';
			file.textContent = attachment.filename || name;
			item.appendChild( file );
		} else {
			var image = document.createElement( 'img' );
			var sizes = attachment.sizes || {};
			image.src = sizes.thumbnail ? sizes.thumbnail.url : attachment.url;
			image.alt = attachment.alt || '';
			item.appendChild( image );
		}
		remove.type = 'button';
		remove.className = 'button-link arnsmesu-lst-media__remove';
		remove.setAttribute( 'data-arnsmesu-lst-remove', '' );
		remove.setAttribute( 'aria-label', removeLabel( name ) );
		remove.textContent = '×';
		item.appendChild( remove );
		return item;
	}

	function setUp( box ) {
		var type = box.getAttribute( 'data-arnsmesu-lst-media' );
		var input = box.querySelector( '[data-arnsmesu-lst-value]' );
		var list = box.querySelector( '[data-arnsmesu-lst-list]' );
		var pick = box.querySelector( '[data-arnsmesu-lst-pick]' );
		var frame = null;

		if ( ! input || ! list || ! pick ) {
			return;
		}

		function currentIds() {
			return input.value.split( ',' ).filter( function ( id ) {
				return '' !== id.trim();
			} );
		}

		function syncValue() {
			var ids = [];
			list.querySelectorAll( '[data-id]' ).forEach( function ( item ) {
				ids.push( item.getAttribute( 'data-id' ) );
			} );
			input.value = ids.join( ',' );
		}

		list.addEventListener( 'click', function ( event ) {
			var remove = event.target.closest( '[data-arnsmesu-lst-remove]' );
			if ( ! remove ) {
				return;
			}
			remove.closest( '[data-id]' ).remove();
			syncValue();
			pick.focus();
		} );

		if ( ! window.wp || ! window.wp.media ) {
			pick.disabled = true;
			return;
		}

		pick.addEventListener( 'click', function () {
			if ( ! frame ) {
				var title = texts.chooseFile;
				if ( 'gallery' === type ) {
					title = texts.chooseImages;
				} else if ( 'image' === type ) {
					title = texts.chooseImage;
				}
				frame = window.wp.media( {
					title: title,
					button: { text: texts.use },
					library: 'file' === type ? {} : { type: 'image' },
					multiple: 'gallery' === type ? 'add' : false
				} );
				frame.on( 'open', function () {
					var selection = frame.state().get( 'selection' );
					selection.reset();
					currentIds().forEach( function ( id ) {
						var attachment = window.wp.media.attachment( id );
						attachment.fetch();
						selection.add( attachment );
					} );
				} );
				frame.on( 'select', function () {
					var chosen = frame.state().get( 'selection' ).toJSON();
					if ( 'gallery' !== type ) {
						chosen = chosen.slice( 0, 1 );
					}
					list.textContent = '';
					chosen.forEach( function ( attachment ) {
						list.appendChild( makeItem( attachment, type ) );
					} );
					syncValue();
				} );
			}
			frame.open();
		} );
	}

	document.querySelectorAll( '[data-arnsmesu-lst-media]' ).forEach( setUp );
}() );
