/**
 * Listings owner forms (ARN Smart Site Utilities, VDX-F-072 b, package LF3). Every form works
 * without this script; it only helps:
 *   - the error summary of a refused form ([data-arnsmesu-errors]) takes the focus;
 *   - forms with data-arnsmesu-confirm ask before they are sent (delete);
 *   - photo inputs with data-max say at once when too many photos are chosen;
 *   - contact forms ([data-arnsmesu-contact] = REST address) are sent in the background and
 *     answer in their status area ([data-arnsmesu-status]) and under their fields.
 * Settings and texts: window.arnsmesuListingsForms = { nonce, text: { sending, failed, tooMany } }.
 */
( function () {
	'use strict';

	var settings = window.arnsmesuListingsForms || {};
	var text = settings.text || {};

	function notice( kind, message ) {
		var box = document.createElement( 'div' );
		var line = document.createElement( 'p' );
		box.className = 'arnsmesu-lst-notice arnsmesu-lst-notice--' + kind;
		box.setAttribute( 'role', kind === 'error' ? 'alert' : 'status' );
		line.textContent = message;
		box.appendChild( line );
		return box;
	}

	function focusSummary( scope ) {
		var summary = scope.querySelector( '[data-arnsmesu-errors]' );
		if ( summary ) {
			summary.focus();
		}
	}

	function confirmForms( scope ) {
		Array.prototype.forEach.call( scope.querySelectorAll( 'form[data-arnsmesu-confirm]' ), function ( form ) {
			form.addEventListener( 'submit', function ( event ) {
				if ( ! window.confirm( form.getAttribute( 'data-arnsmesu-confirm' ) ) ) {
					event.preventDefault();
				}
			} );
		} );
	}

	// The error line of a photo input: the one the page printed, or a new one under the input.
	function photoError( input ) {
		var field = input.closest( '.arnsmesu-lst-field' );
		var error = field ? field.querySelector( '.arnsmesu-lst-field__error' ) : null;
		var ids;
		if ( ! error && field ) {
			error = document.createElement( 'p' );
			error.className = 'arnsmesu-lst-field__error';
			error.id = input.id + '-error';
			error.hidden = true;
			field.appendChild( error );
			ids = ( input.getAttribute( 'aria-describedby' ) || '' ).split( ' ' ).filter( Boolean );
			ids.push( error.id );
			input.setAttribute( 'aria-describedby', ids.join( ' ' ) );
		}
		return error;
	}

	function checkPhotos( input ) {
		var max = parseInt( input.getAttribute( 'data-max' ), 10 ) || 0;
		var over = max > 0 && input.files && input.files.length > max;
		var error = photoError( input );
		if ( error ) {
			error.textContent = over ? ( text.tooMany || '' ).replace( '%d', String( max ) ) : '';
			error.hidden = ! over;
		}
		if ( over ) {
			input.setAttribute( 'aria-invalid', 'true' );
		} else {
			input.removeAttribute( 'aria-invalid' );
		}
		return ! over;
	}

	function photoLimits( scope ) {
		Array.prototype.forEach.call( scope.querySelectorAll( 'form.arnsmesu-lst-form' ), function ( form ) {
			var inputs = form.querySelectorAll( 'input[type="file"][data-max]' );
			if ( ! inputs.length ) {
				return;
			}
			Array.prototype.forEach.call( inputs, function ( input ) {
				input.addEventListener( 'change', function () {
					checkPhotos( input );
				} );
			} );
			form.addEventListener( 'submit', function ( event ) {
				var first = null;
				Array.prototype.forEach.call( inputs, function ( input ) {
					if ( ! checkPhotos( input ) && ! first ) {
						first = input;
					}
				} );
				if ( first ) {
					event.preventDefault();
					first.focus();
				}
			} );
		} );
	}

	function showErrors( form, errors ) {
		var first = null;
		Array.prototype.forEach.call( form.querySelectorAll( '[data-arnsmesu-field]' ), function ( field ) {
			var name = field.getAttribute( 'data-arnsmesu-field' );
			var message = errors && errors[ name ] ? String( errors[ name ] ) : '';
			var error = field.querySelector( '[data-arnsmesu-error]' );
			var input = field.querySelector( 'input, textarea' );
			field.classList.toggle( 'arnsmesu-lst-field--invalid', message !== '' );
			if ( error ) {
				error.textContent = message;
				error.hidden = message === '';
			}
			if ( input ) {
				if ( message ) {
					input.setAttribute( 'aria-invalid', 'true' );
					first = first || input;
				} else {
					input.removeAttribute( 'aria-invalid' );
				}
			}
		} );
		return first;
	}

	function contactForms( scope ) {
		Array.prototype.forEach.call( scope.querySelectorAll( 'form[data-arnsmesu-contact]' ), function ( form ) {
			var block = form.closest( '.arnsmesu-lst-contact' );
			var status = block ? block.querySelector( '[data-arnsmesu-status]' ) : null;
			if ( ! window.fetch || ! window.FormData || ! status ) {
				return;
			}
			form.addEventListener( 'submit', function ( event ) {
				var headers = {};
				var button = form.querySelector( '[type="submit"]' );
				event.preventDefault();
				if ( form.getAttribute( 'aria-busy' ) === 'true' ) {
					return;
				}
				if ( settings.nonce ) {
					headers[ 'X-WP-Nonce' ] = settings.nonce;
				}
				form.setAttribute( 'aria-busy', 'true' );
				if ( button ) {
					button.disabled = true;
				}
				status.textContent = '';
				status.appendChild( notice( 'success', text.sending || '' ) );
				window.fetch( form.getAttribute( 'data-arnsmesu-contact' ), {
					method: 'POST',
					credentials: 'same-origin',
					headers: headers,
					body: new window.FormData( form )
				} ).then( function ( response ) {
					return response.json().catch( function () {
						return {};
					} );
				} ).then( function ( answer ) {
					var sent = answer && answer.code === 'lst_contact_sent';
					var first = showErrors( form, answer ? answer.errors : null );
					status.textContent = '';
					status.appendChild( notice( sent ? 'success' : 'error', answer && answer.message ? answer.message : ( text.failed || '' ) ) );
					if ( sent ) {
						form.reset();
					} else if ( first ) {
						first.focus();
					}
				} ).catch( function () {
					status.textContent = '';
					status.appendChild( notice( 'error', text.failed || '' ) );
				} ).then( function () {
					form.removeAttribute( 'aria-busy' );
					if ( button ) {
						button.disabled = false;
					}
				} );
			} );
		} );
	}

	function init( scope ) {
		var root = scope && scope.querySelectorAll ? scope : document;
		if ( root.getAttribute && root.getAttribute( 'data-arnsmesu-forms' ) ) {
			return;
		}
		if ( root.setAttribute ) {
			root.setAttribute( 'data-arnsmesu-forms', '1' );
		}
		focusSummary( root );
		confirmForms( root );
		photoLimits( root );
		contactForms( root );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			init( document.body );
		} );
	} else {
		init( document.body );
	}
}() );
