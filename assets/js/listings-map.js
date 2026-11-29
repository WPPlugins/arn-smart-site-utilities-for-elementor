/**
 * Listings map (ARN Smart Site Utilities, VDX-F-072 b): a small raster tile map without a
 * map library. It draws the tiles of the tile address in a grid and the listings as marker
 * buttons with a popup (title, price, link); drag, mouse wheel, the +/- buttons and the
 * keyboard (+, -, arrows on the focused map) move and zoom it. An approximate location is a
 * circle. With data-click-to-load="1" no tile is requested before "Show map" is pressed;
 * otherwise the map starts when it scrolls into view. It opens on the markers' area.
 *
 * Markup (templates/listings/map.php), all under one class prefix:
 *   .PREFIX                root; data-tiles (address with {z} {x} {y}), data-zoom (closest
 *                          zoom of the first view), data-click-to-load, data-label; data-pick
 *                          "<latitude input ID>,<longitude input ID>,<decimals>" makes it a
 *                          location picker: a click (not a drag) writes the point into the two
 *                          inputs and moves one marker there; typing in the inputs moves it too
 *   .PREFIX__placeholder   shown before the map, with the button .PREFIX__load
 *   .PREFIX__attribution   attribution of the tiles, always visible
 *   script.PREFIX__data    JSON: { markers: [ { lat, lng, title, price, url, approx } ], text: {…} }
 * The only global is window[ GLOBAL ].init( scope ), which starts the maps inside scope.
 * A copy for another plugin changes PREFIX and GLOBAL only.
 */
