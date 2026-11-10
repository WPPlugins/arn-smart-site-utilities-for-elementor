/**
 * Site Utilities Search & Replace (Smart Features): preview, run, undo and the old
 * domain scan. Each job is worked through in short AJAX steps.
 *
 * The run button opens only after a preview of exactly the same settings;
 * any change to the fields closes it again.
 */
( function () {
	'use strict';

	var root = document.querySelector( '[data-arnsmesu-sr]' );
	var cfg = window.arnsmesuSearchReplace;
	if ( ! root || ! cfg ) {
		return;
	}
	var t = cfg.i18n;
	var pairsBox = root.querySelector( '[data-arnsmesu-sr-pairs]' );
	var template = root.querySelector( '[data-arnsmesu-sr-pair-template]' );
	var addButton = root.querySelector( '[data-arnsmesu-sr-add]' );
	var previewButton = root.querySelector( '[data-arnsmesu-sr-preview]' );
	var applyButton = root.querySelector( '[data-arnsmesu-sr-apply]' );
	var scanButton = root.querySelector( '[data-arnsmesu-sr-scan]' );
	var status = root.querySelector( '[data-arnsmesu-sr-status]' );
	var result = root.querySelector( '[data-arnsmesu-sr-result]' );
	var hostsBox = root.querySelector( '[data-arnsmesu-sr-hosts]' );
	var runsBox = root.querySelector( '[data-arnsmesu-sr-runs]' );
	var maxPairs = 5;
	var previewed = null;
	var lastPreview = null;
	var busy = false;

	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text !== undefined ) {
			node.textContent = text;
		}
		return node;
	}

	/** printf for the translated strings: %s, %d and %1$d style placeholders. */
	function format( text ) {
		var args = arguments;
		var next = 0;
		return String( text ).replace( /%(\d+\$)?[sd]/g, function ( match, position ) {
			var index = position ? parseInt( position, 10 ) : ++next;
			return String( args[ index ] );
		} );
	}

	function say( message ) {
		status.textContent = message || '';
	}

	/* Fields ------------------------------------------------------------- */

	function pairRows() {
		return Array.prototype.slice.call( pairsBox.querySelectorAll( '[data-arnsmesu-sr-pair]' ) );
	}

	function syncPairButtons() {
		var rows = pairRows();
		rows.forEach( function ( row ) {
			row.querySelector( '[data-arnsmesu-sr-remove]' ).hidden = rows.length < 2;
		} );
		addButton.hidden = rows.length >= maxPairs;
	}

	function addPair( search, replace ) {
		var row = template.content.firstElementChild.cloneNode( true );
		row.querySelector( '[data-arnsmesu-sr-search]' ).value = search || '';
		row.querySelector( '[data-arnsmesu-sr-replace]' ).value = replace || '';
		pairsBox.appendChild( row );
		syncPairButtons();
		return row;
	}

	function settings() {
		var pairs = pairRows()
			.map( function ( row ) {
				return [ row.querySelector( '[data-arnsmesu-sr-search]' ).value, row.querySelector( '[data-arnsmesu-sr-replace]' ).value ];
			} )
			.filter( function ( pair ) {
				return pair[ 0 ] !== '';
			} );
		var options = {};
		root.querySelectorAll( '[data-arnsmesu-sr-option]' ).forEach( function ( box ) {
			options[ box.getAttribute( 'data-arnsmesu-sr-option' ) ] = box.checked;
		} );
		var tables = Array.prototype.map.call( root.querySelectorAll( '[data-arnsmesu-sr-table]:checked' ), function ( box ) {
			return box.value;
		} );
		return { pairs: pairs, options: options, tables: tables };
	}

	function requestFields( current ) {
		return {
			pairs: JSON.stringify( current.pairs ),
			options: JSON.stringify( current.options ),
			tables: JSON.stringify( current.tables )
		};
	}

	/** Any change to the settings closes the run button until the next preview. */
	function invalidate() {
		previewed = null;
		applyButton.disabled = true;
	}

	function setBusy( state ) {
		busy = state;
		root.querySelectorAll( 'button' ).forEach( function ( button ) {
			if ( button !== applyButton ) {
				button.disabled = state;
			}
		} );
		applyButton.disabled = state || previewed === null;
	}

	/* Requests ----------------------------------------------------------- */

	function request( fields ) {
		var body = new FormData();
		body.append( 'action', 'arnsmesu_search_replace' );
		body.append( 'nonce', cfg.nonce );
		Object.keys( fields ).forEach( function ( name ) {
			body.append( name, fields[ name ] );
		} );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json().catch( function () {
					return null;
				} );
			} )
			.then( function ( payload ) {
				if ( ! payload || ! payload.success ) {
					throw new Error( payload && payload.data && payload.data.message ? payload.data.message : t.failed );
				}
				return payload.data;
			} );
	}

	function steps( job, total ) {
		return request( { 'do': 'step', job: job } ).then( function ( data ) {
			if ( data.done ) {
				return data;
			}
			say( format( t.working, Math.min( data.index + 1, total ), total, data.table ) );
			return steps( job, total );
		} );
	}

	/** Start a job and follow it to the end. */
	function job( mode, fields ) {
		var start = { 'do': 'start', mode: mode };
		Object.keys( fields || {} ).forEach( function ( name ) {
			start[ name ] = fields[ name ];
		} );
		setBusy( true );
		return request( start ).then( function ( started ) {
			return steps( started.job, started.total );
		} );
	}

	function fail( problem ) {
		say( problem && problem.message ? problem.message : t.failed );
	}

	/* Results ------------------------------------------------------------ */

	function notice( text ) {
		var box = el( 'div', 'arnsmesu-notice' );
		box.appendChild( el( 'p', '', text ) );
		return box;
	}

	function renderSummary( data ) {
		result.textContent = '';
		if ( data.unsafe ) {
			result.appendChild( notice( format( t.unsafe, data.unsafe ) ) );
		}
		if ( data.failed ) {
			result.appendChild( notice( format( t.writeFailed, data.failed ) ) );
		}
		if ( data.mode === 'apply' && data.conflicts ) {
			result.appendChild( notice( format( t.writeConflict, data.conflicts ) ) );
		}
		if ( data.skipped && data.skipped.length ) {
			result.appendChild( notice( format( t.skipped, data.skipped.join( ', ' ) ) ) );
		}
		if ( ! data.preview || ! data.preview.length ) {
			return;
		}
		var table = el( 'table', 'widefat striped arnsmesu-sr__list' );
		var head = el( 'tr' );
		[ t.item, t.change ].forEach( function ( label ) {
			head.appendChild( el( 'th', '', label ) );
		} );
		table.appendChild( el( 'thead' ) ).appendChild( head );
		var body = table.appendChild( el( 'tbody' ) );
		data.preview.forEach( function ( item ) {
			var row = el( 'tr' );
			var where = el( 'td' );
			where.appendChild( el( 'strong', '', item.label ) );
			where.appendChild( el( 'small', '', item.table + ' · ' + item.column ) );
			var change = el( 'td', 'arnsmesu-sr__change' );
			var code = el( 'code' );
			code.appendChild( document.createTextNode( item.before ) );
			code.appendChild( el( 'del', '', item.old ) );
			code.appendChild( el( 'ins', '', item.new ) );
			code.appendChild( document.createTextNode( item.after ) );
			change.appendChild( code );
			( item.kinds || [] ).forEach( function ( kind ) {
				change.appendChild( el( 'span', 'arnsmesu-sr__kind', kind ) );
			} );
			row.appendChild( where );
			row.appendChild( change );
			body.appendChild( row );
		} );
		result.appendChild( table );
		if ( data.more ) {
			result.appendChild( el( 'p', 'description', format( t.more, data.more ) ) );
		}
	}

	function renderAfter( after ) {
		if ( ! after || ( ! after.done.length && ! after.manual.length ) ) {
			return;
		}
		var box = el( 'div', 'arnsmesu-notice arnsmesu-sr__after' );
		[ [ t.afterDone, after.done ], [ t.afterManual, after.manual ] ].forEach( function ( part ) {
			if ( ! part[ 1 ].length ) {
				return;
			}
			box.appendChild( el( 'p', '', part[ 0 ] ) );
			var list = el( 'ul' );
			part[ 1 ].forEach( function ( line ) {
				list.appendChild( el( 'li', '', line ) );
			} );
			box.appendChild( list );
		} );
		result.insertBefore( box, result.firstChild );
	}

	function renderRuns( runs ) {
		runsBox.textContent = '';
		if ( ! runs || ! runs.length ) {
			runsBox.appendChild( el( 'p', 'description', t.noRuns ) );
			return;
		}
		var labels = {
			done: t.statusDone,
			undone: t.statusUndone,
			partly: t.statusPartly,
			empty: t.statusEmpty,
			running: t.statusRunning
		};
		var list = el( 'ul', 'arnsmesu-sr__runs' );
		runs.forEach( function ( run ) {
			var item = el( 'li' );
			var text = el( 'div' );
			text.appendChild( el( 'strong', '', run.date ) );
			text.appendChild( el( 'span', '', ' · ' + run.user + ' · ' + format( t.fields, run.fields ) + ' · ' + ( labels[ run.status ] || run.status ) ) );
			run.pairs.forEach( function ( pair ) {
				text.appendChild( el( 'code', '', pair[ 0 ] + ' → ' + pair[ 1 ] ) );
			} );
			item.appendChild( text );
			if ( run.status === 'done' || run.status === 'running' ) {
				var undo = el( 'button', 'button', t.undo );
				undo.type = 'button';
				undo.setAttribute( 'data-arnsmesu-sr-undo', run.id );
				item.appendChild( undo );
			}
			list.appendChild( item );
		} );
		runsBox.appendChild( list );
	}

	function renderHosts( hosts ) {
		hostsBox.textContent = '';
		if ( ! hosts || ! hosts.length ) {
			hostsBox.appendChild( el( 'p', 'description', t.noHosts ) );
			return;
		}
		var list = el( 'ul', 'arnsmesu-sr__hosts' );
		hosts.forEach( function ( host ) {
			var item = el( 'li' );
			var text = el( 'div' );
			text.appendChild( el( 'strong', '', host.host ) );
			text.appendChild( el( 'span', '', ' · ' + format( t.addresses, host.count ) ) );
			text.appendChild( el( 'small', '', host.sample ) );
			text.appendChild( el( 'span', 'arnsmesu-sr__flag' + ( host.answers ? '' : ' is-bad' ), host.answers ? t.answers : t.dead ) );
			text.appendChild( el( 'span', 'arnsmesu-sr__flag' + ( host.local ? ' is-good' : '' ), host.local ? t.local : t.notLocal ) );
			item.appendChild( text );
			if ( host.external ) {
				text.appendChild( el( 'small', 'arnsmesu-sr__external', t.external ) );
				list.appendChild( item );
				return;
			}
			var fix = el( 'button', 'button', t.fix );
			fix.type = 'button';
			fix.addEventListener( 'click', function () {
				pairRows().forEach( function ( row ) {
					row.remove();
				} );
				host.pairs.forEach( function ( pair ) {
					addPair( pair[ 0 ], pair[ 1 ] );
				} );
				invalidate();
				previewButton.scrollIntoView( { behavior: 'smooth', block: 'center' } );
				previewButton.click();
			} );
			item.appendChild( fix );
			list.appendChild( item );
		} );
		hostsBox.appendChild( list );
	}

	/* Actions ------------------------------------------------------------ */

	previewButton.addEventListener( 'click', function () {
		var current = settings();
		invalidate();
		result.textContent = '';
		say( t.scanning );
		job( 'preview', requestFields( current ) )
			.then( function ( data ) {
				renderSummary( data );
				if ( data.fields > 0 ) {
					previewed = JSON.stringify( current );
					lastPreview = data;
					say( format( t.previewDone, data.fields, data.changes ) );
				} else {
					say( t.previewNone );
				}
			} )
			.catch( fail )
			.then( function () {
				setBusy( false );
			} );
	} );

	applyButton.addEventListener( 'click', function () {
		var current = settings();
		if ( JSON.stringify( current ) !== previewed ) {
			invalidate();
			say( t.previewFirst );
			return;
		}
		if ( ! window.confirm( format( t.confirmApply, lastPreview.fields, lastPreview.changes ) ) ) {
			return;
		}
		job( 'apply', requestFields( current ) )
			.then( function ( data ) {
				invalidate();
				renderSummary( data );
				renderAfter( data.after );
				renderRuns( data.runs );
				say( format( t.applyDone, data.fields, data.changes ) );
			} )
			.catch( fail )
			.then( function () {
				setBusy( false );
			} );
	} );

	scanButton.addEventListener( 'click', function () {
		hostsBox.textContent = '';
		say( t.scanning );
		job( 'scan', {} )
			.then( function ( data ) {
				renderHosts( data.hosts );
				say( '' );
			} )
			.catch( fail )
			.then( function () {
				setBusy( false );
			} );
	} );

	runsBox.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-arnsmesu-sr-undo]' );
		if ( ! button || busy || ! window.confirm( t.confirmUndo ) ) {
			return;
		}
		job( 'undo', { run: button.getAttribute( 'data-arnsmesu-sr-undo' ) } )
			.then( function ( data ) {
				result.textContent = '';
				renderAfter( data.after );
				renderRuns( data.runs );
				say( format( t.undoDone, data.restored, data.conflicts ) );
			} )
			.catch( fail )
			.then( function () {
				setBusy( false );
			} );
	} );

	addButton.addEventListener( 'click', function () {
		addPair( '', '' ).querySelector( 'input' ).focus();
		invalidate();
	} );

	pairsBox.addEventListener( 'click', function ( event ) {
		var remove = event.target.closest( '[data-arnsmesu-sr-remove]' );
		if ( remove ) {
			remove.closest( '[data-arnsmesu-sr-pair]' ).remove();
			syncPairButtons();
			invalidate();
		}
	} );

	root.querySelectorAll( '[data-arnsmesu-sr-tables]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var all = button.getAttribute( 'data-arnsmesu-sr-tables' ) === 'all';
			root.querySelectorAll( '[data-arnsmesu-sr-table]' ).forEach( function ( box ) {
				box.checked = all;
			} );
			invalidate();
		} );
	} );

	root.addEventListener( 'input', invalidate );
	root.addEventListener( 'change', invalidate );

	// The panel sits inside the Site Utilities settings form: Enter in a field must not save the settings.
	root.addEventListener( 'keydown', function ( event ) {
		if ( event.key === 'Enter' && event.target.matches( 'input' ) ) {
			event.preventDefault();
		}
	} );

	addPair( '', '' );
	renderRuns( cfg.runs );
}() );
