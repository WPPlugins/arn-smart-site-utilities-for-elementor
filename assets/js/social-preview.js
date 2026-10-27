( function () {
	'use strict';

	var card = document.querySelector( '[data-arnsmesu-social]' );
	if ( ! card ) {
		return;
	}
	var title = document.getElementById( '_arnsmesu_social_title' );
	var description = document.getElementById( '_arnsmesu_social_description' );
	var image = document.getElementById( '_arnsmesu_social_image' );
	if ( ! title || ! description || ! image ) {
		return;
	}
	var imageBox = card.querySelector( '[data-arnsmesu-social-image]' );
	var titleBox = card.querySelector( '[data-arnsmesu-social-title]' );
	var descriptionBox = card.querySelector( '[data-arnsmesu-social-description]' );

	function shorten( text, limit ) {
		return text.length > limit ? text.slice( 0, limit - 1 ) + '…' : text;
	}

	function refresh() {
		var picture = image.value.trim() || card.getAttribute( 'data-fallback-image' ) || '';
		titleBox.textContent = shorten( title.value.trim() || card.getAttribute( 'data-fallback-title' ) || '', 90 );
		descriptionBox.textContent = shorten( description.value.trim() || card.getAttribute( 'data-fallback-description' ) || '', 160 );
		imageBox.style.backgroundImage = picture ? 'url("' + picture.replace( /"/g, '%22' ) + '")' : '';
		imageBox.hidden = ! picture;
	}

	[ title, description, image ].forEach( function ( field ) {
		field.addEventListener( 'input', refresh );
	} );

	var pick = document.querySelector( '[data-arnsmesu-social-pick]' );
	var clear = document.querySelector( '[data-arnsmesu-social-clear]' );
	var frame = null;

	if ( pick && window.wp && window.wp.media ) {
		pick.addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = window.wp.media( {
					title: window.arnsmesuSocial.frameTitle,
					button: { text: window.arnsmesuSocial.frameButton },
					library: { type: 'image' },
					multiple: false
				} );
				frame.on( 'select', function () {
					var chosen = frame.state().get( 'selection' ).first().toJSON();
					image.value = chosen.url;
					refresh();
				} );
			}
			frame.open();
		} );
	}

	if ( clear ) {
		clear.addEventListener( 'click', function () {
			image.value = '';
			refresh();
		} );
	}

	refresh();
}() );
