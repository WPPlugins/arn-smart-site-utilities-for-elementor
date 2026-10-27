(function () {
	"use strict";

	const runtime = window.arnsmesuLifecycle;
	if (!runtime || typeof runtime.register !== "function") return;

	/**
	 * Reduced motion: nothing moves. One headline shows at a time and the arrows
	 * step by hand; the pause button has nothing to stop.
	 */
	function stepByHand(root, list) {
		const rows = Array.from(list.children);
		const pause = root.querySelector("[data-arnsmesu-news-pause]");
		let current = 0;

		function show(index) {
			current = (index + rows.length) % rows.length;
			rows.forEach(function (row, i) {
				const active = i === current;
				row.classList.toggle("is-active", active);
				row.querySelectorAll("a").forEach(function (link) {
					link.setAttribute("tabindex", active ? "0" : "-1");
				});
			});
		}

		root.classList.remove("arnsmesu-news-ticker--scroll");
		root.classList.add("arnsmesu-news-ticker--fade");
		if (pause) pause.hidden = true;
		[["[data-arnsmesu-news-prev]", -1], ["[data-arnsmesu-news-next]", 1]].forEach(function (arrow) {
			const button = root.querySelector(arrow[0]);
			if (!button) return;
			button.hidden = false;
			runtime.managedEvent(root, button, "click", function () {
				show(current + arrow[1]);
			});
		});
		show(0);
	}

	/**
	 * ARN News Ticker: the headlines scroll in a loop. The list is doubled so the
	 * band can loop without a gap; the copy is hidden from screen readers.
	 */
	function initTicker(root) {
		if (root.dataset.arnsmesuNewsReady === "1") return;
		const list = root.querySelector("[data-arnsmesu-news-ticker-list]");
		if (!list) return;
		root.dataset.arnsmesuNewsReady = "1";

		if (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
			stepByHand(root, list);
			return;
		}

		let config = {};
		try {
			config = JSON.parse(root.getAttribute("data-arnsmesu-news-ticker") || "{}");
		} catch (error) {
			config = {};
		}
		const pause = root.querySelector("[data-arnsmesu-news-pause]");
		Array.from(list.children).forEach(function (item) {
			const copy = item.cloneNode(true);
			copy.setAttribute("aria-hidden", "true");
			copy.querySelectorAll("a").forEach(function (link) {
				link.setAttribute("tabindex", "-1");
			});
			list.appendChild(copy);
		});
		const speed = config.speed || 60;
		root.style.setProperty("--arnsmesu-news-ticker-duration", Math.max(8, list.scrollWidth / 2 / speed) + "s");
		root.classList.add("is-running");
		if (pause) {
			runtime.managedEvent(root, pause, "click", function () {
				const paused = !root.classList.contains("is-paused");
				root.classList.toggle("is-paused", paused);
				pause.setAttribute("aria-pressed", paused ? "true" : "false");
			});
		}
	}

	function scan(scope) {
		runtime.find(scope, "[data-arnsmesu-news='ticker']").forEach(initTicker);
	}

	runtime.register("news", ["arnsmesu-news-ticker"], scan);
})();
