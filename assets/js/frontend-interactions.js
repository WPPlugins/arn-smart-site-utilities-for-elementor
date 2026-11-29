/**
 * ARN Pricing Table and ARN Plan Comparison (4.0.0), as in ARN Smart Vendix
 * (its frontend-interactions.js):
 *
 * - Pricing Table: the monthly / yearly switch shows each plan's price of the
 *   chosen period; a plan without a price of that period keeps the one it shows.
 * - Plan Comparison: the plan switcher above the table (shown on phones) shows the
 *   column of the chosen plan.
 */
(function () {
  "use strict";

  const runtime = window.arnsmesuLifecycle;
  if (!runtime || typeof runtime.register !== "function") return;
  const registerCleanup = runtime.registerCleanup;
  const managedEvent = runtime.managedEvent;

  function initPricing(root) {
    if (root.dataset.arnsmesuReady === "1") return;
    const periods = Array.from(root.querySelectorAll("[data-period]"));
    if (!periods.length) return;
    root.dataset.arnsmesuReady = "1";
    registerCleanup(root, function () { delete root.dataset.arnsmesuReady; });
    periods.forEach(function (button) {
      managedEvent(root, button, "click", function () {
        const period = button.dataset.period;
        periods.forEach(function (item) {
          const active = item === button;
          item.classList.toggle("is-active", active);
          item.setAttribute("aria-pressed", active ? "true" : "false");
        });
        root.querySelectorAll("[data-monthly]").forEach(function (price) {
          const next = price.dataset[period];
          if (next) price.textContent = next;
        });
      });
    });
  }

  function initPlanComparison(root) {
    if (root.dataset.arnsmesuReady === "1") return;
    const buttons = Array.from(root.querySelectorAll("[data-plan]"));
    if (!buttons.length) return;
    root.dataset.arnsmesuReady = "1";
    registerCleanup(root, function () { delete root.dataset.arnsmesuReady; });

    function activate(plan) {
      root.dataset.activePlan = plan;
      root.querySelectorAll("[data-plan-cell]").forEach(function (cell) {
        cell.classList.toggle("is-active-plan", cell.dataset.planCell === plan);
      });
      buttons.forEach(function (button) {
        button.setAttribute("aria-selected", button.dataset.plan === plan ? "true" : "false");
      });
    }

    activate(root.dataset.activePlan || buttons[0].dataset.plan);
    buttons.forEach(function (button) {
      managedEvent(root, button, "click", function () { activate(button.dataset.plan); });
    });
  }

  function scan(scope) {
    const root = scope && scope.querySelectorAll ? scope : document;
    runtime.find(root, "[data-arnsmesu-pricing]").forEach(initPricing);
    runtime.find(root, "[data-arnsmesu-plan-compare]").forEach(initPlanComparison);
  }

  runtime.register("interactions", ["arnsmesu-pricing-table", "arnsmesu-plan-comparison"], scan);
})();
