/**
 * ARN Smart Site Utilities: the "Ask a question" form of the product questions
 * tab (class-arnsmesu-woo-questions-front.php).
 *
 * The form is sent through wc-ajax instead of reloading the page. When the
 * nonce of a cached page is refused, a fresh one is fetched and the question is
 * sent once more. After a question is taken, its field is emptied for the next
 * one. An address that points to the tab (#tab-arnsmesu_questions, as the pages
 * of the questions do) opens it. Without JavaScript the form posts to the
 * product page and still works.
 */
( function () {
	'use strict';

	var config = window.arnsmesuQuestions || {};
	var i18n = config.i18n || {};

	function post( form ) {
		return window.fetch( new URL( config.endpoint, window.location.href ).toString(), {
			method: 'POST',
			credentials: 'same-origin',
			body: new window.FormData( form )
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	function freshNonce() {
		return window.fetch( new URL( config.nonceEndpoint, window.location.href ).toString(), {
			credentials: 'same-origin'
		} ).then( function ( response ) {
			return response.json();
		} ).then( function ( result ) {
			return result && result.success && result.data ? result.data.nonce : '';
		} );
	}

	function setup( form ) {
		var message = form.querySelector( '[data-arnsmesu-questions-message]' );
		var button = form.querySelector( 'button[type="submit"]' );
		var question = form.querySelector( 'textarea[name="question"]' );
		var name = form.querySelector( 'input[name="author_name"]' );
		var email = form.querySelector( 'input[name="email"]' );
		var busy = false;

		if ( ! message || ! question || ! config.endpoint || ! window.fetch || ! window.FormData ) {
			return;
		}

		function say( text, kind ) {
			message.textContent = text || '';
			message.classList.toggle( 'is-error', 'error' === kind );
			message.classList.toggle( 'is-success', 'success' === kind );
		}

		function refuse( field, text ) {
			say( text, 'error' );
			field.focus();
		}

		function finish( result ) {
			var data = result && result.data ? result.data : {};

			busy = false;
			form.removeAttribute( 'aria-busy' );
			if ( button ) {
				button.disabled = false;
			}

			if ( result && result.success ) {
				say( data.message, 'success' );
				question.value = '';
				return;
			}

			say( data.message || i18n.error, 'error' );
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			if ( busy ) {
				return;
			}
			if ( question.value.trim().length < ( config.minLength || 1 ) ) {
				refuse( question, i18n.question );
				return;
			}
			if ( name && ! name.value.trim() ) {
				refuse( name, i18n.name );
				return;
			}
			if ( email && ( ! email.value || ( email.validity && ! email.validity.valid ) ) ) {
				refuse( email, i18n.email );
				return;
			}

			busy = true;
			form.setAttribute( 'aria-busy', 'true' );
			if ( button ) {
				button.disabled = true;
			}
			say( i18n.sending, '' );

			post( form ).then( function ( result ) {
				if ( result && ! result.success && result.data && 'nonce' === result.data.code && config.nonceEndpoint ) {
					// The page came from a cache: one more try with a fresh nonce.
					return freshNonce().then( function ( nonce ) {
						if ( ! nonce ) {
							return result;
						}
						form.querySelector( 'input[name="nonce"]' ).value = nonce;
						return post( form );
					} );
				}
				return result;
			} ).then( finish, function () {
				finish( null );
			} );
		} );
	}

	// After WooCommerce's own tab script has opened the first tab.
	function openTab() {
		var link;

		if ( ! config.tab || window.location.hash !== config.tab ) {
			return;
		}
		link = document.querySelector( '.wc-tabs a[href="' + config.tab + '"]' );
		if ( ! link ) {
			return;
		}
		if ( window.jQuery ) {
			window.jQuery( link ).trigger( 'click' );
		} else {
			link.click();
		}
		link.scrollIntoView( { block: 'start' } );
	}

	function start() {
		Array.prototype.forEach.call( document.querySelectorAll( '.arnsmesu-questions__form' ), setup );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
	window.addEventListener( 'load', openTab );
}() );
