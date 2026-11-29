/** Basic navigation and a browser-only age declaration. */
( function () {
	'use strict';

	var menu = document.getElementById( 'arnsmesu-commerce-menu' );
	var opener;
	if ( menu && typeof menu.showModal === 'function' ) {
		document.querySelectorAll( '[data-arnsmesu-commerce-menu]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				opener = button;
				menu.showModal();
			} );
		} );
		menu.querySelector( '[data-arnsmesu-commerce-close]' ).addEventListener( 'click', function () {
			menu.close();
		} );
		menu.addEventListener( 'close', function () {
			if ( opener ) {
				opener.focus();
			}
		} );
	}

	var age = document.querySelector( '[data-arnsmesu-commerce-age]' );
	if ( ! age || typeof age.showModal !== 'function' ) {
		return;
	}
	var key = age.getAttribute( 'data-storage-key' );
	try {
		if ( Number( window.localStorage.getItem( key ) ) > Date.now() ) {
			return;
		}
	} catch ( error ) {
		// The declaration can still be made when storage is blocked.
	}
	var previous = document.activeElement;
	age.showModal();
	age.querySelector( '[data-arnsmesu-commerce-accept]' ).addEventListener( 'click', function () {
		var hours = Math.max( 1, Math.min( 720, Number( age.getAttribute( 'data-hours' ) ) || 24 ) );
		try {
			window.localStorage.setItem( key, String( Date.now() + hours * 3600000 ) );
		} catch ( error ) {
			// No cookie, account field or server-side identifier is substituted.
		}
		age.close();
		if ( previous && typeof previous.focus === 'function' ) {
			previous.focus();
		}
	} );
	function leave() {
		window.location.replace( 'about:blank' );
	}
	age.querySelector( '[data-arnsmesu-commerce-leave]' ).addEventListener( 'click', leave );
	age.addEventListener( 'cancel', function ( event ) {
		event.preventDefault();
		leave();
	} );
}() );
