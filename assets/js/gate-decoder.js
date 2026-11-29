/**
 * Gate: the QR decoder of the scanner in a Web Worker, for browsers without
 * BarcodeDetector (Safari on iOS, Firefox, Chrome on Windows and Linux).
 *
 * The page sends { decoder: <address of vendor/jsqr/jsQR.js> } once, then frames of the camera
 * as { pixels: <RGBA ArrayBuffer>, width, height }; the worker answers { text } ('' when no
 * code was found). jsQR 1.4.0 (Apache-2.0, https://github.com/cozmo/jsQR) is in the package;
 * nothing is loaded from elsewhere.
 */
/* global jsQR */
( function () {
	'use strict';

	var ready = false;

	self.onmessage = function ( event ) {
		var data = event.data || {};
		var found;
		if ( data.decoder ) {
			try {
				self.importScripts( data.decoder );
				ready = 'function' === typeof jsQR;
			} catch ( error ) {
				ready = false;
			}
			self.postMessage( { ready: ready } );
			return;
		}
		if ( ! ready || ! data.pixels ) {
			self.postMessage( { text: '' } );
			return;
		}
		found = jsQR( new Uint8ClampedArray( data.pixels ), data.width, data.height, { inversionAttempts: 'dontInvert' } );
		self.postMessage( { text: found && found.data ? found.data : '' } );
	};
}() );
