(function () {
	"use strict";

	/* Inner menus that scroll sideways bring the active item into view without moving the page. */
	function revealActiveItem(root, panel) {
		if (!root.classList.contains("arnsmesu-navigation--scroll")) {
			return;
		}
		var active = panel.querySelector(".current-menu-item > a");
		if (!active || panel.scrollWidth <= panel.clientWidth) {
			return;
		}
		var panelBox = panel.getBoundingClientRect();
		var itemBox = active.getBoundingClientRect();
		var offset = itemBox.left - panelBox.left - (panelBox.width - itemBox.width) / 2;
		panel.scrollLeft += offset;
	}

	function initToggle(root, panel) {
		var button = root.querySelector(".arnsmesu-nav-toggle");
		if (!button) {
			return;
		}

		function close() {
			root.classList.remove("is-open");
			button.setAttribute("aria-expanded", "false");
		}

		button.addEventListener("click", function () {
			var open = !root.classList.contains("is-open");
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
			if (!root.contains(event.target)) {
				close();
			}
		});
		panel.addEventListener("click", function (event) {
			if (event.target.closest("a")) {
				close();
			}
		});
	}

	function init(root) {
		if (!root || root.dataset.arnsmesuReady) {
			return;
		}
		var panel = root.querySelector(".arnsmesu-navigation__panel");
		if (!panel) {
			return;
		}
		root.dataset.arnsmesuReady = "1";
		initToggle(root, panel);
		revealActiveItem(root, panel);
	}

	function boot(scope) {
		(scope || document).querySelectorAll("[data-arnsmesu-navigation-menu]").forEach(init);
	}

	document.addEventListener("DOMContentLoaded", function () {
		boot(document);
	});
	if (window.elementorFrontend && window.elementorFrontend.hooks) {
		window.elementorFrontend.hooks.addAction("frontend/element_ready/arnsmesu-navigation-menu.default", function (scope) {
			boot(scope[0] || scope);
		});
	}
})();
