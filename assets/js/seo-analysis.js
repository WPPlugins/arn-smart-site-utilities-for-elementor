(function () {
  "use strict";
  document.addEventListener("DOMContentLoaded", function () {
    const tabsRoot = document.querySelector("[data-arnsmesu-visibility-tabs]");
    const box = document.querySelector("[data-arnsmesu-analysis]");

    if (tabsRoot) {
      const tabs = Array.from(tabsRoot.querySelectorAll("[role='tab'][data-arnsmesu-tab]"));
      const panels = Array.from(tabsRoot.querySelectorAll("[role='tabpanel'][data-arnsmesu-panel]"));
      const storageKey = "arnsmesuVisibilityTab:" + (tabsRoot.dataset.postId || "new");

      function storedTab() {
        try {
          return window.localStorage.getItem(storageKey) || "";
        } catch (error) {
          return "";
        }
      }

      function rememberTab(tabId) {
        try {
          window.localStorage.setItem(storageKey, tabId);
        } catch (error) {
          // Storage can be unavailable in hardened browser contexts.
        }
      }

      function activateTab(tab, remember) {
        if (!tab) return;
        const target = tab.dataset.arnsmesuTab;
        tabs.forEach(function (item) {
          const active = item === tab;
          item.classList.toggle("is-active", active);
          item.setAttribute("aria-selected", active ? "true" : "false");
          item.tabIndex = active ? 0 : -1;
        });
        panels.forEach(function (panel) {
          panel.hidden = panel.dataset.arnsmesuPanel !== target;
        });
        if (remember) rememberTab(target);
      }

      tabsRoot.classList.add("is-enhanced");
      const initialId = storedTab();
      const initialTab = tabs.find(function (tab) {
        return tab.dataset.arnsmesuTab === initialId;
      }) || tabs[0];
      activateTab(initialTab, false);

      tabs.forEach(function (tab, index) {
        tab.addEventListener("click", function () {
          activateTab(tab, true);
        });
        tab.addEventListener("keydown", function (event) {
          const rtl = window.getComputedStyle(tabsRoot).direction === "rtl";
          const nextKey = rtl ? "ArrowLeft" : "ArrowRight";
          const previousKey = rtl ? "ArrowRight" : "ArrowLeft";
          let nextIndex = index;

          if (event.key === nextKey) nextIndex = (index + 1) % tabs.length;
          else if (event.key === previousKey) nextIndex = (index - 1 + tabs.length) % tabs.length;
          else if (event.key === "Home") nextIndex = 0;
          else if (event.key === "End") nextIndex = tabs.length - 1;
          else return;

          event.preventDefault();
          activateTab(tabs[nextIndex], true);
          tabs[nextIndex].focus();
          tabs[nextIndex].scrollIntoView({ block: "nearest", inline: "nearest" });
        });
      });
    }

    const watched = [
      ["_arnsmesu_meta_title", 30, 65],
      ["_arnsmesu_meta_description", 90, 180],
      ["_arnsmesu_answer_summary", 60, 420],
    ];

    watched.forEach(function (config) {
      const field = document.getElementById(config[0]);
      if (!field) return;
      const counter = document.createElement("small");
      counter.className = "arnsmesu-character-counter";
      field.insertAdjacentElement("afterend", counter);
      function update() {
        const length = Array.from(field.value.trim()).length;
        const good = length >= config[1] && length <= config[2];
        counter.textContent = length + " / " + config[1] + "–" + config[2];
        counter.classList.toggle("is-good", good);
        counter.classList.toggle("is-warning", length > 0 && !good);
      }
      field.addEventListener("input", update);
      update();
    });

    const form = document.getElementById("post");
    if (form && box) {
      form.addEventListener("input", function () {
        box.classList.add("is-stale");
        const i18n = window.arnsmesuVisibility && window.arnsmesuVisibility.i18n ? window.arnsmesuVisibility.i18n : {};
        box.setAttribute("data-refresh-note", i18n.stale || "");
      }, { once: true });
    }

    document.querySelectorAll("[data-arnsmesu-reanalyze]").forEach(function (button) {
      button.addEventListener("click", function () {
        if (!window.arnsmesuVisibility || !window.arnsmesuVisibility.ajaxUrl || !tabsRoot) return;
        const original = button.textContent;
        button.disabled = true;
        button.textContent = window.arnsmesuVisibility.i18n.analyzing;
        const body = new URLSearchParams({
          action: "arnsmesu_reanalyze",
          nonce: window.arnsmesuVisibility.nonce,
          post_id: tabsRoot.dataset.postId || "0",
        });
        window.fetch(window.arnsmesuVisibility.ajaxUrl, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString(),
        }).then(function (response) { return response.json(); }).then(function (payload) {
          if (!payload || !payload.success) throw new Error("analysis_failed");
          window.location.reload();
        }).catch(function () {
          button.disabled = false;
          button.textContent = window.arnsmesuVisibility.i18n.failed;
          window.setTimeout(function () { button.textContent = original; }, 2400);
        });
      });
    });
  });
})();
