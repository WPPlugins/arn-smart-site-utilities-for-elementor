/**
 * Product interest (ARN Smart Site Utilities for Elementor): counts the view of
 * a product page once per browser session (sessionStorage) with one small
 * request after the page has loaded, so cached pages are counted too. Only the
 * product is sent; nothing identifies the visitor.
 */
(function () {
	"use strict";

	var config = window.arnsmesuShopInterest || {};
	if (!config.url || !config.product) {
		return;
	}

	var key = "arnvxShopViewed" + config.product;
	try {
		if (window.sessionStorage.getItem(key)) {
			return;
		}
		window.sessionStorage.setItem(key, "1");
	} catch (error) {}

	var data = new FormData();
	data.append("action", config.action);
	data.append("product", String(config.product));
	if (navigator.sendBeacon && navigator.sendBeacon(config.url, data)) {
		return;
	}
	if (window.fetch) {
		window.fetch(config.url, { method: "POST", body: data, credentials: "same-origin", keepalive: true }).catch(function () {});
	}
})();
