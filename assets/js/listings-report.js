/**
 * Listings (ARN Smart Site Utilities, VDX-F-072 b): the "Report this listing" form, a notice
 * under the EU Digital Services Act (templates/listings/report.php). No library.
 *
 * Without this script the form opens inline in its <details> element and posts to
 * admin-post.php. With it:
 * - where the browser has <dialog>, the form moves into a modal dialog opened by a button;
 *   Escape and "Close" close it and the focus goes back to the button. Other browsers keep
 *   the inline form, and opening it moves the focus to its first field;
 * - the name and the e-mail address become required for the reasons that need them;
 * - the form is sent to the REST route (with the REST nonce of a signed-in visitor); the
 *   errors of the fields are shown next to them and in a summary with links, the answer of
 *   a sent report replaces the form.
 */
( function () {
	'use strict';

	function firstField( form ) {
		return form.querySelector( 'select, textarea, input:not([type=hidden]):not([tabindex="-1"])' );
	}

	function clearErrors( form ) {
		var summary = form.querySelector( '.arnsmesu-lst-report__errors' );
		Array.prototype.forEach.call( form.querySelectorAll( '.arnsmesu-lst-report__error' ), function ( error ) {
			error.parentNode.removeChild( error );
		} );
		Array.prototype.forEach.call( form.querySelectorAll( '[aria-invalid]' ), function ( input ) {
			var described = input.getAttribute( 'data-arnsmesu-describedby' );
			input.removeAttribute( 'aria-invalid' );
			if ( described ) {
				input.setAttribute( 'aria-describedby', described );
			} else {
				input.removeAttribute( 'aria-describedby' );
			}
		} );
		summary.textContent = '';
		summary.hidden = true;
	}

	function showErrors( form, fields, message ) {
		var summary = form.querySelector( '.arnsmesu-lst-report__errors' );
		var intro = document.createElement( 'p' );
		var list = document.createElement( 'ul' );

		Object.keys( fields ).forEach( function ( name ) {
			var input = form.elements[ name ];
			var error;
			var item;
			var link;
			if ( ! input || ! input.id ) {
				return;
			}
			error = document.createElement( 'span' );
			error.className = 'arnsmesu-lst-report__error';
			error.id = input.id + '-error';
			error.textContent = fields[ name ];
			input.setAttribute( 'aria-invalid', 'true' );
			input.setAttribute( 'aria-describedby', ( ( input.getAttribute( 'data-arnsmesu-describedby' ) || '' ) + ' ' + error.id ).trim() );
			input.closest( '.arnsmesu-lst-report__field' ).appendChild( error );

			item = document.createElement( 'li' );
			link = document.createElement( 'a' );
			link.href = '#' + input.id;
			link.textContent = fields[ name ];
			link.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				input.focus();
			} );
			item.appendChild( link );
			list.appendChild( item );
		} );

		intro.textContent = message;
		summary.appendChild( intro );
		summary.appendChild( list );
		summary.hidden = false;
		summary.focus();
	}

	function showDone( form, message ) {
		var done = document.createElement( 'p' );
		done.className = 'arnsmesu-lst-report__done';
		done.setAttribute( 'role', 'status' );
		done.tabIndex = -1;
		done.textContent = message;
		form.parentNode.replaceChild( done, form );
		done.focus();
	}

	function send( form ) {
		var button = form.querySelector( '.arnsmesu-lst-report__submit' );
		var status = form.querySelector( '.arnsmesu-lst-report__status' );
		var headers = { Accept: 'application/json' };
		var nonce = form.getAttribute( 'data-rest-nonce' );
		var data = new FormData( form );
		// The form nonce is for admin-post.php: WordPress would read it as the REST nonce.
		data.delete( '_wpnonce' );
		if ( nonce ) {
			headers[ 'X-WP-Nonce' ] = nonce;
		}

		clearErrors( form );
		button.disabled = true;
		status.textContent = form.getAttribute( 'data-sending' );

		fetch( form.getAttribute( 'data-rest' ), {
			method: 'POST',
			body: data,
			headers: headers,
			credentials: 'same-origin',
		} )
			.then( function ( response ) {
				return response.json().then(
					function ( body ) {
						return { ok: response.ok, body: body };
					},
					function () {
						return { ok: false, body: null };
					}
				);
			} )
			.then( function ( result ) {
				var body = result.body || {};
				button.disabled = false;
				status.textContent = '';
				if ( result.ok && body.message ) {
					showDone( form, body.message );
					return;
				}
				if ( body.data && body.data.fields ) {
					showErrors( form, body.data.fields, body.message );
					return;
				}
				status.textContent = body.message || form.getAttribute( 'data-failed' );
			} )
			.catch( function () {
				button.disabled = false;
				status.textContent = form.getAttribute( 'data-failed' );
			} );
	}

	function useDialog( root, details, panel, form ) {
		var dialog = document.createElement( 'dialog' );
		var opener = document.createElement( 'button' );
		var close = panel.querySelector( '.arnsmesu-lst-report__close' );

		dialog.className = 'arnsmesu-lst-report__dialog';
		dialog.setAttribute( 'aria-labelledby', panel.getAttribute( 'aria-labelledby' ) );
		opener.type = 'button';
		opener.className = 'arnsmesu-lst-report__open';
		opener.setAttribute( 'aria-haspopup', 'dialog' );
		opener.textContent = details.querySelector( 'summary' ).textContent;

		dialog.appendChild( panel );
		details.parentNode.replaceChild( opener, details );
		root.appendChild( dialog );
		close.hidden = false;

		opener.addEventListener( 'click', function () {
			var field;
			dialog.showModal();
			field = firstField( form );
			if ( field ) {
				field.focus();
			}
		} );
		close.addEventListener( 'click', function () {
			dialog.close();
		} );
		// Escape closes the dialog natively; either way the focus goes back to the button.
		dialog.addEventListener( 'close', function () {
			opener.focus();
		} );
	}

	function setup( root ) {
		var details = root.querySelector( '.arnsmesu-lst-report__details' );
		var panel = root.querySelector( '.arnsmesu-lst-report__panel' );
		var form = root.querySelector( '.arnsmesu-lst-report__form' );
		var identity;
		var reason;
		if ( ! details || ! panel || ! form || ! window.fetch || ! window.FormData ) {
			return;
		}
		identity = ( form.getAttribute( 'data-identity' ) || '' ).split( ',' );
		reason = form.elements.reason;

		form.noValidate = true;
		Array.prototype.forEach.call( form.querySelectorAll( '[aria-describedby]' ), function ( input ) {
			input.setAttribute( 'data-arnsmesu-describedby', input.getAttribute( 'aria-describedby' ) );
		} );

		function syncIdentity() {
			var needed = -1 !== identity.indexOf( reason.value );
			[ 'name', 'email' ].forEach( function ( name ) {
				form.elements[ name ].required = needed;
			} );
		}
		reason.addEventListener( 'change', syncIdentity );
		syncIdentity();

		if ( 'function' === typeof window.HTMLDialogElement && ! details.open ) {
			useDialog( root, details, panel, form );
		} else {
			details.addEventListener( 'toggle', function () {
				var field = firstField( form );
				if ( details.open && field ) {
					field.focus();
				}
			} );
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			send( form );
		} );
	}

	Array.prototype.forEach.call( document.querySelectorAll( '[data-arnsmesu-lst-report]' ), setup );
} )();