( function () {
	'use strict';

	var PREFIX = 'arnsmesu-lst-map';
	var GLOBAL = 'arnsmesuListingsMap';

	var TILE = 256;
	var MIN_ZOOM = 2;
	var MAX_ZOOM = 18;
	// Closest zoom of a single approximate location, and its circle (two decimals are up to ~800 m off).
	var APPROX_ZOOM = 13;
	var APPROX_METERS = 800;
	var PAN_STEP = 80;
	var FIT_PADDING = 40;
	var uid = 0;

	function cls( part ) {
		return PREFIX + '__' + part;
	}

	function clamp( value, min, max ) {
		return Math.max( min, Math.min( max, value ) );
	}

	function make( tag, className, parent ) {
		var node = document.createElement( tag );
		node.className = className;
		if ( parent ) {
			parent.appendChild( node );
		}
		return node;
	}

	// World pixel of a coordinate at a zoom (Web Mercator).
	function project( lat, lng, zoom ) {
		var size = TILE * Math.pow( 2, zoom );
		var sin = Math.sin( clamp( lat, -85, 85 ) * Math.PI / 180 );
		return {
			x: ( lng + 180 ) / 360 * size,
			y: ( 0.5 - Math.log( ( 1 + sin ) / ( 1 - sin ) ) / ( 4 * Math.PI ) ) * size
		};
	}

	function ListingsMap( root ) {
		var data = {};
		var pick = ( root.getAttribute( 'data-pick' ) || '' ).split( ',' );
		try {
			data = JSON.parse( root.querySelector( 'script.' + cls( 'data' ) ).textContent );
		} catch ( error ) {
			data = {};
		}
		// Location picker: the two coordinate inputs and the decimals they keep.
		this.pick = pick.length === 3 && document.getElementById( pick[ 0 ] ) && document.getElementById( pick[ 1 ] ) ? {
			lat: document.getElementById( pick[ 0 ] ),
			lng: document.getElementById( pick[ 1 ] ),
			decimals: clamp( parseInt( pick[ 2 ], 10 ) || 6, 0, 6 ),
			marker: null
		} : null;
		this.root = root;
		this.tiles = root.getAttribute( 'data-tiles' ) || '';
		this.maxFit = clamp( parseInt( root.getAttribute( 'data-zoom' ), 10 ) || 12, MIN_ZOOM, MAX_ZOOM );
		this.markers = Array.isArray( data.markers ) ? data.markers : [];
		this.text = data.text || {};
		this.zoom = MIN_ZOOM;
		this.center = { x: 0, y: 0 };
		this.nodes = {};
		this.active = null;
		this.frame = 0;
	}

	ListingsMap.prototype.start = function () {
		var self = this;
		var root = this.root;
		var help;
		var bar;

		root.classList.add( PREFIX + '--ready' );
		help = make( 'p', cls( 'help' ), root );
		help.id = PREFIX + '-help-' + ( ++uid );
		help.textContent = this.text.keys || '';
		this.view = make( 'div', cls( 'view' ) );
		this.view.tabIndex = 0;
		this.view.setAttribute( 'role', 'region' );
		this.view.setAttribute( 'aria-label', root.getAttribute( 'data-label' ) || '' );
		this.view.setAttribute( 'aria-describedby', help.id );
		root.insertBefore( this.view, root.firstChild );
		this.layer = make( 'div', cls( 'tiles' ), this.view );
		this.pins = make( 'div', cls( 'pins' ), this.view );
		this.popup = make( 'div', cls( 'popup' ), this.view );
		this.popup.hidden = true;
		this.popup.setAttribute( 'role', 'group' );

		bar = make( 'div', cls( 'zoom' ), root );
		[ [ 1, this.text.zoomIn, '+' ], [ -1, this.text.zoomOut, '−' ] ].forEach( function ( item ) {
			var button = make( 'button', cls( 'zoom-button' ), bar );
			button.type = 'button';
			button.textContent = item[ 2 ];
			button.setAttribute( 'aria-label', item[ 1 ] || item[ 2 ] );
			button.addEventListener( 'click', function () {
				self.zoomAt( item[ 0 ] );
			} );
		} );

		this.markers.forEach( function ( marker ) {
			if ( marker.approx ) {
				marker.circle = make( 'span', cls( 'circle' ), self.pins );
			}
			marker.node = make( 'button', cls( 'pin' ) + ( marker.approx ? ' ' + cls( 'pin' ) + '--approx' : '' ), self.pins );
			marker.node.type = 'button';
			marker.node.setAttribute( 'aria-label', marker.title + ( marker.price ? ', ' + marker.price : '' ) );
			marker.node.setAttribute( 'aria-expanded', 'false' );
			marker.node.addEventListener( 'click', function () {
				self.open( marker );
			} );
			// A marker reached with Tab comes into view.
			marker.node.addEventListener( 'focus', function () {
				self.reveal( marker, FIT_PADDING );
			} );
		} );
		if ( this.pick ) {
			this.startPick();
		}

		this.listen();
		this.fit();
	};

	// The picker's marker follows the inputs; it is only drawn while they hold a valid point.
	ListingsMap.prototype.startPick = function () {
		var self = this;
		var marker = { lat: 0, lng: 0, approx: false };
		marker.node = make( 'span', cls( 'pin' ) + ' ' + cls( 'pin' ) + '--pick', this.pins );
		marker.node.setAttribute( 'aria-hidden', 'true' );
		this.pick.marker = marker;
		[ this.pick.lat, this.pick.lng ].forEach( function ( input ) {
			input.addEventListener( 'change', function () {
				if ( self.readPick() ) {
					self.reveal( marker, FIT_PADDING );
				}
				self.draw();
			} );
		} );
		this.readPick();
	};

	ListingsMap.prototype.readPick = function () {
		var marker = this.pick.marker;
		var lat = parseFloat( this.pick.lat.value );
		var lng = parseFloat( this.pick.lng.value );
		var valid = isFinite( lat ) && isFinite( lng ) && Math.abs( lat ) <= 85 && Math.abs( lng ) <= 180;
		marker.lat = valid ? lat : 0;
		marker.lng = valid ? lng : 0;
		marker.node.hidden = ! valid;
		this.markers = valid ? [ marker ] : [];
		return valid;
	};

	// Writes the point under a click (screen pixels) into the inputs.
	ListingsMap.prototype.pickAt = function ( clientX, clientY ) {
		var box = this.view.getBoundingClientRect();
		var size = TILE * Math.pow( 2, this.zoom );
		var x = this.center.x - this.view.clientWidth / 2 + clientX - box.left;
		var y = this.center.y - this.view.clientHeight / 2 + clientY - box.top;
		var n = Math.PI * ( 1 - 2 * y / size );
		var lng = ( ( ( ( x / size ) % 1 ) + 1 ) % 1 ) * 360 - 180;
		var lat = Math.atan( ( Math.exp( n ) - Math.exp( -n ) ) / 2 ) * 180 / Math.PI;
		this.pick.lat.value = clamp( lat, -85, 85 ).toFixed( this.pick.decimals );
		this.pick.lng.value = lng.toFixed( this.pick.decimals );
		this.readPick();
		this.draw();
	};

	ListingsMap.prototype.listen = function () {
		var self = this;
		var view = this.view;
		var drag = null;
		var wheelAt = 0;

		view.addEventListener( 'pointerdown', function ( event ) {
			if ( event.button !== 0 || event.target.closest( 'button, a' ) ) {
				return;
			}
			drag = { x: event.clientX, y: event.clientY, cx: self.center.x, cy: self.center.y, id: event.pointerId };
			view.setPointerCapture( event.pointerId );
			view.classList.add( cls( 'view' ) + '--drag' );
		} );
		view.addEventListener( 'pointermove', function ( event ) {
			if ( ! drag || drag.id !== event.pointerId ) {
				return;
			}
			self.center.x = drag.cx - ( event.clientX - drag.x );
			self.center.y = drag.cy - ( event.clientY - drag.y );
			self.request();
		} );
		[ 'pointerup', 'pointercancel' ].forEach( function ( type ) {
			view.addEventListener( type, function ( event ) {
				// In a picker a click without a drag picks the point.
				if ( drag && self.pick && type === 'pointerup' && Math.abs( event.clientX - drag.x ) + Math.abs( event.clientY - drag.y ) < 5 ) {
					self.pickAt( event.clientX, event.clientY );
				}
				drag = null;
				view.classList.remove( cls( 'view' ) + '--drag' );
			} );
		} );
		view.addEventListener( 'wheel', function ( event ) {
			var box = view.getBoundingClientRect();
			event.preventDefault();
			if ( Date.now() - wheelAt < 250 || event.deltaY === 0 ) {
				return;
			}
			wheelAt = Date.now();
			self.zoomAt( event.deltaY < 0 ? 1 : -1, event.clientX - box.left, event.clientY - box.top );
		}, { passive: false } );
		view.addEventListener( 'keydown', function ( event ) {
			var moves = { ArrowLeft: [ -PAN_STEP, 0 ], ArrowRight: [ PAN_STEP, 0 ], ArrowUp: [ 0, -PAN_STEP ], ArrowDown: [ 0, PAN_STEP ] };
			if ( event.target !== view ) {
				return;
			}
			if ( event.key === '+' || event.key === '=' ) {
				self.zoomAt( 1 );
			} else if ( event.key === '-' || event.key === '_' ) {
				self.zoomAt( -1 );
			} else if ( moves[ event.key ] ) {
				self.center.x += moves[ event.key ][ 0 ];
				self.center.y += moves[ event.key ][ 1 ];
				self.request();
			} else {
				return;
			}
			event.preventDefault();
		} );
		this.root.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Escape' && self.active ) {
				self.close( true );
			}
		} );
		// The browser scrolls a clipped box to show a focused child; the map moves itself instead.
		view.addEventListener( 'scroll', function () {
			view.scrollLeft = 0;
			view.scrollTop = 0;
		} );
		window.addEventListener( 'resize', function () {
			self.request();
		} );
	};

	// Centers the map on a marker that is closer than margin to an edge (top: room for the popup).
	ListingsMap.prototype.reveal = function ( marker, top ) {
		var width = this.view.clientWidth;
		var height = this.view.clientHeight;
		var point = this.screen( marker, width, height, TILE * Math.pow( 2, this.zoom ) );
		var world;
		if ( point.x >= FIT_PADDING && point.x <= width - FIT_PADDING && point.y >= top && point.y <= height - FIT_PADDING ) {
			return;
		}
		world = project( marker.lat, marker.lng, this.zoom );
		this.center = { x: world.x, y: world.y - Math.max( 0, top - height / 2 ) };
		this.draw();
	};

	ListingsMap.prototype.request = function () {
		var self = this;
		if ( ! this.frame ) {
			this.frame = window.requestAnimationFrame( function () {
				self.frame = 0;
				self.draw();
			} );
		}
	};

	ListingsMap.prototype.url = function ( x, y ) {
		var count = Math.pow( 2, this.zoom );
		var values = { z: this.zoom, x: ( ( x % count ) + count ) % count, y: y, s: 'a' };
		return this.tiles.replace( /\{([zxys])\}/g, function ( match, key ) {
			return String( values[ key ] );
		} );
	};

	ListingsMap.prototype.draw = function () {
		var self = this;
		var width = this.view.clientWidth;
		var height = this.view.clientHeight;
		var count = Math.pow( 2, this.zoom );
		var world = count * TILE;
		var keep = {};
		var left;
		var top;
		var x;
		var y;
		var key;
		var tile;

		this.center.x = ( ( this.center.x % world ) + world ) % world;
		this.center.y = world > height ? clamp( this.center.y, height / 2, world - height / 2 ) : world / 2;
		left = this.center.x - width / 2;
		top = this.center.y - height / 2;

		for ( y = Math.max( 0, Math.floor( top / TILE ) ); y <= Math.min( count - 1, Math.floor( ( top + height ) / TILE ) ); y++ ) {
			for ( x = Math.floor( left / TILE ); x <= Math.floor( ( left + width ) / TILE ); x++ ) {
				key = this.zoom + '/' + x + '/' + y;
				tile = this.nodes[ key ];
				if ( ! tile ) {
					tile = make( 'img', cls( 'tile' ), this.layer );
					tile.alt = '';
					tile.draggable = false;
					tile.decoding = 'async';
					tile.addEventListener( 'error', hideTile );
					tile.src = this.url( x, y );
					this.nodes[ key ] = tile;
				}
				tile.style.transform = 'translate(' + Math.round( x * TILE - left ) + 'px,' + Math.round( y * TILE - top ) + 'px)';
				keep[ key ] = true;
			}
		}
		Object.keys( this.nodes ).forEach( function ( old ) {
			if ( ! keep[ old ] ) {
				self.layer.removeChild( self.nodes[ old ] );
				delete self.nodes[ old ];
			}
		} );

		this.markers.forEach( function ( marker ) {
			var point = self.screen( marker, width, height, world );
			var radius;
			marker.node.style.transform = 'translate(' + point.x + 'px,' + point.y + 'px)';
			if ( marker.circle ) {
				radius = Math.max( 6, APPROX_METERS / ( 156543.03392 * Math.cos( marker.lat * Math.PI / 180 ) / Math.pow( 2, self.zoom ) ) );
				marker.circle.style.width = marker.circle.style.height = Math.round( radius * 2 ) + 'px';
				marker.circle.style.transform = 'translate(' + Math.round( point.x - radius ) + 'px,' + Math.round( point.y - radius ) + 'px)';
			}
		} );
		if ( this.active ) {
			this.place( this.active, width, height, world );
		}
	};

	// Screen position of a marker: the world copy nearest to the center.
	ListingsMap.prototype.screen = function ( marker, width, height, world ) {
		var point = project( marker.lat, marker.lng, this.zoom );
		var dx = point.x - this.center.x;
		dx -= Math.round( dx / world ) * world;
		return { x: Math.round( width / 2 + dx ), y: Math.round( height / 2 + point.y - this.center.y ) };
	};

	ListingsMap.prototype.place = function ( marker, width, height, world ) {
		var point = this.screen( marker, width, height, world );
		this.popup.style.left = point.x + 'px';
		this.popup.style.top = point.y + 'px';
	};

	ListingsMap.prototype.zoomAt = function ( step, x, y ) {
		var zoom = clamp( this.zoom + step, MIN_ZOOM, MAX_ZOOM );
		var width = this.view.clientWidth;
		var height = this.view.clientHeight;
		var scale;
		if ( zoom === this.zoom ) {
			return;
		}
		x = x === undefined ? width / 2 : x;
		y = y === undefined ? height / 2 : y;
		scale = Math.pow( 2, zoom - this.zoom );
		// The point under the pointer stays where it is.
		this.center.x = ( this.center.x - width / 2 + x ) * scale - x + width / 2;
		this.center.y = ( this.center.y - height / 2 + y ) * scale - y + height / 2;
		this.zoom = zoom;
		this.draw();
	};

	ListingsMap.prototype.fit = function () {
		var width = this.view.clientWidth - 2 * FIT_PADDING;
		var height = this.view.clientHeight - 2 * FIT_PADDING;
		var markers = this.markers;
		var zoom = this.maxFit;
		var box;

		function bounds( level ) {
			var result = { x1: Infinity, y1: Infinity, x2: -Infinity, y2: -Infinity };
			markers.forEach( function ( marker ) {
				var point = project( marker.lat, marker.lng, level );
				result.x1 = Math.min( result.x1, point.x );
				result.y1 = Math.min( result.y1, point.y );
				result.x2 = Math.max( result.x2, point.x );
				result.y2 = Math.max( result.y2, point.y );
			} );
			return result;
		}

		if ( ! markers.length ) {
			this.draw();
			return;
		}
		if ( markers.length === 1 && markers[ 0 ].approx ) {
			zoom = Math.min( zoom, APPROX_ZOOM );
		}
		for ( box = bounds( zoom ); zoom > MIN_ZOOM && ( box.x2 - box.x1 > width || box.y2 - box.y1 > height ); box = bounds( zoom ) ) {
			zoom--;
		}
		this.zoom = zoom;
		this.center = { x: ( box.x1 + box.x2 ) / 2, y: ( box.y1 + box.y2 ) / 2 };
		this.draw();
	};

	ListingsMap.prototype.open = function ( marker ) {
		var self = this;
		var link;
		var close;
		this.close( false );
		this.popup.textContent = '';
		this.popup.setAttribute( 'aria-label', marker.title );
		link = make( 'a', cls( 'popup-title' ), this.popup );
		link.href = marker.url;
		link.textContent = marker.title;
		if ( marker.price ) {
			make( 'span', cls( 'popup-price' ), this.popup ).textContent = marker.price;
		}
		if ( marker.approx ) {
			make( 'span', cls( 'popup-note' ), this.popup ).textContent = this.text.approx || '';
		}
		close = make( 'button', cls( 'popup-close' ), this.popup );
		close.type = 'button';
		close.textContent = '×';
		close.setAttribute( 'aria-label', this.text.close || '×' );
		close.addEventListener( 'click', function () {
			self.close( true );
		} );
		this.active = marker;
		marker.node.setAttribute( 'aria-expanded', 'true' );
		this.popup.hidden = false;
		this.draw();
		this.reveal( marker, this.popup.offsetHeight + FIT_PADDING );
		link.focus();
	};

	ListingsMap.prototype.close = function ( focus ) {
		var marker = this.active;
		if ( ! marker ) {
			return;
		}
		this.active = null;
		this.popup.hidden = true;
		marker.node.setAttribute( 'aria-expanded', 'false' );
		if ( focus ) {
			marker.node.focus();
		}
	};

	function hideTile() {
		this.style.visibility = 'hidden';
	}

	function init( scope ) {
		var roots = ( scope && scope.querySelectorAll ? scope : document ).querySelectorAll( '.' + PREFIX );
		Array.prototype.forEach.call( roots, function ( root ) {
			var map;
			var load;
			var observer;
			if ( root.getAttribute( 'data-map-init' ) ) {
				return;
			}
			root.setAttribute( 'data-map-init', '1' );
			map = new ListingsMap( root );
			load = root.querySelector( '.' + cls( 'load' ) );
			if ( root.getAttribute( 'data-click-to-load' ) === '1' && load ) {
				load.addEventListener( 'click', function () {
					var placeholder = root.querySelector( '.' + cls( 'placeholder' ) );
					if ( placeholder ) {
						placeholder.parentNode.removeChild( placeholder );
					}
					map.start();
					map.view.focus();
				} );
			} else if ( 'IntersectionObserver' in window ) {
				observer = new IntersectionObserver( function ( entries ) {
					if ( entries[ 0 ].isIntersecting ) {
						observer.disconnect();
						map.start();
					}
				} );
				observer.observe( root );
			} else {
				map.start();
			}
		} );
	}

	window[ GLOBAL ] = { init: init };

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			init( document );
		} );
	} else {
		init( document );
	}
	// Elementor's editor and popups print widgets after the page loaded.
	window.addEventListener( 'elementor/frontend/init', function () {
		if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
			window.elementorFrontend.hooks.addAction( 'frontend/element_ready/global', function ( scope ) {
				init( scope && scope[ 0 ] ? scope[ 0 ] : document );
			} );
		}
	} );
}() );
