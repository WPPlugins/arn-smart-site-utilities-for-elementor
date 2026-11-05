/**
 * Push Notifications (VDX-F-056): Smart Features → Push Notifications.
 *
 * - "Check setup": asks the service worker address from this browser and tells
 *   whether a script answers (a page cache that ignores query strings answers
 *   with the front page instead).
 * - "Send a test to my browsers": the REST route "test" with the REST nonce.
 */
(function () {
	"use strict";

	var config = window.arnsmesuPushAdmin;
	if (!config) {
		return;
	}
	var i18n = config.i18n;

	function checkSetup(button) {
		var result = document.querySelector("[data-arnsmesu-push-check-result]");
		result.textContent = i18n.checking;
		button.disabled = true;
		window.fetch(config.sw, { cache: "no-store", credentials: "omit" }).then(function (response) {
			var type = response.headers.get("Content-Type") || "";
			return response.text().then(function (body) {
				var script = response.ok && type.indexOf("javascript") !== -1 && body.indexOf("arnvx-push-sw") !== -1;
				result.textContent = script ? i18n.swOk : i18n.swHtml;
			});
		}).catch(function () {
			result.textContent = i18n.swFailed;
		}).then(function () {
			button.disabled = false;
		});
	}

	function sendTest(button) {
		var result = document.querySelector("[data-arnsmesu-push-test-result]");
		button.disabled = true;
		window.fetch(String(config.rest).replace(/\/+$/, "") + "/test", {
			method: "POST",
			headers: {
				"Content-Type": "application/json",
				"X-WP-Nonce": config.nonce,
			},
			body: "{}",
			credentials: "same-origin",
		}).then(function (response) {
			if (404 === response.status) {
				result.textContent = i18n.testNone;
			} else {
				result.textContent = response.ok ? i18n.testSent : i18n.testError;
			}
		}).catch(function () {
			result.textContent = i18n.testError;
		}).then(function () {
			button.disabled = false;
		});
	}

	document.addEventListener("click", function (event) {
		var target = event.target.closest("button");
		if (!target) {
			return;
		}
		if (target.hasAttribute("data-arnsmesu-push-check")) {
			checkSetup(target);
		} else if (target.hasAttribute("data-arnsmesu-push-test")) {
			sendTest(target);
		}
	});
})();
