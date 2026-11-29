(function () {
	"use strict";

	const runtime = window.arnsmesuLifecycle;
	if (!runtime || typeof runtime.register !== "function") return;

	function initFAQ(faq) {
		if (!faq || faq.dataset.arnsmesuFAQReady === "1") return;
		faq.dataset.arnsmesuFAQReady = "1";

		let config = {};
		try { config = JSON.parse(faq.dataset.faqConfig || "{}"); } catch (error) { config = {}; }
		const reducedMotion = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
		const duration = reducedMotion ? 0 : Math.max(0, parseInt(config.duration || 300, 10));
		const multiple = config.multiple === true;
		const deepLink = config.deepLink === true;
		const items = Array.from(faq.querySelectorAll(".arnsmesu-faq__item"));
		let timers = new WeakMap();

		runtime.registerCleanup(faq, function () {
			items.forEach(function (item) {
				const timer = timers.get(item);
				if (timer) window.clearTimeout(timer);
				const answer = item.querySelector(".arnsmesu-faq__answer");
				if (answer) { answer.style.height = ""; answer.style.transition = ""; }
			});
			timers = new WeakMap();
			delete faq.dataset.arnsmesuFAQReady;
		});

		function clearAnimation(item, answer) {
			const timer = timers.get(item);
			if (timer) window.clearTimeout(timer);
			timers.delete(item);
			answer.style.height = "";
			answer.style.transition = "";
		}

		function closeItem(item) {
			const button = item.querySelector(".arnsmesu-faq__button");
			const answer = item.querySelector(".arnsmesu-faq__answer");
			if (!button || !answer || !item.classList.contains("is-open")) return;
			clearAnimation(item, answer);
			item.classList.remove("is-open");
			button.setAttribute("aria-expanded", "false");
			if (duration === 0) { answer.hidden = true; return; }
			answer.style.height = answer.scrollHeight + "px";
			requestAnimationFrame(function () {
				answer.style.transition = "height " + duration + "ms ease";
				answer.style.height = "0px";
			});
			timers.set(item, window.setTimeout(function () {
				answer.hidden = true;
				clearAnimation(item, answer);
			}, duration));
		}

		function openItem(item, updateHash) {
			const button = item.querySelector(".arnsmesu-faq__button");
			const answer = item.querySelector(".arnsmesu-faq__answer");
			if (!button || !answer || item.classList.contains("is-open")) return;
			if (!multiple) items.forEach(function (other) { if (other !== item) closeItem(other); });
			clearAnimation(item, answer);
			item.classList.add("is-open");
			button.setAttribute("aria-expanded", "true");
			answer.hidden = false;
			// The opened answer tells the widgets inside it that they are shown
			// (lifecycle contentShown, event "arnsmesu:content-shown"), after the animation.
			if (duration !== 0) {
				answer.style.height = "0px";
				requestAnimationFrame(function () {
					answer.style.transition = "height " + duration + "ms ease";
					answer.style.height = answer.scrollHeight + "px";
				});
				timers.set(item, window.setTimeout(function () {
					clearAnimation(item, answer);
					runtime.contentShown(answer, "faq");
				}, duration));
			} else {
				runtime.contentShown(answer, "faq");
			}
			if (deepLink && updateHash && item.id && window.history && window.history.replaceState) {
				window.history.replaceState(null, "", "#" + item.id);
			}
		}

		function updateToggleAll() {
			const control = faq.parentElement && faq.parentElement.querySelector(".arnsmesu-faq__toggle-all");
			if (!control) return;
			const allOpen = items.length > 0 && items.every(function (item) { return item.classList.contains("is-open"); });
			control.textContent = allOpen ? control.dataset.closeText : control.dataset.openText;
			control.setAttribute("aria-expanded", allOpen ? "true" : "false");
		}

		items.forEach(function (item, index) {
			const button = item.querySelector(".arnsmesu-faq__button");
			if (!button) return;
			runtime.managedEvent(faq, button, "click", function () {
				item.classList.contains("is-open") ? closeItem(item) : openItem(item, true);
				updateToggleAll();
			});
			runtime.managedEvent(faq, button, "keydown", function (event) {
				let targetIndex = null;
				if (event.key === "ArrowDown") targetIndex = (index + 1) % items.length;
				if (event.key === "ArrowUp") targetIndex = (index - 1 + items.length) % items.length;
				if (event.key === "Home") targetIndex = 0;
				if (event.key === "End") targetIndex = items.length - 1;
				if (targetIndex === null) return;
				event.preventDefault();
				const targetButton = items[targetIndex].querySelector(".arnsmesu-faq__button");
				if (targetButton) targetButton.focus();
			});
		});

		const toggleAll = faq.parentElement && faq.parentElement.querySelector(".arnsmesu-faq__toggle-all");
		if (toggleAll) {
			runtime.managedEvent(faq, toggleAll, "click", function () {
				const allOpen = items.every(function (item) { return item.classList.contains("is-open"); });
				items.forEach(function (item) { allOpen ? closeItem(item) : openItem(item, false); });
				updateToggleAll();
			});
		}

		function openFromHash() {
			if (!deepLink || !window.location.hash) return;
			let id = "";
			try {
				id = decodeURIComponent(window.location.hash.slice(1));
			} catch (error) {
				// A malformed address such as "#%" opens nothing.
				return;
			}
			const item = items.find(function (candidate) { return candidate.id === id; });
			if (!item) return;
			openItem(item, false);
			updateToggleAll();
			window.setTimeout(function () {
				item.scrollIntoView({ block: "start", behavior: reducedMotion ? "auto" : "smooth" });
			}, 0);
		}

		updateToggleAll();
		openFromHash();
		runtime.managedEvent(faq, window, "hashchange", openFromHash);
	}

	function scan(scope) {
		const root = scope && scope.querySelectorAll ? scope : document;
		runtime.find(root, ".arnsmesu-faq").forEach(initFAQ);
	}

	runtime.register("navigation", ["arnsmesu-faq"], scan);
})();
