(function () {
	"use strict";

	/**
	 * Wires up the mobile toggle button on a single Navigation Menu widget
	 * instance: open/close state, Escape-to-close, click-outside-to-close
	 * and auto-close when a menu link is clicked.
	 */
	function init(root) {
		if (!root || root.dataset.arnsmesuReady) return;

		const button = root.querySelector(".arnsmesu-nav-toggle");
		const panel = root.querySelector(".arnsmesu-navigation__panel");
		if (!button || !panel) return;

		root.dataset.arnsmesuReady = "1";

		function close() {
			root.classList.remove("is-open");
			button.setAttribute("aria-expanded", "false");
		}

		button.addEventListener("click", function () {
			const open = !root.classList.contains("is-open");
			root.classList.toggle("is-open", open);
			button.setAttribute("aria-expanded", open ? "true" : "false");
		});

		root.addEventListener("keydown", function (event) {
			if (event.key === "Escape") {
				close();
				button.focus();
			}
		});

		document.addEventListener("click", function (event) {
			if (!root.contains(event.target)) close();
		});

		panel.addEventListener("click", function (event) {
			if (event.target.closest("a")) close();
		});
	}

	/** Initialize every Navigation Menu widget found within the given scope. */
	function boot(scope) {
		(scope || document).querySelectorAll("[data-arnsmesu-navigation-menu]").forEach(init);
	}

	document.addEventListener("DOMContentLoaded", function () {
		boot(document);
	});

	if (window.elementorFrontend && window.elementorFrontend.hooks) {
		window.elementorFrontend.hooks.addAction(
			"frontend/element_ready/arnsmesu-navigation-menu.default",
			function (scope) {
				boot(scope[0] || scope);
			}
		);
	}
})();
