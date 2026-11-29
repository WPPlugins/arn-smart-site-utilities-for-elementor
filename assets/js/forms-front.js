/**
 * ARN Form (Forms, VDX-F-050): sends a form.arnsmesu-form as JSON to its REST
 * route (the form's action) and shows the answer.
 *
 * - The time from the moment the form was shown to the click goes with the
 *   message ("elapsed", seconds): the server's shortest fill time.
 * - Every control named fields[name] or fields[name][] is a field; every other
 *   named control (the honeypot) goes as it is.
 * - Before sending, required fields, e-mail and web addresses are checked with
 *   the server's texts; the server checks everything again. A wrong field gets its
 *   message in the line under it (aria-describedby), aria-invalid, and the first
 *   one gets the focus.
 * - A sent message replaces the form with the thank-you text (focused, role
 *   status), or opens the redirect address.
 * - A select, radio or check box field with "Choose from the address"
 *   (data-preselect, VDX-P-268) chooses the options whose value is a value of
 *   that parameter of the page address. Done here, not on the server, so a
 *   cached page stays the same for every visitor.
 *
 * Texts: window.arnsmesuForms (ARNSMESU_Forms::register_assets()).
 */
( function () {
	'use strict';

	var texts = window.arnsmesuForms || {};
	var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
	var WEB = /^https?:\/\/[^\s\/?#]+\S*$/i;

	function fieldOf( element ) {
		return element && element.closest ? element.closest( '.arnsmesu-form__field' ) : null;
	}

	function controlsOf( field ) {
		return field.querySelectorAll( 'input, select, textarea' );
	}

	function setError( field, message ) {
		var line = field.querySelector( '.arnsmesu-form__error' );
		if ( line ) {
			line.textContent = message;
			line.hidden = false;
		}
		field.classList.add( 'is-error' );
		Array.prototype.forEach.call( controlsOf( field ), function ( control ) {
			control.setAttribute( 'aria-invalid', 'true' );
		} );
	}

	function clearError( field ) {
		if ( ! field || ! field.classList.contains( 'is-error' ) ) {
			return;
		}
		var line = field.querySelector( '.arnsmesu-form__error' );
		if ( line ) {
			line.textContent = '';
			line.hidden = true;
		}
		field.classList.remove( 'is-error' );
		Array.prototype.forEach.call( controlsOf( field ), function ( control ) {
			control.removeAttribute( 'aria-invalid' );
		} );
	}

	function setStatus( form, message ) {
		var status = form.querySelector( '.arnsmesu-form__status[role="alert"]' );
		if ( ! status ) {
			return;
		}
		status.textContent = message || '';
		status.hidden = ! message;
	}

	function focusFirst( form ) {
		var field = form.querySelector( '.arnsmesu-form__field.is-error' );
		var control = field ? field.querySelector( 'input, select, textarea' ) : null;
		if ( control ) {
			control.focus();
		}
	}

	/** The browser-side check: required fields, e-mail and web addresses. */
	function check( form ) {
		var valid = true;
		Array.prototype.forEach.call( form.querySelectorAll( '.arnsmesu-form__field' ), function ( field ) {
			var required = field.getAttribute( 'data-required' );
			var controls = controlsOf( field );
			var filled = false;
			var email = '';
			var web = '';
			Array.prototype.forEach.call( controls, function ( control ) {
				if ( 'checkbox' === control.type || 'radio' === control.type ) {
					filled = filled || control.checked;
				} else {
					filled = filled || '' !== control.value.trim();
					if ( 'email' === control.type ) {
						email = control.value.trim();
					} else if ( 'url' === control.type ) {
						web = control.value.trim();
					}
				}
			} );
			if ( required && ! filled ) {
				setError( field, 'acceptance' === required ? texts.acceptance : texts.required );
				valid = false;
			} else if ( '' !== email && ! EMAIL.test( email ) ) {
				setError( field, texts.email );
				valid = false;
			} else if ( '' !== web && ! WEB.test( web ) ) {
				setError( field, texts.url );
				valid = false;
			}
		} );
		return valid;
	}

	/** The JSON body of a form. */
	function payload( form, shown ) {
		var data = {
			form: form.getAttribute( 'data-form' ),
			fields: {},
			page_url: window.location.href,
			elapsed: Math.round( ( Date.now() - shown ) / 1000 )
		};
		new window.FormData( form ).forEach( function ( value, key ) {
			var match = /^fields\[([a-z0-9_]+)\](\[\])?$/.exec( key );
			if ( ! match ) {
				data[ key ] = value;
			} else if ( match[ 2 ] ) {
				data.fields[ match[ 1 ] ] = ( data.fields[ match[ 1 ] ] || [] ).concat( value );
			} else {
				data.fields[ match[ 1 ] ] = value;
			}
		} );
		return data;
	}

	/** The thank-you box: a check mark, the heading in bold and the text under it. */
	function showSuccess( form, heading, message ) {
		var box = document.createElement( 'div' );
		var icon = document.createElement( 'span' );
		var body = document.createElement( 'div' );
		var title = document.createElement( 'p' );
		box.className = 'arnsmesu-form__success';
		box.setAttribute( 'role', 'status' );
		box.setAttribute( 'tabindex', '-1' );
		icon.className = 'arnsmesu-form__success-icon';
		icon.setAttribute( 'aria-hidden', 'true' );
		icon.textContent = '\u2713';
		title.className = 'arnsmesu-form__success-title';
		title.textContent = heading || '';
		body.appendChild( title );
		if ( message ) {
			var text = document.createElement( 'p' );
			text.textContent = message;
			body.appendChild( text );
		}
		box.appendChild( icon );
		box.appendChild( body );
		form.hidden = true;
		form.parentNode.insertBefore( box, form.nextSibling );
		box.focus();
	}

	function answer( form, body ) {
		if ( body && body.ok ) {
			if ( body.redirect ) {
				window.location.assign( body.redirect );
				return;
			}
			showSuccess( form, body.heading, body.message );
			return;
		}
		if ( body && body.errors ) {
			Object.keys( body.errors ).forEach( function ( name ) {
				var field = form.querySelector( '.arnsmesu-form__field[data-field="' + name + '"]' );
				if ( field ) {
					setError( field, body.errors[ name ] );
				}
			} );
			focusFirst( form );
		}
		setStatus( form, body && body.message ? body.message : texts.failed );
	}

	function send( form, shown ) {
		var button = form.querySelector( '.arnsmesu-form__submit' );
		setStatus( form, '' );
		if ( ! check( form ) ) {
			setStatus( form, texts.invalid );
			focusFirst( form );
			return;
		}
		button.disabled = true;
		button.setAttribute( 'aria-busy', 'true' );
		form.classList.add( 'is-sending' );
		window.fetch( form.action, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				Accept: 'application/json'
			},
			body: JSON.stringify( payload( form, shown ) )
		} ).then( function ( response ) {
			return response.json().then( function ( body ) {
				answer( form, body );
			} );
		} ).catch( function () {
			setStatus( form, texts.failed );
		} ).then( function () {
			button.disabled = false;
			button.removeAttribute( 'aria-busy' );
			form.classList.remove( 'is-sending' );
		} );
	}

	/**
	 * The values of an address parameter: ?name=a&name=b and ?name[]=a, trimmed.
	 * Only compared with the field's own option values, never written to the page.
	 */
	function addressValues( name ) {
		var query = new window.URLSearchParams( window.location.search );
		return query.getAll( name ).concat( query.getAll( name + '[]' ) ).map( function ( value ) {
			return value.trim();
		} );
	}

	/** Chooses the options named by the address in the fields with data-preselect. */
	function preselect( form ) {
		if ( ! window.URLSearchParams ) {
			return;
		}
		Array.prototype.forEach.call( form.querySelectorAll( '.arnsmesu-form__field[data-preselect]' ), function ( field ) {
			var wanted = addressValues( field.getAttribute( 'data-preselect' ) );
			if ( ! wanted.length ) {
				return;
			}
			var select = field.querySelector( 'select' );
			if ( select ) {
				Array.prototype.some.call( select.options, function ( option ) {
					if ( '' !== option.value && -1 !== wanted.indexOf( option.value ) ) {
						select.value = option.value;
						return true;
					}
					return false;
				} );
				return;
			}
			var chosen = false;
			Array.prototype.forEach.call( field.querySelectorAll( 'input[type="radio"], input[type="checkbox"]' ), function ( input ) {
				// A radio group takes its first match; check boxes take every match.
				if ( ( 'checkbox' === input.type || ! chosen ) && -1 !== wanted.indexOf( input.value ) ) {
					input.checked = true;
					chosen = true;
				}
			} );
		} );
	}

	function start( form ) {
		if ( form.getAttribute( 'data-arnsmesu-ready' ) ) {
			return;
		}
		form.setAttribute( 'data-arnsmesu-ready', '1' );
		var shown = Date.now();
		var referrer = form.querySelector( '[data-arnsmesu-referrer]' );
		if ( referrer ) {
			referrer.value = document.referrer;
		}
		preselect( form );
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			send( form, shown );
		} );
		form.addEventListener( 'input', function ( event ) {
			clearError( fieldOf( event.target ) );
		} );
		form.addEventListener( 'change', function ( event ) {
			clearError( fieldOf( event.target ) );
		} );
	}

	function startAll( root ) {
		Array.prototype.forEach.call( ( root || document ).querySelectorAll( 'form.arnsmesu-form' ), start );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			startAll();
		} );
	} else {
		startAll();
	}

	// Widgets drawn later by the Elementor editor's preview.
	if ( window.jQuery ) {
		window.jQuery( window ).on( 'elementor/frontend/init', function () {
			window.elementorFrontend.hooks.addAction( 'frontend/element_ready/arnsmesu-form.default', function ( $scope ) {
				startAll( $scope[ 0 ] );
			} );
		} );
	}
}() );
