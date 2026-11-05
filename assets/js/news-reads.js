/**
 * Reads of news posts (ARN Smart Site Utilities for Elementor, News Widgets).
 *
 * A post is counted once per browser session (sessionStorage). The script
 * measures how far the text is read (between the start and end marks the page
 * prints around the post text) and the active reading time (seconds with the
 * page visible and a scroll, key, pointer or touch within the last
 * IDLE_SECONDS), and sends the read with them in one beacon when the reader
 * leaves the page (the page is hidden or closed). A reader who comes back and
 * reads further sends one more beacon each time the page is hidden again, with
 * the state reported before ("p"), so the server can move the reader.
 *
 * States: 0 … 9 the tenth of the text reached, 10 the end of the text reached
 * after at least config.finish seconds of reading. Nothing that identifies the
 * reader is sent.
 */
(function () {
	"use strict";

	var config = window.arnsmesuNewsReads || {};
	var IDLE_SECONDS = 30;
	var FINISHED = 10;

	if (!config.url || !config.post) {
		return;
	}

	var key = "arnvxNewsViewed" + config.post;
	try {
		if (window.sessionStorage.getItem(key)) {
			return;
		}
		window.sessionStorage.setItem(key, "1");
	} catch (error) {}

	function send(fields) {
		var data = new FormData();
		data.append("action", config.action);
		data.append("post", String(config.post));
		Object.keys(fields).forEach(function (name) {
			data.append(name, String(fields[name]));
		});
		if (navigator.sendBeacon && navigator.sendBeacon(config.url, data)) {
			return;
		}
		if (window.fetch) {
			window.fetch(config.url, { method: "POST", body: data, credentials: "same-origin", keepalive: true }).catch(function () {});
		}
	}

	var maxSeconds = Number(config.maxSeconds) || 1800;
	var finishSeconds = Number(config.finish) || 10;
	var startMark = document.querySelector('[data-arnvx-read="start"]');
	var endMark = document.querySelector('[data-arnvx-read="end"]');
	var area = endMark ? null : (document.querySelector("main article") || document.querySelector("article") || document.querySelector("main"));

	var furthest = 0;
	var seconds = 0;
	var lastActive = Date.now();
	var timer = 0;
	var reported = -1;
	var reportedSeconds = 0;
	var frame = 0;

	/** Top of an element in page coordinates. */
	function pageTop(element) {
		return element.getBoundingClientRect().top + window.pageYOffset;
	}

	/** How much of the text has been on screen: 0 … 1. */
	function progress() {
		var seen = window.pageYOffset + window.innerHeight;
		var top;
		var bottom;
		if (endMark) {
			bottom = pageTop(endMark);
			top = startMark ? pageTop(startMark) : 0;
		} else if (area) {
			top = pageTop(area);
			bottom = top + area.offsetHeight;
		} else {
			top = 0;
			bottom = document.documentElement.scrollHeight;
		}
		if (bottom - top <= 0) {
			return seen >= bottom ? 1 : 0;
		}
		return Math.max(0, Math.min(1, (seen - top) / (bottom - top)));
	}

	function measure() {
		frame = 0;
		furthest = Math.max(furthest, progress());
	}

	function onScroll() {
		lastActive = Date.now();
		if (!frame) {
			frame = window.requestAnimationFrame(measure);
		}
	}

	function onActivity() {
		lastActive = Date.now();
	}

	function tick() {
		if ("visible" === document.visibilityState && Date.now() - lastActive < IDLE_SECONDS * 1000 && seconds < maxSeconds) {
			seconds += 1;
		}
	}

	function startTimer() {
		if (!timer) {
			timer = window.setInterval(tick, 1000);
		}
	}

	function stopTimer() {
		if (timer) {
			window.clearInterval(timer);
			timer = 0;
		}
	}

	function state() {
		if (furthest >= 1 && seconds >= finishSeconds) {
			return FINISHED;
		}
		return Math.min(9, Math.floor(furthest * 10));
	}

	/** Sends the first beacon, or a later one when the reader got further or read on. */
	function report() {
		measure();
		var now = state();
		if (reported < 0) {
			send({ s: now, t: seconds });
		} else if (now > reported || seconds - reportedSeconds >= 5) {
			send({ s: Math.max(now, reported), t: seconds - reportedSeconds, p: reported });
		} else {
			return;
		}
		reported = Math.max(now, reported);
		reportedSeconds = seconds;
	}

	window.addEventListener("scroll", onScroll, { passive: true });
	window.addEventListener("resize", onScroll, { passive: true });
	["keydown", "pointerdown", "pointermove", "touchstart", "wheel"].forEach(function (name) {
		window.addEventListener(name, onActivity, { passive: true });
	});
	document.addEventListener("visibilitychange", function () {
		if ("hidden" === document.visibilityState) {
			stopTimer();
			report();
		} else {
			lastActive = Date.now();
			startTimer();
		}
	});
	window.addEventListener("pagehide", function () {
		stopTimer();
		report();
	});

	measure();
	if ("visible" === document.visibilityState) {
		startTimer();
	}
})();
