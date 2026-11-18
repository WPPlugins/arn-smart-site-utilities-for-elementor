/**
 * Site Utilities Header & Footer Builder — front-end behaviour.
 *
 *   sticky header   .is-stuck once the page scrolls; "smart" hides the header
 *                   on the way down and shows it again on the way up
 *   side panel      menu buttons open their panel; Escape, the backdrop and
 *                   the close button shut it; Tab stays inside it; focus
 *                   returns to the button
 *   search layer    same behaviour as the panel
 *   sub-menus       in the panel each parent item gets a fold-open button;
 *                   in the bar a first tap on a touch screen opens the sub-menu,
 *                   a tap elsewhere closes it, Escape closes it and returns
 *                   focus to its link; aria-expanded follows;
 *                   a bar sub-menu that would reach past the window opens
 *                   from the end edge of its item
 */
( function () {
	'use strict';

	var opened = null;
	var opener = null;
	var home = null;

	/*
	 * An open layer moves to the end of <body>. Inside the header it would stay
	 * in the header's stacking context (.arnsmesu-hf has z-index 50) and open under
	 * the admin bar and other fixed page tools. A placeholder keeps its place for
	 * the way back; the layout's link hover color goes with it.
	 */
	function lift( layer ) {
		var header = layer.closest( '.arnsmesu-hf' );
		if ( header ) {
			var hover = window.getComputedStyle( header ).getPropertyValue( '--arnsmesu-hf-hover' ).trim();
			if ( hover ) {
				layer.style.setProperty( '--arnsmesu-hf-hover', hover );
			}
		}
		home = document.createComment( 'arnsmesu-hf-layer' );
		layer.parentNode.insertBefore( home, layer );
		document.body.appendChild( layer );
	}

	function putBack( layer ) {
		if ( home && home.parentNode ) {
			home.parentNode.replaceChild( layer, home );
		}
		home = null;
	}

	function closeLayer( keepScroll ) {
		if ( ! opened ) {
			return;
		}
		opened.hidden = true;
		putBack( opened );
		document.body.classList.remove( 'arnsmesu-hf-locked' );
		if ( opener ) {
			opener.setAttribute( 'aria-expanded', 'false' );
			// After a link on the same page the focus goes back without scrolling up to the menu button.
			opener.focus( keepScroll ? { preventScroll: true } : undefined );
		}
		opened = null;
		opener = null;
	}

	function openLayer( layer, button ) {
		closeLayer();
		lift( layer );
		layer.hidden = false;
		opened = layer;
		opener = button;
		button.setAttribute( 'aria-expanded', 'true' );
		document.body.classList.add( 'arnsmesu-hf-locked' );
		var field = layer.querySelector( 'input[type="search"], a, button' );
		if ( field ) {
			field.focus();
		}
	}

	/* The open layer is a modal dialog: Tab goes from its last control back to its first. */
	function keepFocus( event ) {
		var controls = Array.prototype.filter.call(
			opened.querySelectorAll( 'a[href], button, input, select, textarea, [tabindex]' ),
			function ( control ) {
				return ! control.disabled && control.getAttribute( 'tabindex' ) !== '-1' && control.getClientRects().length > 0;
			}
		);
		if ( ! controls.length ) {
			return;
		}
		var first = controls[ 0 ];
		var last = controls[ controls.length - 1 ];
		var inside = opened.contains( document.activeElement );
		if ( event.shiftKey && ( document.activeElement === first || ! inside ) ) {
			event.preventDefault();
			last.focus();
		} else if ( ! event.shiftKey && ( document.activeElement === last || ! inside ) ) {
			event.preventDefault();
			first.focus();
		}
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-arnsmesu-hf-open]' );
		if ( button ) {
			var layer = document.getElementById( button.getAttribute( 'data-arnsmesu-hf-open' ) );
			if ( layer ) {
				event.preventDefault();
				openLayer( layer, button );
			}
			return;
		}
		if ( opened && ( event.target.closest( '[data-arnsmesu-hf-close]' ) || event.target === opened ) ) {
			closeLayer();
			return;
		}
		// A link in the open panel (an anchor on a one-page site too) closes it, so the page unlocks and shows the target.
		if ( opened && opened.contains( event.target ) && event.target.closest( 'a[href]' ) ) {
			closeLayer( true );
		}
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( event.key === 'Escape' ) {
			if ( opened ) {
				closeLayer();
			} else {
				closeMenus();
			}
		} else if ( event.key === 'Tab' && opened ) {
			keepFocus( event );
		}
	} );

	/* Sub-menus ---------------------------------------------------------- */

	/** The down arrow of a sub-menu button, the same line icon the server draws. */
	function chevron() {
		var ns = 'http://www.w3.org/2000/svg';
		var svg = document.createElementNS( ns, 'svg' );
		var attributes = {
			'class': 'arnsmesu-hf-icon',
			viewBox: '0 0 24 24',
			fill: 'none',
			stroke: 'currentColor',
			'stroke-width': '1.8',
			'stroke-linecap': 'round',
			'stroke-linejoin': 'round',
			'aria-hidden': 'true'
		};
		Object.keys( attributes ).forEach( function ( name ) {
			svg.setAttribute( name, attributes[ name ] );
		} );
		var path = document.createElementNS( ns, 'path' );
		path.setAttribute( 'd', 'm7 10 5 5 5-5' );
		svg.appendChild( path );
		return svg;
	}

	function addSubToggles( root ) {
		root.querySelectorAll( '.arnsmesu-hf-panel__list .menu-item-has-children' ).forEach( function ( item ) {
			if ( item.querySelector( ':scope > .arnsmesu-hf-subtoggle' ) ) {
				return;
			}
			var toggle = document.createElement( 'button' );
			toggle.type = 'button';
			toggle.className = 'arnsmesu-hf-subtoggle';
			toggle.setAttribute( 'aria-expanded', 'false' );
			toggle.setAttribute( 'aria-label', item.querySelector( 'a' ) ? item.querySelector( 'a' ).textContent.trim() : '' );
			toggle.appendChild( chevron() );
			toggle.addEventListener( 'click', function () {
				var open = item.classList.toggle( 'is-open' );
				toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			} );
			item.insertBefore( toggle, item.querySelector( '.sub-menu' ) );
		} );
	}

	/* The link of a bar item: its first child element. */
	function itemLink( item ) {
		for ( var i = 0; i < item.children.length; i++ ) {
			if ( item.children[ i ].tagName === 'A' ) {
				return item.children[ i ];
			}
		}
		return null;
	}

	/* aria-expanded of a top-level link that opens a sub-menu (set by ARNSMESU_HF_Render::popup_attributes()). */
	function setExpanded( item, open ) {
		var link = itemLink( item );
		if ( link && link.getAttribute( 'aria-expanded' ) !== null ) {
			link.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		}
	}

	/*
	 * A bar sub-menu opens from the start edge of its item. Near the end of the
	 * row it would reach past the window: cut off when open, and a sideways
	 * scroll for the page even while hidden. Such a sub-menu (a nested one is
	 * measured after its parent) opens from the end edge instead.
	 */
	function placeSubMenus( subs ) {
		var width = document.documentElement.clientWidth;
		subs.forEach( function ( sub ) {
			sub.classList.remove( 'arnsmesu-hf-sub--end' );
			var box = sub.getBoundingClientRect();
			var past = window.getComputedStyle( sub ).direction === 'rtl' ? box.left < 0 : box.right > width;
			if ( past ) {
				sub.classList.add( 'arnsmesu-hf-sub--end' );
			}
		} );
	}

	function watchSubMenus() {
		var subs = document.querySelectorAll( '.arnsmesu-hf-menu__list .sub-menu' );
		if ( ! subs.length ) {
			return;
		}
		var queued = false;
		function queue() {
			if ( ! queued ) {
				queued = true;
				window.requestAnimationFrame( function () {
					queued = false;
					placeSubMenus( subs );
				} );
			}
		}
		placeSubMenus( subs );
		window.addEventListener( 'resize', queue );
		// Web fonts change the width of the menu items.
		if ( document.fonts && document.fonts.ready ) {
			document.fonts.ready.then( queue );
		}
	}

	/*
	 * Escape without an open layer: a bar sub-menu holding the focus closes (it
	 * stays closed until the focus or the pointer leaves it) with the focus back
	 * on its top-level link.
	 */
	function closeMenus() {
		var active = document.activeElement;
		var item = active && active.closest ? active.closest( '.arnsmesu-hf-menu__list > li' ) : null;
		if ( ! item || ! item.classList.contains( 'menu-item-has-children' ) ) {
			return;
		}
		item.classList.remove( 'is-open' );
		item.classList.add( 'is-closed' );
		setExpanded( item, false );
		var link = itemLink( item );
		if ( link ) {
			link.focus();
		}
	}

	// Keyboard: a sub-menu opens with the focus inside its item (CSS :focus-within); aria-expanded follows.
	document.addEventListener( 'focusin', function ( event ) {
		document.querySelectorAll( '.arnsmesu-hf-menu__list > .menu-item-has-children' ).forEach( function ( item ) {
			var inside = item.contains( event.target );
			if ( ! inside ) {
				item.classList.remove( 'is-closed' );
			}
			setExpanded( item, inside && ! item.classList.contains( 'is-closed' ) );
		} );
	} );

	// A sub-menu closed with Escape opens again once the pointer moves over it.
	document.addEventListener( 'mouseover', function ( event ) {
		var item = event.target.closest ? event.target.closest( '.arnsmesu-hf-menu__list > li.is-closed' ) : null;
		if ( item ) {
			item.classList.remove( 'is-closed' );
		}
	} );

	/*
	 * Touch screens have no hover: the first tap on a parent link opens its
	 * sub-menu. A tap elsewhere closes open bar sub-menus.
	 */
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest( '.arnsmesu-hf-menu__list .menu-item-has-children > a' );
		if ( link && window.matchMedia( '(hover: none)' ).matches ) {
			var item = link.parentElement;
			if ( ! item.classList.contains( 'is-open' ) ) {
				event.preventDefault();
				Array.prototype.forEach.call( item.parentElement.children, function ( other ) {
					if ( other !== item && other.classList.contains( 'is-open' ) ) {
						other.classList.remove( 'is-open' );
						setExpanded( other, false );
					}
				} );
				item.classList.add( 'is-open' );
				setExpanded( item, true );
			}
		}
		document.querySelectorAll( '.arnsmesu-hf-menu__list .is-open' ).forEach( function ( open ) {
			if ( ! open.contains( event.target ) ) {
				open.classList.remove( 'is-open' );
				setExpanded( open, false );
			}
		} );
	} );

	/* Sticky header ------------------------------------------------------ */

	/*
	 * The height of the visible sticky header, for links to a spot on the page
	 * (scroll padding in arnsmesu-hf.css): --arnsmesu-hf-sticky-height on <html>,
	 * 0 while a smart header is hidden. The same value also goes out as
	 * --vxhf-sticky-height, the name the Vendix theme reads to keep its sticky
	 * blog sidebar below a Header & Footer header.
	 */
	function publishHeight( header, height ) {
		var visible = ! header.classList.contains( 'is-hidden' );
		var value = ( visible ? height : 0 ) + 'px';
		document.documentElement.style.setProperty( '--arnsmesu-hf-sticky-height', value );
		document.documentElement.style.setProperty( '--vxhf-sticky-height', value );
	}

	/*
	 * Height of an admin bar that scrolls away with the page (phones, up to 600px): the header
	 * sticks at the top of the window only after it, so it never sits under the bar (arnsmesu-hf.css).
	 */
	function scrollingBarHeight() {
		var bar = document.getElementById( 'wpadminbar' );
		return bar && window.getComputedStyle( bar ).position === 'absolute' ? bar.offsetHeight : 0;
	}

	function watchSticky( header ) {
		var smart = header.getAttribute( 'data-arnsmesu-hf-sticky' ) === 'smart';
		var last = window.scrollY;
		var ticking = false;
		var height = header.offsetHeight;
		function update() {
			var y = window.scrollY;
			var hidden = header.classList.contains( 'is-hidden' );
			header.classList.toggle( 'is-stuck', y > Math.max( 4, scrollingBarHeight() ) );
			if ( smart ) {
				header.classList.toggle( 'is-hidden', y > last && y > header.offsetHeight && ! opened );
				if ( hidden !== header.classList.contains( 'is-hidden' ) ) {
					publishHeight( header, height );
				}
			}
			last = y;
			ticking = false;
		}
		// The header height changes while it sticks (a smaller bar) and with the screen width.
		if ( 'ResizeObserver' in window ) {
			new ResizeObserver( function () {
				height = header.offsetHeight;
				publishHeight( header, height );
			} ).observe( header );
		}
		publishHeight( header, height );
		window.addEventListener( 'scroll', function () {
			if ( ! ticking ) {
				ticking = true;
				window.requestAnimationFrame( update );
			}
		}, { passive: true } );
		update();
	}

	function start() {
		addSubToggles( document );
		watchSubMenus();
		document.querySelectorAll( '.arnsmesu-hf[data-arnsmesu-hf-sticky]' ).forEach( watchSticky );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
