( function () {
	'use strict';

	var root = document.querySelector( '[data-arnsmesu-preview]' );
	if ( ! root || ! window.arnsmesuPreview ) {
		return;
	}
	var list = root.querySelector( '[data-arnsmesu-preview-list]' );
	var fresh = root.querySelector( '[data-arnsmesu-preview-new]' );
	var urlField = root.querySelector( '[data-arnsmesu-preview-url]' );
	var error = root.querySelector( '[data-arnsmesu-preview-error]' );

	function showError( message ) {
		error.textContent = message || '';
		error.hidden = ! message;
	}

	function send( fields ) {
		var body = new FormData();
		body.append( 'action', 'arnsmesu_preview_links' );
		body.append( 'nonce', window.arnsmesuPreview.nonce );
		body.append( 'post_id', root.getAttribute( 'data-post-id' ) );
		Object.keys( fields ).forEach( function ( key ) {
			body.append( key, fields[ key ] );
		} );
		return fetch( window.arnsmesuPreview.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( payload ) {
				if ( ! payload || ! payload.success ) {
					throw new Error( payload && payload.data && payload.data.message ? payload.data.message : window.arnsmesuPreview.failed );
				}
				// The list HTML is built and escaped by the server; it is parsed in an inert document and its nodes moved in.
				var parsed = new DOMParser().parseFromString( payload.data.html, 'text/html' );
				list.replaceChildren.apply( list, Array.from( parsed.body.childNodes ) );
				showError( '' );
				return payload.data;
			} )
			.catch( function ( problem ) {
				showError( problem.message || window.arnsmesuPreview.failed );
				return null;
			} );
	}

	root.querySelector( '[data-arnsmesu-preview-create]' ).addEventListener( 'click', function () {
		var hours = root.querySelector( '[data-arnsmesu-preview-hours]' ).value;
		send( { 'do': 'create', hours: hours } ).then( function ( data ) {
			if ( data && data.url ) {
				urlField.value = data.url;
				fresh.hidden = false;
				urlField.focus();
				urlField.select();
			}
		} );
	} );

	root.querySelector( '[data-arnsmesu-preview-copy]' ).addEventListener( 'click', function ( event ) {
		var button = event.currentTarget;
		var original = button.textContent;
		urlField.select();
		var done = function () {
			button.textContent = window.arnsmesuPreview.copied;
			window.setTimeout( function () {
				button.textContent = original;
			}, 1500 );
		};
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( urlField.value ).then( done );
		} else {
			document.execCommand( 'copy' );
			done();
		}
	} );

	list.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-arnsmesu-preview-revoke]' );
		var item = button ? button.closest( 'li' ) : null;
		if ( item ) {
			send( { 'do': 'revoke', id: item.getAttribute( 'data-id' ) } );
		}
	} );
}() );
