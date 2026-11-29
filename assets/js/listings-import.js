/**
 * Listings CSV import (VDX-F-074): runs the steps of a running import while its screen is
 * open (admin-ajax.php, one step after the other) and shows the progress. Without this
 * script the screen's "Continue" button runs one step per click; when the screen is closed,
 * the import goes on with WordPress's cron.
 *
 * Settings: window.arnsmesuListingsImport { ajaxUrl, action, text: { retry, stopped } }.
 * Markup: [data-arnsmesu-import] (data-run, data-nonce) with a <progress>, the status line
 * .arnsmesu-lst-import-status and the form .arnsmesu-lst-import-continue.
 */
( function () {
	'use strict';

	var box = document.querySelector( '[data-arnsmesu-import]' );
	var settings = window.arnsmesuListingsImport;
	if ( ! box || ! settings || ! window.fetch || ! window.FormData ) {
		return;
	}

	var bar = box.querySelector( 'progress' );
	var status = box.querySelector( '.arnsmesu-lst-import-status' );
	var manual = box.querySelector( '.arnsmesu-lst-import-continue' );
	var failures = 0;

	if ( manual ) {
		manual.hidden = true;
	}

	/**
	 * Shows a text in the status line.
	 *
	 * @param {string} text Text.
	 */
	function show( text ) {
		if ( status && text ) {
			status.textContent = text;
		}
	}

	/**
	 * Stops the automatic steps and offers the "Continue" button.
	 *
	 * @param {string} text Why.
	 */
	function stop( text ) {
		show( text );
		if ( manual ) {
			manual.hidden = false;
		}
	}

	/**
	 * Runs the next step after a pause.
	 *
	 * @param {number} delay Milliseconds.
	 */
	function next( delay ) {
		window.setTimeout( step, delay );
	}

	/**
	 * One step of the import.
	 */
	function step() {
		var data = new window.FormData();
		data.append( 'action', settings.action );
		data.append( 'nonce', box.getAttribute( 'data-nonce' ) );
		data.append( 'run', box.getAttribute( 'data-run' ) );

		window.fetch( settings.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: data
		} )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				if ( result && false === result.success && result.data && result.data.message ) {
					stop( result.data.message );
					return;
				}
				if ( ! result || ! result.success || ! result.data ) {
					throw new Error( 'step' );
				}
				failures = 0;
				var info = result.data;
				if ( info.reload ) {
					window.location.reload();
					return;
				}
				if ( bar && 'number' === typeof info.progress ) {
					bar.value = info.progress;
					bar.textContent = info.progress + '%';
				}
				show( info.status );
				next( info.busy ? 3000 : 200 );
			} )
			.catch( function () {
				failures++;
				if ( failures > 5 ) {
					stop( settings.text.stopped );
					return;
				}
				show( settings.text.retry );
				next( 3000 * failures );
			} );
	}

	next( 300 );
}() );
