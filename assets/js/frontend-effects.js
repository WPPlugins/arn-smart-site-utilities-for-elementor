(function () {
	"use strict";

	const runtime = window.arnsmesuLifecycle;
	if (!runtime || typeof runtime.register !== "function") return;

	/**
	 * ARN Counter: counts each value from its start to its end once, when a quarter
	 * of the widget is visible (or on page load), slowing down at the end. Reduced
	 * motion, the "No animation" trigger and a hidden tab show the final values.
	 */
	function initCounter(counter) {
		if (!counter || counter.dataset.arnsmesuCounterReady === "1") return;

		let config = {};
		try {
			config = JSON.parse(counter.dataset.counterConfig || "{}");
		} catch (error) {
			config = {};
		}

		const values = Array.from(counter.querySelectorAll(".arnsmesu-counter__value"));
		if (!values.length) return;
		counter.dataset.arnsmesuCounterReady = "1";

		const duration = Math.max(200, parseInt(config.duration || 1800, 10));
		const trigger = config.trigger || "viewport";
		const motionQuery = window.matchMedia ? window.matchMedia("(prefers-reduced-motion: reduce)") : null;
		let hasPlayed = false;
		let animationFrame = null;

		runtime.registerCleanup(counter, function () {
			if (animationFrame) cancelAnimationFrame(animationFrame);
			animationFrame = null;
			delete counter.dataset.arnsmesuCounterReady;
		});

		function ease(progress) {
			return 1 - Math.pow(1 - progress, 3);
		}

		function formatNumber(value, decimals) {
			const parts = Number(value).toFixed(decimals).split(".");
			let integer = parts[0];
			const decimal = parts[1] || "";

			if (config.useGrouping !== false) {
				const separator = typeof config.thousandsSeparator === "string" ? config.thousandsSeparator : ",";
				integer = integer.replace(/\B(?=(\d{3})+(?!\d))/g, separator);
			}

			if (decimals > 0) {
				const decimalSeparator = typeof config.decimalSeparator === "string" ? config.decimalSeparator : ".";
				return integer + decimalSeparator + decimal;
			}

			return integer;
		}

		function decimalsOf(node) {
			return Math.max(0, parseInt(node.dataset.decimals || "0", 10));
		}

		function setFinalValues() {
			values.forEach(function (node) {
				node.textContent = formatNumber(parseFloat(node.dataset.end || "0"), decimalsOf(node));
			});
		}

		function play() {
			if (hasPlayed) return;
			hasPlayed = true;

			if ((motionQuery && motionQuery.matches) || trigger === "none") {
				setFinalValues();
				return;
			}

			const startedAt = performance.now();

			function tick(now) {
				const elapsed = Math.min(1, (now - startedAt) / duration);
				const eased = ease(elapsed);

				values.forEach(function (node) {
					const start = parseFloat(node.dataset.start || "0");
					const end = parseFloat(node.dataset.end || "0");
					node.textContent = formatNumber(start + (end - start) * eased, decimalsOf(node));
				});

				if (elapsed < 1) {
					animationFrame = requestAnimationFrame(tick);
				} else {
					setFinalValues();
					animationFrame = null;
				}
			}

			animationFrame = requestAnimationFrame(tick);
		}

		if (trigger === "none") {
			setFinalValues();
			return;
		}

		if (trigger === "load" || !("IntersectionObserver" in window)) {
			play();
			return;
		}

		const observer = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (entry.isIntersecting) {
					play();
					observer.disconnect();
				}
			});
		}, { threshold: 0.25 });
		observer.observe(counter);
		runtime.managedObserver(counter, observer);

		runtime.managedEvent(counter, document, "visibilitychange", function () {
			if (document.hidden && animationFrame) {
				cancelAnimationFrame(animationFrame);
				animationFrame = null;
				setFinalValues();
			}
		});
	}

	function scan(scope) {
		const root = scope && scope.querySelectorAll ? scope : document;
		const counters = root.matches && root.matches(".arnsmesu-counter")
			? [root]
			: Array.from(root.querySelectorAll(".arnsmesu-counter"));
		counters.forEach(initCounter);

		const headings = root.matches && root.matches(".arnsmesu-advanced-heading[data-highlight-animation]")
			? [root]
			: Array.from(root.querySelectorAll(".arnsmesu-advanced-heading[data-highlight-animation]"));

		headings.forEach(function (heading) {
			if (heading.dataset.highlightReady === "1") return;
			heading.dataset.highlightReady = "1";
			runtime.registerCleanup(heading, function () { delete heading.dataset.highlightReady; });

			if (heading.dataset.highlightAnimation === "load") {
				heading.classList.add("is-highlight-visible");
				return;
			}
			if (heading.dataset.highlightAnimation !== "scroll") return;
			if (!("IntersectionObserver" in window) || window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
				heading.classList.add("is-highlight-visible");
				return;
			}

			const observer = new IntersectionObserver(function (entries) {
				entries.forEach(function (entry) {
					if (!entry.isIntersecting) return;
					heading.classList.add("is-highlight-visible");
					observer.disconnect();
				});
			}, { threshold: 0.25 });
			observer.observe(heading);
			runtime.managedObserver(heading, observer);
		});
	}

	runtime.register("effects", ["arnsmesu-counter", "arnsmesu-advanced-heading"], scan);
})();
