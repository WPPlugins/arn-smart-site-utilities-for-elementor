/**
 * ARN Release Notes (VDX-F-053, Pro VDX-P-199).
 *
 * - A release opens and closes with its version button (aria-expanded).
 * - The tag filter shows only the changes with that tag: releases without one
 *   hide, the others open; "All" brings back the first view.
 * - An address with a version (#v3-0-0) opens that release and scrolls to it,
 *   also when the address changes later.
 */
(function () {
  "use strict";

  const runtime = window.arnsmesuLifecycle;
  if (!runtime || typeof runtime.register !== "function") return;
  const registerCleanup = runtime.registerCleanup;
  const managedEvent = runtime.managedEvent;

  function setOpen(release, open) {
    release.classList.toggle("is-collapsed", !open);
    const toggle = release.querySelector(".arnsmesu-release-notes__toggle");
    if (toggle) toggle.setAttribute("aria-expanded", open ? "true" : "false");
  }

  function initNotes(root) {
    if (root.dataset.arnsmesuReady === "1") return;
    root.dataset.arnsmesuReady = "1";
    registerCleanup(root, function () { delete root.dataset.arnsmesuReady; });
    const releases = Array.from(root.querySelectorAll("[data-arnsmesu-release]"));
    const filters = Array.from(root.querySelectorAll("[data-arnsmesu-tag]"));

    releases.forEach(function (release) {
      const toggle = release.querySelector(".arnsmesu-release-notes__toggle");
      if (toggle) {
        managedEvent(root, toggle, "click", function () {
          setOpen(release, release.classList.contains("is-collapsed"));
        });
      }
    });

    function filter(tag) {
      filters.forEach(function (button) {
        const active = button.dataset.arnsmesuTag === tag;
        button.classList.toggle("is-active", active);
        button.setAttribute("aria-pressed", active ? "true" : "false");
      });
      releases.forEach(function (release) {
        const changes = Array.from(release.querySelectorAll(".arnsmesu-release-notes__change"));
        let shown = 0;
        changes.forEach(function (change) {
          change.hidden = tag !== "" && change.dataset.tag !== tag;
          if (!change.hidden) shown += 1;
        });
        release.hidden = tag !== "" && shown === 0;
        setOpen(release, tag !== "" ? shown > 0 : !release.hasAttribute("data-collapsed"));
      });
    }
    filters.forEach(function (button) {
      managedEvent(root, button, "click", function () { filter(button.dataset.arnsmesuTag || ""); });
    });

    function openFromHash() {
      let id = "";
      try {
        id = window.location.hash ? decodeURIComponent(window.location.hash.slice(1)) : "";
      } catch (error) {
        // A malformed address such as "#%" opens nothing.
        return;
      }
      const release = id ? releases.find(function (item) { return item.id === id; }) : null;
      if (!release) return;
      if (release.hidden) filter("");
      setOpen(release, true);
      release.scrollIntoView({ block: "start" });
    }
    openFromHash();
    managedEvent(root, window, "hashchange", openFromHash);
  }

  function scan(scope) {
    const root = scope && scope.querySelectorAll ? scope : document;
    runtime.find(root, "[data-arnsmesu-release-notes]").forEach(initNotes);
  }

  runtime.register("release-notes", ["arnsmesu-release-notes"], scan);
})();
