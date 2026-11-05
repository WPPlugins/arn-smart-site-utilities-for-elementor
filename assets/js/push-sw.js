/**
 * ARN Smart Site Utilities for Elementor, Push Notifications (VDX-F-056): the service worker.
 *
 * Served by ARNSMESU_Push_Worker from <home>/?arnvx_push_sw=1 after one line
 * that sets self.arnvxPush = { key: <VAPID public key>, rest: <REST base> }.
 * It is registered for the page-less scope <home>/arnvx-push/, so it controls
 * no page and has no fetch listener: it shows notifications, opens their link
 * and counts the click.
 *
 * The notification JSON (ARNSMESU_Push_Crypto::payload()): m (message ID),
 * k (click signature), title, body, url, icon, image, tag, dir, lang,
 * requireInteraction.
 */
( function () {
	'use strict';

	var config = self.arnvxPush || {};

	/**
	 * The base64url key as the bytes PushManager.subscribe() takes.
	 *
	 * @param {string} text base64url.
	 * @return {Uint8Array} Bytes.
	 */
	function keyBytes( text ) {
		var padded = ( text + '===' ).slice( 0, text.length + ( ( 4 - ( text.length % 4 ) ) % 4 ) );
		var raw = atob( padded.replace( /-/g, '+' ).replace( /_/g, '/' ) );
		var bytes = new Uint8Array( raw.length );
		for ( var i = 0; i < raw.length; i++ ) {
			bytes[ i ] = raw.charCodeAt( i );
		}
		return bytes;
	}

	/**
	 * A subscription's key as base64url.
	 *
	 * @param {PushSubscription} subscription Subscription.
	 * @param {string}           name         p256dh or auth.
	 * @return {string} base64url.
	 */
	function subscriptionKey( subscription, name ) {
		var buffer = subscription.getKey( name );
		var text = '';
		var bytes = new Uint8Array( buffer || [] );
		for ( var i = 0; i < bytes.length; i++ ) {
			text += String.fromCharCode( bytes[ i ] );
		}
		return btoa( text ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );
	}

	/**
	 * A JSON POST to a route of the module, without cookies.
	 *
	 * @param {string} route Route under the REST base.
	 * @param {Object} body  Body.
	 * @return {Promise} The request.
	 */
	function post( route, body ) {
		return fetch( config.rest + route, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( body ),
			credentials: 'omit',
			keepalive: true
		} );
	}

	self.addEventListener( 'install', function () {
		// No page waits for this worker: the new one takes over at once.
		self.skipWaiting();
	} );

	self.addEventListener( 'push', function ( event ) {
		var data = {};
		try {
			data = event.data ? event.data.json() : {};
		} catch ( error ) {
			data = {};
		}
		if ( ! data.title ) {
			return;
		}
		var options = {
			body: data.body || '',
			tag: data.tag || '',
			dir: data.dir || 'auto',
			lang: data.lang || '',
			requireInteraction: !! data.requireInteraction,
			data: {
				url: data.url || '/',
				m: data.m || 0,
				k: data.k || ''
			}
		};
		if ( data.icon ) {
			options.icon = data.icon;
			options.badge = data.icon;
		}
		if ( data.image ) {
			options.image = data.image;
		}
		event.waitUntil( self.registration.showNotification( data.title, options ) );
	} );

	self.addEventListener( 'notificationclick', function ( event ) {
		var data = event.notification.data || {};
		var url = data.url || '/';
		event.notification.close();
		var open = self.clients.matchAll( { type: 'window', includeUncontrolled: true } ).then( function ( windows ) {
			for ( var i = 0; i < windows.length; i++ ) {
				if ( windows[ i ].url === url && 'focus' in windows[ i ] ) {
					return windows[ i ].focus();
				}
			}
			return self.clients.openWindow( url );
		} );
		var count = data.m && data.k && config.rest ? post( 'click', { m: data.m, k: data.k } ).catch( function () {} ) : Promise.resolve();
		event.waitUntil( Promise.all( [ open, count ] ) );
	} );

	self.addEventListener( 'pushsubscriptionchange', function ( event ) {
		var old = event.oldSubscription;
		if ( ! config.key || ! config.rest || ! old ) {
			return;
		}
		var renew = self.registration.pushManager.subscribe( {
			userVisibleOnly: true,
			applicationServerKey: keyBytes( config.key )
		} ).then( function ( subscription ) {
			return post( 'subscriptions/sync', {
				old_endpoint: old.endpoint,
				old_auth: subscriptionKey( old, 'auth' ),
				endpoint: subscription.endpoint,
				keys: {
					p256dh: subscriptionKey( subscription, 'p256dh' ),
					auth: subscriptionKey( subscription, 'auth' )
				},
				encoding: 'aes128gcm'
			} );
		} ).catch( function () {} );
		event.waitUntil( renew );
	} );
}() );
