/**
 * Gate: the scanner page (ARNSMESU_Gate_Scanner, templates/gate/scanner.php; bilet-e/ONERI.md K9,
 * K10, K44). One device scans at a time and only online.
 *
 * - Start: the date, the device name, sound and vibration; POST gate/session. While another
 *   device holds the door the page names it and offers to take it over (takeover: true).
 * - Scan: the camera (BarcodeDetector where the browser has it, else jsQR in a Web Worker) and the
 *   code field (typed code, or a USB or Bluetooth reader typing the QR text and Enter). Every scan
 *   carries its own id (ref), so a scan sent twice is decided once.
 * - Result: colour, its own icon and words, read out (aria-live), a short sound and vibration
 *   unless switched off; the last 20 scans below. A session that another device took over ends
 *   at its next request; the page checks every 30 seconds too.
 */
( function () {
	'use strict';

	var holder = document.getElementById( 'gate-config' );
	if ( ! holder ) {
		return;
	}
	var config = JSON.parse( holder.textContent || '{}' );
	var text = config.text || {};
	var results = text.results || {};
	var $ = function ( id ) {
		return document.getElementById( id );
	};

	var QR = /^VX[TM]1\.[A-Za-z0-9_-]{22}\.[1-9][0-9]{0,4}\.[A-Za-z0-9_-]{22}$/;
	var CODE = /^[23456789ABCDEFGHJKMNPQRSTUVWXYZ]{10}$/;
	var TONES = { ok: 'ok', wrong_event: 'warn', too_early: 'warn', pending: 'warn' };
	var REF_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
	var REPEAT_WAIT = 3000;
	var CHECK_EVERY = 30000;

	var state = {
		session: null,
		recent: [],
		lastText: '',
		lastAt: 0,
		lastResult: null,
		detector: null,
		worker: null,
		workerBusy: false,
		stream: null,
		cameraOn: true,
		timer: 0
	};

	/* Network ---------------------------------------------------------------------------------- */

	function call( method, path, body ) {
		var url = config.rest + path;
		var init = {
			method: method,
			headers: { Accept: 'application/json', 'X-WP-Nonce': config.nonce },
			credentials: 'same-origin',
			cache: 'no-store'
		};
		if ( 'GET' === method && body ) {
			url += ( -1 === url.indexOf( '?' ) ? '?' : '&' ) + 'session=' + encodeURIComponent( body.session );
		} else if ( body ) {
			init.headers[ 'Content-Type' ] = 'application/json';
			init.body = JSON.stringify( body );
		}
		return window.fetch( url, init ).then( function ( response ) {
			return response.json().catch( function () {
				return {};
			} ).then( function ( data ) {
				return { status: response.status, data: data || {} };
			} );
		} );
	}

	function nonceExpired( reply ) {
		if ( reply && 403 === reply.status && 'rest_cookie_invalid_nonce' === reply.data.code ) {
			showError( 'gate-code-error', text.reload );
			window.setTimeout( function () {
				window.location.reload();
			}, 1500 );
			return true;
		}
		return false;
	}

	/* Start and take over ---------------------------------------------------------------------- */

	function renderStart() {
		var dates = Array.isArray( config.dates ) ? config.dates : [];
		var box = $( 'gate-dates' );
		dates.forEach( function ( date, n ) {
			var row = document.createElement( 'p' );
			var input = document.createElement( 'input' );
			var label = document.createElement( 'label' );
			row.className = 'gate-choice';
			input.type = 'radio';
			input.name = 'date';
			input.id = 'gate-date-' + date.id;
			input.value = String( date.id );
			input.checked = 0 === n;
			label.htmlFor = input.id;
			label.textContent = date.event + ' — ' + date.label;
			row.appendChild( input );
			row.appendChild( label );
			box.appendChild( row );
		} );
		$( 'gate-no-dates' ).hidden = dates.length > 0;
		$( 'gate-sound' ).checked = 'off' !== readPref( 'sound' );
		$( 'gate-vibrate' ).checked = 'off' !== readPref( 'vibrate' );
		$( 'gate-device' ).value = readPref( 'device' ) || '';
	}

	function chosenDate() {
		var input = document.querySelector( '#gate-dates input:checked' );
		return input ? Number( input.value ) : 0;
	}

	function startSession( takeover ) {
		var date = chosenDate();
		var device = $( 'gate-device' ).value.trim();
		hide( 'gate-start-error' );
		writePref( 'sound', $( 'gate-sound' ).checked ? 'on' : 'off' );
		writePref( 'vibrate', $( 'gate-vibrate' ).checked ? 'on' : 'off' );
		writePref( 'device', device );
		if ( ! date ) {
			showError( 'gate-start-error', text.choose_date );
			return;
		}
		call( 'POST', 'session', { date: date, device: device, takeover: !! takeover } ).then( function ( reply ) {
			if ( nonceExpired( reply ) ) {
				return;
			}
			if ( 409 === reply.status && 'arnvx_gate_busy' === reply.data.code ) {
				showTaken( reply.data );
				return;
			}
			if ( 201 !== reply.status ) {
				$( 'gate-taken' ).hidden = true;
				$( 'gate-start' ).hidden = false;
				showError( 'gate-start-error', reply.data.message || text.error );
				return;
			}
			state.session = reply.data.session;
			showScan();
		} ).catch( function () {
			showError( 'gate-start-error', text.no_network );
		} );
	}

	function showTaken( data ) {
		var seen = data.seen ? new Date( data.seen * 1000 ).toLocaleTimeString( document.documentElement.lang || undefined, { hour: '2-digit', minute: '2-digit' } ) : '';
		setText( 'gate-taken-who', format( text.busy, data.device || '', data.staff || '', seen ) );
		$( 'gate-start' ).hidden = true;
		$( 'gate-taken' ).hidden = false;
		$( 'gate-taken-title' ).focus();
	}

	function showScan() {
		var name = '';
		( config.dates || [] ).forEach( function ( date ) {
			if ( -1 !== state.session.dates.indexOf( Number( date.id ) ) ) {
				name = date.event + ' — ' + date.label;
			}
		} );
		$( 'gate-start' ).hidden = true;
		$( 'gate-taken' ).hidden = true;
		$( 'gate-scan' ).hidden = false;
		setText( 'gate-session-title', name );
		setText( 'gate-session-meta', state.session.device );
		renderNet( true );
		startCamera();
		$( 'gate-code' ).focus();
		window.clearInterval( state.timer );
		state.timer = window.setInterval( checkSession, CHECK_EVERY );
	}

	function checkSession() {
		if ( ! state.session || false === navigator.onLine ) {
			return;
		}
		call( 'GET', 'session', { session: state.session.id } ).then( function ( reply ) {
			if ( 409 === reply.status ) {
				sessionEnded( reply );
			}
		} ).catch( function () {
			renderNet( false );
		} );
	}

	function sessionEnded( reply ) {
		stopCamera();
		window.clearInterval( state.timer );
		state.session = null;
		$( 'gate-scan' ).hidden = true;
		$( 'gate-start' ).hidden = false;
		showError( 'gate-start-error', reply && reply.data && reply.data.message ? reply.data.message : text.session_gone );
		$( 'gate-start-title' ).focus();
	}

	function endSession() {
		call( 'POST', 'session/end', { session: state.session.id } ).catch( function () {} ).then( function () {
			sessionEnded( { data: {} } );
			hide( 'gate-start-error' );
		} );
	}

	/* Scans ------------------------------------------------------------------------------------ */

	function makeRef() {
		var bytes = new Uint8Array( 16 );
		var out = '';
		var i;
		window.crypto.getRandomValues( bytes );
		for ( i = 0; i < bytes.length; i++ ) {
			out += REF_CHARS.charAt( bytes[ i ] % REF_CHARS.length );
		}
		return out;
	}

	function handleInput( value, fromCamera ) {
		var raw = String( value || '' ).trim();
		var code = raw.replace( /[\s-]+/g, '' ).toUpperCase();
		var body;
		var now = Date.now();
		if ( ! state.session ) {
			return;
		}
		if ( fromCamera && raw === state.lastText && now - state.lastAt < REPEAT_WAIT ) {
			// Still in front of the camera: the wait starts again, so a ticket held up is decided
			// once and is read again only after it was out of view for REPEAT_WAIT.
			state.lastAt = now;
			return;
		}
		state.lastText = raw;
		state.lastAt = now;
		hide( 'gate-code-error' );
		body = { session: state.session.id, ref: makeRef() };
		if ( QR.test( raw ) ) {
			body.text = raw;
		} else if ( CODE.test( code ) ) {
			body.code = code;
		} else {
			show( { result: 'unknown' } );
			return;
		}
		call( 'POST', 'scan', body ).then( function ( reply ) {
			if ( nonceExpired( reply ) ) {
				return;
			}
			if ( 409 === reply.status ) {
				sessionEnded( reply );
				return;
			}
			if ( 200 !== reply.status ) {
				showError( 'gate-code-error', reply.data.message || text.error );
				return;
			}
			renderNet( true );
			show( reply.data );
		} ).catch( function () {
			renderNet( false );
			showError( 'gate-code-error', text.no_network );
		} );
	}

	function undo() {
		var last = state.lastResult;
		if ( ! last || ! last.ticket ) {
			return;
		}
		call( 'POST', 'undo', { ticket: last.ticket, session: state.session.id } ).then( function ( reply ) {
			if ( 200 === reply.status && reply.data.undone ) {
				setText( 'gate-result-say', text.undone );
				$( 'gate-undo' ).hidden = true;
			}
		} );
	}

	/* Result ----------------------------------------------------------------------------------- */

	function show( answer ) {
		var result = answer.result || 'unknown';
		var words = results[ result ] || results.unknown || [ result, '' ];
		var tone = TONES[ result ] || 'error';
		var box = $( 'gate-result' );
		var details = $( 'gate-result-details' );
		var say = words[ 1 ];
		state.lastResult = answer;
		box.className = 'gate-result is-' + tone;
		box.querySelector( 'use' ).setAttribute( 'href', '#gate-i-' + tone );
		if ( answer.used_at ) {
			say = format( text.used_at, answer.used_at, answer.used_by || '' );
		} else if ( 'wrong_event' === result && answer.event ) {
			say = words[ 1 ] + ' ' + answer.event + ( answer.date ? ' — ' + answer.date : '' );
		}
		setText( 'gate-result-word', words[ 0 ] );
		setText( 'gate-result-say', say );
		details.textContent = '';
		[ answer.type, answer.name, answer.party ? format( text.party, answer.party.in, answer.party.of ) : '' ].forEach( function ( value ) {
			var row;
			if ( value ) {
				row = document.createElement( 'dd' );
				row.textContent = value;
				details.appendChild( row );
			}
		} );
		$( 'gate-undo' ).hidden = ! ( config.undo && 'ok' === result && answer.ticket );
		box.hidden = false;
		feedback( tone );
		state.recent.unshift( {
			at: new Date(),
			word: words[ 0 ],
			tone: tone,
			detail: [ answer.type, answer.name ].filter( Boolean ).join( ' · ' )
		} );
		state.recent = state.recent.slice( 0, 20 );
		renderRecent();
	}

	function renderRecent() {
		var list = $( 'gate-recent' );
		list.textContent = '';
		state.recent.forEach( function ( row ) {
			var item = document.createElement( 'li' );
			var dot = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
			var use = document.createElementNS( 'http://www.w3.org/2000/svg', 'use' );
			var body = document.createElement( 'span' );
			var small = document.createElement( 'small' );
			var time = document.createElement( 'time' );
			dot.setAttribute( 'class', 'gate-dot is-' + row.tone );
			dot.setAttribute( 'aria-hidden', 'true' );
			use.setAttribute( 'href', '#gate-i-' + row.tone );
			dot.appendChild( use );
			body.textContent = row.word;
			small.textContent = row.detail;
			body.appendChild( small );
			time.dateTime = row.at.toISOString();
			time.textContent = row.at.toLocaleTimeString( document.documentElement.lang || undefined, { hour: '2-digit', minute: '2-digit', second: '2-digit' } );
			item.appendChild( dot );
			item.appendChild( body );
			item.appendChild( time );
			list.appendChild( item );
		} );
	}

	function renderNet( online ) {
		var net = $( 'gate-net' );
		net.className = 'gate-net' + ( online ? '' : ' is-offline' );
		net.textContent = online ? text.online : text.offline;
	}

	var audio = null;

	function feedback( tone ) {
		var notes = 'ok' === tone ? [ 880 ] : ( 'warn' === tone ? [ 520, 520 ] : [ 220, 180 ] );
		if ( $( 'gate-vibrate' ).checked && navigator.vibrate ) {
			navigator.vibrate( 'ok' === tone ? 80 : [ 200, 100, 200 ] );
		}
		if ( ! $( 'gate-sound' ).checked ) {
			return;
		}
		try {
			audio = audio || new ( window.AudioContext || window.webkitAudioContext )();
			notes.forEach( function ( frequency, n ) {
				var osc = audio.createOscillator();
				var gain = audio.createGain();
				var start = audio.currentTime + n * 0.18;
				osc.frequency.value = frequency;
				gain.gain.setValueAtTime( 0.18, start );
				gain.gain.exponentialRampToValueAtTime( 0.001, start + 0.15 );
				osc.connect( gain );
				gain.connect( audio.destination );
				osc.start( start );
				osc.stop( start + 0.16 );
			} );
		} catch ( error ) {
			audio = null;
		}
	}

	/* Camera ----------------------------------------------------------------------------------- */

	function cameraHint( message, off ) {
		setText( 'gate-camera-hint', message );
		$( 'gate-camera' ).classList.toggle( 'is-off', !! off );
	}

	function startCamera() {
		var video = $( 'gate-video' );
		if ( ! state.cameraOn ) {
			cameraHint( text.camera_off, true );
			return;
		}
		if ( ! config.secure && ! window.isSecureContext ) {
			cameraHint( text.insecure, true );
			return;
		}
		if ( ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia ) {
			cameraHint( text.no_camera, true );
			return;
		}
		navigator.mediaDevices.getUserMedia( { video: { facingMode: { ideal: 'environment' } }, audio: false } ).then( function ( stream ) {
			state.stream = stream;
			video.srcObject = stream;
			return video.play();
		} ).then( function () {
			cameraHint( text.camera_on, false );
			return makeDetector();
		} ).then( function () {
			window.requestAnimationFrame( readFrame );
		} ).catch( function () {
			cameraHint( text.no_camera, true );
		} );
	}

	function stopCamera() {
		if ( state.stream ) {
			state.stream.getTracks().forEach( function ( track ) {
				track.stop();
			} );
			state.stream = null;
		}
	}

	function makeDetector() {
		if ( 'BarcodeDetector' in window && window.BarcodeDetector.getSupportedFormats ) {
			return window.BarcodeDetector.getSupportedFormats().then( function ( formats ) {
				if ( -1 !== formats.indexOf( 'qr_code' ) ) {
					state.detector = new window.BarcodeDetector( { formats: [ 'qr_code' ] } );
				} else {
					makeWorker();
				}
			}, makeWorker );
		}
		makeWorker();
		return Promise.resolve();
	}

	function makeWorker() {
		if ( state.worker ) {
			return;
		}
		try {
			state.worker = new Worker( config.assets.worker );
			state.worker.onmessage = function ( event ) {
				state.workerBusy = false;
				if ( event.data && event.data.text ) {
					handleInput( event.data.text, true );
				}
			};
			state.worker.postMessage( { decoder: config.assets.decoder } );
		} catch ( error ) {
			state.worker = null;
			cameraHint( text.no_camera, true );
		}
	}

	var canvas = null;

	function readFrame() {
		var video = $( 'gate-video' );
		var width;
		var height;
		var context;
		var pixels;
		if ( ! state.stream ) {
			return;
		}
		if ( video.readyState < 2 || $( 'gate-scan' ).hidden ) {
			window.setTimeout( readFrame, 200 );
			return;
		}
		if ( state.detector ) {
			state.detector.detect( video ).then( function ( codes ) {
				if ( codes && codes.length ) {
					handleInput( codes[ 0 ].rawValue, true );
				}
			} ).catch( function () {} ).then( function () {
				window.setTimeout( readFrame, 150 );
			} );
			return;
		}
		if ( state.worker && ! state.workerBusy ) {
			width = Math.min( 640, video.videoWidth );
			height = Math.round( video.videoHeight * ( width / video.videoWidth ) );
			canvas = canvas || document.createElement( 'canvas' );
			canvas.width = width;
			canvas.height = height;
			context = canvas.getContext( '2d', { willReadFrequently: true } );
			context.drawImage( video, 0, 0, width, height );
			pixels = context.getImageData( 0, 0, width, height );
			state.workerBusy = true;
			state.worker.postMessage( { pixels: pixels.data.buffer, width: width, height: height }, [ pixels.data.buffer ] );
		}
		window.setTimeout( readFrame, 200 );
	}

	function toggleCamera() {
		state.cameraOn = ! state.cameraOn;
		$( 'gate-camera-toggle' ).setAttribute( 'aria-pressed', state.cameraOn ? 'true' : 'false' );
		if ( state.cameraOn ) {
			startCamera();
		} else {
			stopCamera();
			cameraHint( text.camera_off, true );
			$( 'gate-code' ).focus();
		}
	}

	/* Helpers ---------------------------------------------------------------------------------- */

	function format( pattern ) {
		var values = Array.prototype.slice.call( arguments, 1 );
		var n = 0;
		return String( pattern || '' ).replace( /%(\d+\$)?[sd]/g, function ( match, position ) {
			var value = position ? values[ parseInt( position, 10 ) - 1 ] : values[ n++ ];
			return undefined === value ? '' : String( value );
		} );
	}

	function setText( id, value ) {
		var node = $( id );
		if ( node ) {
			node.textContent = value || '';
		}
	}

	function showError( id, message ) {
		var node = $( id );
		if ( node ) {
			node.textContent = message || '';
			node.hidden = ! message;
		}
	}

	function hide( id ) {
		showError( id, '' );
	}

	function readPref( name ) {
		try {
			return window.localStorage.getItem( 'arnsmesu-gate-' + name );
		} catch ( error ) {
			return null;
		}
	}

	function writePref( name, value ) {
		try {
			window.localStorage.setItem( 'arnsmesu-gate-' + name, value );
		} catch ( error ) {
			// Private windows may refuse storage; the switches still work on this page.
		}
	}

	/* Boot ------------------------------------------------------------------------------------- */

	renderStart();
	$( 'gate-start-form' ).addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		startSession( false );
	} );
	$( 'gate-takeover' ).addEventListener( 'click', function () {
		startSession( true );
	} );
	$( 'gate-takeover-cancel' ).addEventListener( 'click', function () {
		$( 'gate-taken' ).hidden = true;
		$( 'gate-start' ).hidden = false;
		$( 'gate-start-title' ).focus();
	} );
	$( 'gate-code-form' ).addEventListener( 'submit', function ( event ) {
		var field = $( 'gate-code' );
		event.preventDefault();
		if ( '' !== field.value.trim() ) {
			handleInput( field.value, false );
		}
		field.value = '';
		field.focus();
	} );
	$( 'gate-next' ).addEventListener( 'click', function () {
		$( 'gate-result' ).hidden = true;
		$( 'gate-code' ).focus();
	} );
	$( 'gate-undo' ).addEventListener( 'click', undo );
	$( 'gate-end' ).addEventListener( 'click', endSession );
	$( 'gate-camera-toggle' ).addEventListener( 'click', toggleCamera );
	window.addEventListener( 'online', function () {
		renderNet( true );
	} );
	window.addEventListener( 'offline', function () {
		renderNet( false );
	} );
}() );
