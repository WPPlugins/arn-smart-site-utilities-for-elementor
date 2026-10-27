( function () {
	'use strict';

	var root = document.querySelector( '[data-arnsmesu-notes]' );
	if ( ! root || ! window.arnsmesuNotes ) {
		return;
	}
	var list = root.querySelector( '[data-arnsmesu-note-list]' );
	var form = root.querySelector( '[data-arnsmesu-note-form]' );
	var error = root.querySelector( '[data-arnsmesu-note-error]' );

	function showError( message ) {
		error.textContent = message || '';
		error.hidden = ! message;
	}

	function send( fields ) {
		var body = new FormData();
		body.append( 'action', 'arnsmesu_notes' );
		body.append( 'nonce', window.arnsmesuNotes.nonce );
		Object.keys( fields ).forEach( function ( key ) {
			body.append( key, fields[ key ] );
		} );
		return fetch( window.arnsmesuNotes.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( payload ) {
				if ( ! payload || ! payload.success ) {
					throw new Error( payload && payload.data && payload.data.message ? payload.data.message : window.arnsmesuNotes.failed );
				}
				// The list HTML is built and escaped by the server; it is parsed in an inert document and its nodes moved in.
				var parsed = new DOMParser().parseFromString( payload.data.html, 'text/html' );
				list.replaceChildren.apply( list, Array.from( parsed.body.childNodes ) );
				showError( '' );
			} )
			.catch( function ( problem ) {
				showError( problem.message || window.arnsmesuNotes.failed );
			} );
	}

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		var data = new FormData( form );
		send( { 'do': 'add', text: data.get( 'text' ), color: data.get( 'color' ), 'for': data.get( 'for' ) } ).then( function () {
			if ( ! error.hidden ) {
				return;
			}
			form.elements.text.value = '';
		} );
	} );

	list.addEventListener( 'change', function ( event ) {
		var box = event.target.closest( '[data-arnsmesu-note-toggle]' );
		var note = box ? box.closest( '.arnsmesu-note' ) : null;
		if ( note ) {
			send( { 'do': 'toggle', id: note.getAttribute( 'data-id' ), done: box.checked ? 1 : 0 } );
		}
	} );

	list.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-arnsmesu-note-delete]' );
		var note = button ? button.closest( '.arnsmesu-note' ) : null;
		if ( note && window.confirm( window.arnsmesuNotes.confirm ) ) {
			send( { 'do': 'delete', id: note.getAttribute( 'data-id' ) } );
		}
	} );
}() );
