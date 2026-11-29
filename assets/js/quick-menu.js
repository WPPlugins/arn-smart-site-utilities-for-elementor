/**
 * Quick Menu: items marked "open in new tab" get target="_blank", matched by
 * their address in the admin menu.
 * Data: window.arnsmesuQuickMenuNewTab (list of addresses).
 */
( function () {
	'use strict';

	var links = window.arnsmesuQuickMenuNewTab;
	if ( ! Array.isArray( links ) ) {
		return;
	}
	links.forEach( function ( href ) {
		document.querySelectorAll( '#adminmenu a[href="' + href.replace( /"/g, '\\"' ) + '"]' ).forEach( function ( a ) {
			a.target = '_blank';
			a.rel = 'noopener';
		} );
	} );
}() );
