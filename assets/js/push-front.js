/**
 * Push Notifications (VDX-F-056): the subscribe box of the visitor's page.
 *
 * The page carries the same configuration for every visitor
 * (window.arnsmesuPush, printed by ARNSMESU_Push_Front), so cached pages work.
 * What this browser chose stays in this browser (localStorage "arnvx_push":
 * state, until, views, synced, endpoint, auth; the key of ARN Smart Vendix, so
 * a site that moves to Vendix keeps the choices); no cookie is set.
 *
 * - Two steps: the site's own box first; only "Allow" (a click of the reader)
 *   asks the browser. Then the service worker is registered from the site root
 *   address with its own scope, the browser subscribes with the site key and
 *   the subscription is sent to the site (REST "subscriptions").
 * - The box (corner card or top bar) waits for the page count, the seconds on
 *   the page and the scroll depth of the settings; "Not now", the close button
 *   and Esc hide it for the chosen days. Blocked notifications show no box.
 * - A subscriber is checked at most once a week: a changed or lost
 *   subscription is sent again, a permission taken back removes it.
 * - iPhone and iPad (iOS 16.4 or later) get web push only for sites opened
 *   from the Home Screen: elsewhere the box shows the steps to add the site.
 */
(function () {
	"use strict";

	var cfg = window.arnsmesuPush;
	if (!cfg || !cfg.text) {
		return;
	}

	// One state per site (ARNSMESU_Push_Front::config()): the sites of a network in folders share one origin.
	var STORE = cfg.store || "arnvx_push";
	var DAY = 24 * 60 * 60 * 1000;
	var WEEK = 7 * DAY;
	var DONE_SECONDS = 3;
	var text = cfg.text;

	var box = null;

	/* Browser state ------------------------------------------------------------ */

	function read() {
		try {
			var data = JSON.parse(window.localStorage.getItem(STORE) || "{}");
			return data && typeof data === "object" ? data : {};
		} catch (error) {
			return {};
		}
	}

	function write(changes) {
		var data = read();
		Object.keys(changes).forEach(function (key) {
			data[key] = changes[key];
		});
		try {
			window.localStorage.setItem(STORE, JSON.stringify(data));
		} catch (error) {}
		return data;
	}

	function now() {
		return Date.now();
	}

	function subscribed() {
		return "subscribed" === read().state;
	}

	/* Browser support ---------------------------------------------------------- */

	function pushSupported() {
		return !!window.isSecureContext && "serviceWorker" in navigator && "PushManager" in window && "Notification" in window;
	}

	function permission() {
		return "Notification" in window ? window.Notification.permission : "default";
	}

	/**
	 * iPhone and iPad: whether this is one (iPadOS names itself a Mac with a
	 * touch screen), whether the site was opened from the Home Screen and
	 * whether the system is older than iOS 16.4 (no web push at all).
	 */
	function apple() {
		var agent = navigator.userAgent || "";
		var device = /iPhone|iPad|iPod/.test(agent) || ("MacIntel" === navigator.platform && navigator.maxTouchPoints > 1);
		var version = agent.match(/OS (\d+)_(\d+)/) || agent.match(/Version\/(\d+)\.(\d+)/);
		var major = version ? parseInt(version[1], 10) : 0;
		var minor = version ? parseInt(version[2], 10) : 0;
		var standalone = true === navigator.standalone || (!!window.matchMedia && window.matchMedia("(display-mode: standalone)").matches);
		return {
			device: device,
			old: device && version !== null && (major < 16 || (16 === major && minor < 4)),
			standalone: standalone,
		};
	}

	/* Page parts ----------------------------------------------------------------- */

	function element(tag, className, content) {
		var node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (content !== undefined) {
			node.textContent = content;
		}
		return node;
	}

	function button(className, content, attribute) {
		var node = element("button", className, content);
		node.type = "button";
		if (attribute) {
			node.setAttribute(attribute, "");
		}
		return node;
	}

	/** The stylesheet, once, when the box shows. */
	function addStyles() {
		if (!cfg.css || document.getElementById("arnsmesu-push-css")) {
			return;
		}
		var link = element("link");
		link.rel = "stylesheet";
		link.href = cfg.css;
		link.id = "arnsmesu-push-css";
		link.setAttribute("data-arnsmesu-push-css", "");
		document.head.appendChild(link);
	}

	/* Requests to the site ----------------------------------------------------- */

	/**
	 * POSTs to a route of the REST base. A signed-in reader's page carries a
	 * nonce (the subscription is then linked to the account, for test
	 * notifications); a refused nonce (a page kept longer than the nonce lives)
	 * is sent again without it.
	 */
	function send(route, body, withNonce) {
		var useNonce = false !== withNonce && !!cfg.nonce;
		var headers = { "Content-Type": "application/json" };
		if (useNonce) {
			headers["X-WP-Nonce"] = cfg.nonce;
		}
		return window.fetch(String(cfg.rest).replace(/\/+$/, "") + route, {
			method: "POST",
			headers: headers,
			body: JSON.stringify(body),
			credentials: "same-origin",
		}).then(function (response) {
			if (useNonce && (401 === response.status || 403 === response.status)) {
				return send(route, body, false);
			}
			if (!response.ok) {
				var error = new Error("HTTP " + response.status);
				error.status = response.status;
				throw error;
			}
			return response;
		});
	}

	/* Subscribing ------------------------------------------------------------- */

	/** The site key as the bytes subscribe() takes. */
	function siteKey() {
		var base = String(cfg.key).replace(/-/g, "+").replace(/_/g, "/");
		var padded = base + "====".slice(0, (4 - (base.length % 4)) % 4);
		var raw = window.atob(padded);
		var bytes = new Uint8Array(raw.length);
		for (var index = 0; index < raw.length; index += 1) {
			bytes[index] = raw.charCodeAt(index);
		}
		return bytes;
	}

	/** Asks the browser; old Safari answers with a callback instead of a promise. */
	function askPermission() {
		return new Promise(function (resolve) {
			var asked = window.Notification.requestPermission(resolve);
			if (asked && "function" === typeof asked.then) {
				asked.then(resolve);
			}
		});
	}

	/** Resolves with the registration once its worker is active. */
	function activated(registration) {
		return new Promise(function (resolve, reject) {
			var worker = registration.installing || registration.waiting || registration.active;
			if (!worker || "activated" === worker.state) {
				resolve(registration);
				return;
			}
			worker.addEventListener("statechange", function () {
				if ("activated" === worker.state) {
					resolve(registration);
				} else if ("redundant" === worker.state) {
					reject(new Error("redundant"));
				}
			});
		});
	}

	function register() {
		return navigator.serviceWorker.register(cfg.sw, { scope: cfg.scope }).then(activated);
	}

	function subscribeWith(registration) {
		return registration.pushManager.subscribe({
			userVisibleOnly: true,
			applicationServerKey: siteKey(),
		});
	}

	/** This browser's subscription; with create, a lost one is made again (the permission is there). */
	function currentSubscription(create) {
		return navigator.serviceWorker.getRegistration(cfg.scope).then(function (registration) {
			if (!registration) {
				return create ? register().then(subscribeWith) : null;
			}
			return registration.pushManager.getSubscription().then(function (subscription) {
				return subscription || (create ? activated(registration).then(subscribeWith) : null);
			});
		});
	}

	/** The body of REST "subscriptions" for a browser subscription (its toJSON()). */
	function subscriptionBody(json) {
		return {
			endpoint: json.endpoint,
			keys: {
				p256dh: json.keys.p256dh,
				auth: json.keys.auth,
			},
			encoding: "aes128gcm",
			lang: cfg.lang,
		};
	}

	/**
	 * "Allow": asks the browser inside the reader's click, then subscribes.
	 * Resolves with true when subscribed, false when the reader said no.
	 */
	function allow() {
		return askPermission().then(function (answer) {
			if ("granted" !== answer) {
				return false;
			}
			return register().then(subscribeWith).then(function (subscription) {
				var json = subscription.toJSON();
				return send("/subscriptions", subscriptionBody(json)).then(function () {
					write({
						state: "subscribed",
						until: 0,
						synced: now(),
						endpoint: json.endpoint,
						auth: json.keys.auth,
					});
					return true;
				});
			});
		});
	}

	/** Forgets a subscription whose permission was taken back, on the site and in the browser. */
	function unsubscribe() {
		var state = read();
		return currentSubscription(false).then(function (subscription) {
			return subscription ? subscription.unsubscribe() : true;
		}).then(function () {
			return send("/subscriptions/delete", {
				endpoint: state.endpoint,
				auth: state.auth,
			});
		}).catch(function () {}).then(function () {
			write({
				state: "",
				endpoint: "",
				auth: "",
			});
		});
	}

	/**
	 * Once a week for a subscriber: the subscription as the browser has it now
	 * goes to the site (a new endpoint with the old one; a lost subscription is
	 * made again), a permission taken back removes it. A site that no longer
	 * knows the subscription (sync answers 404: removed after failed sends, or
	 * by the site) gets it again as a new one. A check that fails is tried again
	 * a day later, not on every page.
	 */
	function weeklyCheck() {
		var state = read();
		if (now() - (Number(state.synced) || 0) < WEEK) {
			return;
		}
		if ("granted" !== permission()) {
			unsubscribe();
			return;
		}
		currentSubscription(true).then(function (subscription) {
			var json = subscription.toJSON();
			var body = {
				endpoint: json.endpoint,
				auth: json.keys.auth,
			};
			if (json.endpoint !== state.endpoint) {
				body.keys = {
					p256dh: json.keys.p256dh,
					auth: json.keys.auth,
				};
				body.old_endpoint = state.endpoint;
				body.old_auth = state.auth;
			}
			return send("/subscriptions/sync", body).catch(function (error) {
				if (error && 404 === error.status) {
					return send("/subscriptions", subscriptionBody(json));
				}
				throw error;
			}).then(function () {
				write({
					synced: now(),
					endpoint: json.endpoint,
					auth: json.keys.auth,
				});
			});
		}).catch(function () {
			write({ synced: now() - WEEK + DAY });
		});
	}

	/* The box ------------------------------------------------------------------ */

	function closeBox() {
		if (box) {
			box.remove();
			box = null;
		}
	}

	function dismiss(days) {
		write({
			state: "dismissed",
			until: now() + days * DAY,
		});
		closeBox();
	}

	/** The box after "Allow": subscribed, or the error; then it goes. */
	function finish(result) {
		if (!box) {
			return;
		}
		// No permission: "Block", or the browser's prompt closed unanswered or kept quiet (it stays "default").
		// The box rests for the days of "Not now", as after "Not now", instead of coming back on every page.
		if (false === result) {
			dismiss(cfg.dismiss);
			return;
		}
		var message = element("div", "arnsmesu-push__done" + (result ? "" : " is-failed"));
		var mark = element("span", "arnsmesu-push__mark", result ? "✓" : "!");
		mark.setAttribute("aria-hidden", "true");
		message.appendChild(mark);
		message.appendChild(element("span", "", result ? text.done : text.failed));
		message.setAttribute("role", "status");
		box.textContent = "";
		box.appendChild(message);
		var shown = box;
		window.setTimeout(function () {
			if (box === shown) {
				closeBox();
			}
		}, DONE_SECONDS * 1000);
	}

	function failed() {
		write({
			state: "dismissed",
			until: now() + DAY,
		});
		finish(null);
	}

	function closeButton(className) {
		var close = button(className, "×", "data-arnsmesu-push-close");
		close.setAttribute("aria-label", text.close);
		close.addEventListener("click", function () {
			dismiss(cfg.dismiss);
		});
		return close;
	}

	/** Head of the card: icon, title, text, close button. */
	function cardHead(title, description) {
		var head = element("div", "arnsmesu-push__head");
		var icon = element("span", "arnsmesu-push__icon");
		icon.setAttribute("aria-hidden", "true");
		var words = element("div", "arnsmesu-push__words");
		var heading = element("p", "arnsmesu-push__title", title);
		heading.id = "arnsmesu-push-title";
		var body = element("p", "arnsmesu-push__text", description);
		body.id = "arnsmesu-push-text";
		words.appendChild(heading);
		words.appendChild(body);
		head.appendChild(icon);
		head.appendChild(words);
		head.appendChild(closeButton("arnsmesu-push__close"));
		return head;
	}

	function allowButton(node) {
		node.addEventListener("click", function () {
			allow().then(finish, failed);
		});
		return node;
	}

	function laterButton(node) {
		node.addEventListener("click", function () {
			dismiss(cfg.dismiss);
		});
		return node;
	}

	/** A card in the corner (at the bottom on phones). */
	function card(className, title, description) {
		var node = element("div", "arnsmesu-push arnsmesu-push--corner" + className);
		node.setAttribute("role", "dialog");
		node.setAttribute("aria-labelledby", "arnsmesu-push-title");
		node.setAttribute("aria-describedby", "arnsmesu-push-text");
		node.setAttribute("data-arnsmesu-push-box", "");
		node.appendChild(cardHead(title, description));
		return node;
	}

	function cornerCard() {
		var node = card("", text.title, text.text);
		var actions = element("div", "arnsmesu-push__actions");
		actions.appendChild(laterButton(button("arnsmesu-push__btn", text.later, "data-arnsmesu-push-later")));
		actions.appendChild(allowButton(button("arnsmesu-push__btn arnsmesu-push__btn--primary", text.allow, "data-arnsmesu-push-allow")));
		node.appendChild(actions);
		document.body.appendChild(node);
		return node;
	}

	function topBar() {
		var bar = element("div", "arnsmesu-push arnsmesu-push--bar");
		bar.setAttribute("role", "region");
		bar.setAttribute("aria-label", text.title);
		bar.setAttribute("data-arnsmesu-push-box", "");
		var icon = element("span", "arnsmesu-push__icon arnsmesu-push__icon--small");
		icon.setAttribute("aria-hidden", "true");
		bar.appendChild(icon);
		bar.appendChild(element("span", "arnsmesu-push__bar-text", text.bar));
		bar.appendChild(allowButton(button("arnsmesu-push__bar-btn", text.turnOn, "data-arnsmesu-push-allow")));
		bar.appendChild(laterButton(button("arnsmesu-push__bar-later", text.later, "data-arnsmesu-push-later")));
		bar.appendChild(closeButton("arnsmesu-push__close arnsmesu-push__close--bar"));
		document.body.insertBefore(bar, document.body.firstChild);
		return bar;
	}

	/** iPhone and iPad outside the Home Screen app: the steps to add the site. */
	function homeScreenCard() {
		var node = card(" arnsmesu-push--ios", text.iosTitle, text.iosText);
		var steps = element("ol", "arnsmesu-push__steps");
		(text.iosSteps || []).forEach(function (step) {
			steps.appendChild(element("li", "", step));
		});
		node.appendChild(steps);
		var actions = element("div", "arnsmesu-push__actions");
		actions.appendChild(laterButton(button("arnsmesu-push__btn arnsmesu-push__btn--primary", text.gotIt, "data-arnsmesu-push-later")));
		node.appendChild(actions);
		document.body.appendChild(node);
		return node;
	}

	function showBox(homeScreen) {
		// "none": the Smart Features section, where only "Subscribe this browser" runs.
		if (box || subscribed() || "none" === cfg.layout) {
			return;
		}
		addStyles();
		if (homeScreen) {
			box = homeScreenCard();
		} else {
			box = "bar" === cfg.layout ? topBar() : cornerCard();
		}
	}

	/** Shows the box when the page count, the seconds and the scroll depth are reached. */
	function schedule(homeScreen) {
		var waited = false;
		var scrolled = !(Number(cfg.scroll) > 0);
		function maybe() {
			if (waited && scrolled) {
				showBox(homeScreen);
			}
		}
		function onScroll() {
			var room = document.documentElement.scrollHeight - window.innerHeight;
			if (room <= 0 || (window.scrollY / room) * 100 >= Number(cfg.scroll)) {
				scrolled = true;
				window.removeEventListener("scroll", onScroll);
				maybe();
			}
		}
		if (!scrolled) {
			window.addEventListener("scroll", onScroll, { passive: true });
		}
		window.setTimeout(function () {
			waited = true;
			maybe();
		}, Math.max(0, Number(cfg.delay) || 0) * 1000);
	}

	/* "Subscribe this browser" (the Smart Features section) ----------------------- */

	/** A subscribe button tells whether this browser is subscribed. */
	function showButton(node) {
		var on = subscribed();
		node.disabled = on;
		node.textContent = on ? node.getAttribute("data-label-on") : node.getAttribute("data-label-off");
	}

	/** Buttons that subscribe this browser, as "Allow" does (the administrator's own browser for tests). */
	function subscribeButtons() {
		document.querySelectorAll("[data-arnsmesu-push-button]").forEach(function (node) {
			node.setAttribute("data-label-off", node.textContent);
			showButton(node);
			node.addEventListener("click", function () {
				node.disabled = true;
				allow().then(function () {
					showButton(node);
				}, function () {
					node.disabled = false;
					node.textContent = text.failed;
				});
			});
		});
	}

	/* Start -------------------------------------------------------------------- */

	function start() {
		var device = apple();
		var homeScreen = device.device && !device.standalone;
		if (device.old || (!homeScreen && !pushSupported())) {
			return;
		}
		if (!homeScreen) {
			subscribeButtons();
		}
		var state = read();
		if (subscribed()) {
			weeklyCheck();
			return;
		}
		state = write({ views: (Number(state.views) || 0) + 1 });
		document.addEventListener("keydown", function (event) {
			if ("Escape" === event.key && box) {
				dismiss(cfg.dismiss);
			}
		});
		if ("denied" === permission() || ("dismissed" === state.state && Number(state.until) > now())) {
			return;
		}
		if ((Number(state.views) || 0) >= (Number(cfg.views) || 1)) {
			schedule(homeScreen);
		}
	}

	if ("loading" === document.readyState) {
		document.addEventListener("DOMContentLoaded", start, { once: true });
	} else {
		start();
	}
})();
