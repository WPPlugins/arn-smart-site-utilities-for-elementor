/**
 * Product Identifiers: fills the plugin's Quick Edit fields on the Products
 * list with the values of the product being edited.
 * Data: window.arnsmesuQuickEdit (product ID → field key → value).
 */
( function () {
	'use strict';

	var values = window.arnsmesuQuickEdit;
	if ( ! values || 'undefined' === typeof inlineEditPost ) {
		return;
	}
	var wpInlineEdit = inlineEditPost.edit;
	inlineEditPost.edit = function ( id ) {
		wpInlineEdit.apply( this, arguments );
		var postId = ( 'object' === typeof id ) ? parseInt( this.getId( id ), 10 ) : parseInt( id, 10 );
		if ( ! postId || ! values[ postId ] ) {
			return;
		}
		var editRow = document.getElementById( 'edit-' + postId );
		if ( ! editRow ) {
			return;
		}
		Object.keys( values[ postId ] ).forEach( function ( key ) {
			var field = editRow.querySelector( '.arnsmesu-qe-' + key );
			if ( field ) {
				field.value = values[ postId ][ key ];
			}
		} );
	};
}() );
