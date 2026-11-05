/**
 * ARN Announcement Bar (VDX-F-052, Pro VDX-P-198).
 *
 * - Closing: the bar hides and its key (widget and message) is kept in the
 *   browser's storage for the chosen number of days (0: this tab only); a
 *   closed bar stays hidden, a changed message shows again.
 * - Sticky at top: the page keeps room for the bar at the top
 *   (--arnsmesu-announcement-room on <html>, class arnsmesu-announcement-room).
 * The bar becomes visible when it is ready (class is-ready).
 */
(function () {
  "use strict";

  const runtime = window.arnsmesuLifecycle;
  if (!runtime || typeof runtime.register !== "function") return;
  const registerCleanup = runtime.registerCleanup;
  const managedEvent = runtime.managedEvent;
  // The same storage key as ARN Smart Vendix, so a closed bar stays closed after moving to Pro.
  const PREFIX = "arnsc-announcement-closed:";
  const DAY = 86400000;
  const sticky = new Set();

  function storage(days) {
    try {
      return days > 0 ? window.localStorage : window.sessionStorage;
    } catch (error) {
      return null;
    }
  }

  function isClosed(bar) {
    const key = bar.dataset.closeKey;
    if (!key) return false;
    const store = storage(Number(bar.dataset.closeDays) || 0);
    if (!store) return false;
    try {
      const until = Number(store.getItem(PREFIX + key));
      if (!until) return false;
      if (until > Date.now()) return true;
      store.removeItem(PREFIX + key);
    } catch (error) {
      return false;
    }
    return false;
  }

  function remember(bar) {
    const key = bar.dataset.closeKey;
    if (!key) return;
    const days = Number(bar.dataset.closeDays) || 0;
    const store = storage(days);
    if (!store) return;
    try {
      // A tab-only close (0 days) lasts as long as the session storage.
      store.setItem(PREFIX + key, String(Date.now() + (days > 0 ? days * DAY : 365 * DAY)));
    } catch (error) {
      // Private windows may refuse storage: the bar just closes for this page.
    }
  }

  function inEditor() {
    return document.body && document.body.classList.contains("elementor-editor-active");
  }

  function updateRoom() {
    const root = document.documentElement;
    let tallest = 0;
    sticky.forEach(function (bar) {
      if (bar.isConnected && !bar.hidden) tallest = Math.max(tallest, bar.offsetHeight);
    });
    if (tallest > 0) {
      root.style.setProperty("--arnsmesu-announcement-room", tallest + "px");
      root.classList.add("arnsmesu-announcement-room");
    } else {
      root.style.removeProperty("--arnsmesu-announcement-room");
      root.classList.remove("arnsmesu-announcement-room");
    }
  }

  function initBar(bar) {
    if (bar.dataset.arnsmesuReady === "1") return;
    bar.dataset.arnsmesuReady = "1";
    registerCleanup(bar, function () {
      delete bar.dataset.arnsmesuReady;
      sticky.delete(bar);
      updateRoom();
    });
    const editor = inEditor();
    if (!editor && isClosed(bar)) bar.hidden = true;
    const close = bar.querySelector("[data-arnsmesu-announcement-close]");
    if (close) {
      managedEvent(bar, close, "click", function () {
        remember(bar);
        bar.hidden = true;
        updateRoom();
      });
    }
    if (bar.classList.contains("arnsmesu-announcement--sticky") && !editor) {
      sticky.add(bar);
      managedEvent(bar, window, "resize", updateRoom);
    }
    updateRoom();
    bar.classList.add("is-ready");
  }

  function scan(scope) {
    const root = scope && scope.querySelectorAll ? scope : document;
    runtime.find(root, "[data-arnsmesu-announcement]").forEach(initBar);
  }

  runtime.register("announcement-bar", ["arnsmesu-announcement-bar"], scan);
})();
