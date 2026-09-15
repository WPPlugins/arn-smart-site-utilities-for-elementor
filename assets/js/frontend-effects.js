(function () {
	"use strict";

	const runtime = window.arnsmesuLifecycle;
	if (!runtime || typeof runtime.register !== "function") return;

	function scan(scope) {
		const root = scope && scope.querySelectorAll ? scope : document;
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

	runtime.register("effects", ["arnsmesu-advanced-heading"], scan);
})();
