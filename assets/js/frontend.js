(function () {
  "use strict";

  if (window.arnsmesuLifecycle && window.arnsmesuLifecycle.version === "5") {
    window.arnsmesuLifecycle.boot();
    return;
  }

  const cleanupRegistry = new WeakMap();
  const modules = new Map();
  const registeredWidgetNames = new Set();
  let booted = false;
  let lifecycleObserver = null;
  let scanFrame = 0;
  const pendingScanRoots = new Set();

  function registerCleanup(owner, callback) {
    if (!owner || typeof callback !== "function") return;
    const callbacks = cleanupRegistry.get(owner) || [];
    callbacks.push(callback);
    cleanupRegistry.set(owner, callbacks);
  }

  function cleanupElement(element) {
    const callbacks = cleanupRegistry.get(element);
    if (!callbacks) return;
    callbacks.splice(0).forEach(function (callback) {
      try { callback(); } catch (error) {}
    });
    cleanupRegistry.delete(element);
  }

  function cleanupTree(scope) {
    if (!scope || scope.nodeType !== 1) return;
    cleanupElement(scope);
    scope.querySelectorAll("*").forEach(cleanupElement);
  }

  function managedEvent(owner, target, type, handler, options) {
    if (!target || !target.addEventListener) return;
    target.addEventListener(type, handler, options);
    registerCleanup(owner, function () { target.removeEventListener(type, handler, options); });
  }

  function managedObserver(owner, observer) {
    if (!observer || typeof observer.disconnect !== "function") return;
    registerCleanup(owner, function () { observer.disconnect(); });
  }

  function find(scope, selector) {
    if (!scope || !scope.querySelectorAll) return [];
    const items = Array.from(scope.querySelectorAll(selector));
    if (scope.matches && scope.matches(selector)) items.unshift(scope);
    return items;
  }

  /*
   * "Content shown" signal (research item 04-04). When the FAQ reveals an
   * answer it calls contentShown(panel, source): the panel sends the bubbling
   * event "arnsmesu:content-shown" (detail.source: "faq"), and in the next
   * frame the window sends one "resize", so sliders, maps, lazy content and
   * Elementor widgets inside measure themselves again. Other scripts can
   * listen with document.addEventListener("arnsmesu:content-shown", handler).
   */
  function contentShown(panel, source) {
    if (!panel || !panel.dispatchEvent) return;
    panel.dispatchEvent(new CustomEvent("arnsmesu:content-shown", {
      bubbles: true,
      detail: { source: source },
    }));
    window.requestAnimationFrame(function () {
      window.dispatchEvent(new Event("resize"));
    });
  }

  function scan(scope) {
    const root = scope && scope.querySelectorAll ? scope : document;
    modules.forEach(function (module) {
      try { module.scan(root); } catch (error) {
        if (window.console && console.error) console.error("ARN Site Utilities module failed:", module.name, error);
      }
    });
  }

  function registerElementorHooks(names) {
    if (!window.elementorFrontend || !window.elementorFrontend.hooks) return;
    names.forEach(function (name) {
      if (registeredWidgetNames.has(name)) return;
      registeredWidgetNames.add(name);
      ["frontend/element_ready/", "frontend/element_handler_ready/"].forEach(function (prefix) {
        window.elementorFrontend.hooks.addAction(prefix + name + ".default", function ($scope) {
          const scope = $scope && $scope[0] ? $scope[0] : $scope;
          const target = scope || document;
          // Elementor 4.x may emit both ready hooks for the same live widget.
          // Repeated scans are safe because every module is idempotent. Cleanup
          // belongs to the removal observer and must not destroy a live portal.
          scan(target);
        });
      });
    });
  }

  function register(name, widgetNames, scanner) {
    if (!name || typeof scanner !== "function") return;
    modules.set(name, { name: name, scan: scanner, widgets: widgetNames || [] });
    registerElementorHooks(widgetNames || []);
    if (booted) {
      try {
        scanner(document);
      } catch (error) {
        if (window.console && console.error) {
          console.error("ARN Site Utilities module failed:", name, error);
        }
      }
    }
  }

  function scheduleScan(scope) {
    if (!scope || scope.nodeType !== 1 || !scope.isConnected) return;
    pendingScanRoots.add(scope);
    if (scanFrame) return;
    scanFrame = window.requestAnimationFrame(function () {
      scanFrame = 0;
      const roots = Array.from(pendingScanRoots);
      pendingScanRoots.clear();
      roots.forEach(function (root) {
        if (root.isConnected) scan(root);
      });
    });
  }

  function observeLifecycle() {
    if (lifecycleObserver || !window.MutationObserver || !document.body) return;
    lifecycleObserver = new MutationObserver(function (mutations) {
      mutations.forEach(function (mutation) {
        mutation.removedNodes.forEach(function (node) {
          if (node.nodeType === 1 && !node.isConnected) cleanupTree(node);
        });
        mutation.addedNodes.forEach(function (node) {
          if (node.nodeType === 1 && node.isConnected) scheduleScan(node);
        });
      });
    });
    lifecycleObserver.observe(document.body, { childList: true, subtree: true });
  }

  function boot() {
    modules.forEach(function (module) { registerElementorHooks(module.widgets); });
    if (!booted) {
      booted = true;
      observeLifecycle();
    }
    scan(document);
  }

  window.arnsmesuLifecycle = {
    version: "5",
    boot: boot,
    scan: scan,
    destroy: cleanupTree,
    register: register,
    find: find,
    registerCleanup: registerCleanup,
    managedEvent: managedEvent,
    managedObserver: managedObserver,
    contentShown: contentShown,
  };

  window.addEventListener("elementor/frontend/init", boot);
  if (window.jQuery) {
    window.jQuery(window).off("elementor/frontend/init.arnsmesuLifecycle");
    window.jQuery(window).on("elementor/frontend/init.arnsmesuLifecycle", boot);
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", boot, { once: true });
  else boot();
})();
