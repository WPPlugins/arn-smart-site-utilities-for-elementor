(function () {
  "use strict";

  var scheduled = false;

  function labelFor(row) {
    return (row.textContent || "").replace(/\s+/g, " ").trim().toLowerCase();
  }

  function removeDuplicateRows() {
    scheduled = false;
    var marks = document.querySelectorAll(".arn-smart-elementor-site-utilities-mark");
    var rows = [];

    marks.forEach(function (mark) {
      var row = mark.closest("li, [role='tab'], button, .elementor-icons-manager__tab__item");
      if (row && rows.indexOf(row) === -1) rows.push(row);
    });

    var seen = Object.create(null);
    rows.forEach(function (row) {
      var key = labelFor(row);
      if (!key) return;
      if (seen[key]) {
        row.remove();
      } else {
        seen[key] = true;
      }
    });
  }

  function cleanIconLabels() {
    var labels = window.arnsmesuIconPicker && window.arnsmesuIconPicker.labels;
    if (!labels) return;

    document.querySelectorAll("[class*='arn-icon-']").forEach(function (icon) {
      var id = Array.prototype.find.call(icon.classList, function (className) {
        return className.indexOf("arn-icon-") === 0 && className !== "arn-icon-mask";
      });
      if (!id) return;
      id = id.slice(9);
      if (!labels[id]) return;

      var item = icon.closest(".elementor-icons-manager__tab__item, li, button") ||
        icon.closest("[title], [data-title]");
      if (!item || item.dataset.arnsmesuCleanLabel === labels[id]) return;

      if (item.hasAttribute("title")) item.setAttribute("title", labels[id]);
      if (item.hasAttribute("data-title")) item.setAttribute("data-title", labels[id]);

      Array.prototype.forEach.call(item.childNodes, function (node) {
        if (node.nodeType === 3 && node.nodeValue.trim()) node.nodeValue = labels[id];
      });
      item.querySelectorAll(
        ".elementor-icons-manager__tab__item__name, " +
        ".elementor-icons-manager__tab__item__title, " +
        "[class$='__name'], [class$='__title'], span, small, .title, .label"
      ).forEach(function (label) {
        if (!label.contains(icon)) label.textContent = labels[id];
      });
      item.dataset.arnsmesuCleanLabel = labels[id];
    });
  }

  function scheduleCleanup() {
    if (scheduled) return;
    scheduled = true;
    window.requestAnimationFrame(function () {
      removeDuplicateRows();
      cleanIconLabels();
    });
  }

  new MutationObserver(scheduleCleanup).observe(document.documentElement, {
    childList: true,
    subtree: true
  });
  document.addEventListener("click", scheduleCleanup, true);
  scheduleCleanup();
}());
