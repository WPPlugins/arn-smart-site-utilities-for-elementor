(function () {
  "use strict";
  document.addEventListener("DOMContentLoaded", function () {
    const screen = document.querySelector("[data-arnsmesu-media-screen]");
    if (!screen || !window.arnsmesuMedia) return;
    const status = screen.querySelector("[data-arnsmesu-batch-status]");

    function selectedRows() {
      return Array.from(screen.querySelectorAll("[data-arnsmesu-media-row]")).filter(function (row) {
        const checkbox = row.querySelector("[data-arnsmesu-select]");
        return checkbox && checkbox.checked;
      });
    }

    function field(row, name) {
      return row.querySelector('[data-field="' + name + '"]');
    }

    function changes(row) {
      const result = {};
      row.querySelectorAll("[data-field]").forEach(function (input) { result[input.dataset.field] = input.value; });
      row.querySelectorAll("[data-field-toggle]").forEach(function (input) { result[input.dataset.fieldToggle] = input.checked; });
      return result;
    }

    function note(row, message, error) {
      const target = row.querySelector("[data-arnsmesu-row-note]");
      if (!target) return;
      target.textContent = message || "";
      target.classList.toggle("is-error", Boolean(error));
    }

    function request(action, row, extra) {
      const body = new URLSearchParams({
        action: action,
        nonce: window.arnsmesuMedia.nonce,
        attachment_id: row.dataset.id,
      });
      Object.keys(extra || {}).forEach(function (key) { body.set(key, extra[key]); });
      return window.fetch(window.arnsmesuMedia.ajaxUrl, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString(),
      }).then(function (response) { return response.json(); }).then(function (payload) {
        if (!payload || !payload.success) {
          const message = payload && payload.data && payload.data.message ? payload.data.message : window.arnsmesuMedia.i18n.failed;
          throw new Error(message);
        }
        return payload.data;
      });
    }

    function preview(row) {
      note(row, window.arnsmesuMedia.i18n.working, false);
      return request("arnsmesu_media_suggest", row).then(function (data) {
        const suggestion = data.suggestion || {};
        ["filename_base", "title", "alt_text"].forEach(function (name) { const input = field(row, name); if (input && Object.prototype.hasOwnProperty.call(suggestion, name)) input.value = suggestion[name]; });
        const slug = field(row, "slug"); if (slug && suggestion.filename_base) slug.value = suggestion.filename_base;
        const confidence = typeof suggestion.confidence === "number" ? " · " + Math.round(suggestion.confidence * 100) + "%" : "";
        const warnings = Array.isArray(suggestion.warnings) && suggestion.warnings.length ? " · " + suggestion.warnings.join("; ") : "";
        const usage = data.usage ? " · " + data.usage : "";
        note(row, window.arnsmesuMedia.i18n.previewed + confidence + warnings + usage, false);
        return data;
      }).catch(function (error) { note(row, error.message, true); throw error; });
    }

    function apply(row) {
      note(row, window.arnsmesuMedia.i18n.working, false);
      return request("arnsmesu_media_apply", row, { changes: JSON.stringify(changes(row)) }).then(function (data) {
        // A reference that kept changing during the rename is named, so it can be fixed by hand.
        note(row, window.arnsmesuMedia.i18n.applied + " · " + (data.result.filename || "") + (data.result.notice ? " · " + data.result.notice : ""), Boolean(data.result.notice));
        row.classList.add("is-applied");
        return data;
      }).catch(function (error) { note(row, error.message, true); throw error; });
    }

    function runSequential(rows, operation) {
      let completed = 0;
      return rows.reduce(function (promise, row) {
        return promise.then(function () {
          if (status) status.textContent = completed + "/" + rows.length;
          return operation(row).catch(function () { return null; }).then(function () { completed += 1; });
        });
      }, Promise.resolve()).then(function () { if (status) status.textContent = completed + "/" + rows.length; });
    }

    screen.addEventListener("click", function (event) {
      const row = event.target.closest("[data-arnsmesu-media-row]");
      if (event.target.matches("[data-arnsmesu-preview]") && row) preview(row).catch(function () {});
      if (event.target.matches("[data-arnsmesu-apply]") && row && window.confirm(window.arnsmesuMedia.i18n.confirmApply)) apply(row).catch(function () {});
      if (event.target.matches("[data-arnsmesu-rollback]") && row && window.confirm(window.arnsmesuMedia.i18n.confirmRestore)) {
        note(row, window.arnsmesuMedia.i18n.working, false);
        request("arnsmesu_media_rollback", row).then(function (data) {
          // The page is reloaded only when every reference was restored; otherwise the list stays readable.
          if (data.result && data.result.notice) { note(row, window.arnsmesuMedia.i18n.restored + " · " + data.result.notice, true); return; }
          note(row, window.arnsmesuMedia.i18n.restored, false); window.location.reload();
        }).catch(function (error) { note(row, error.message, true); });
      }
      if (event.target.matches("[data-arnsmesu-batch-preview]")) {
        const rows = selectedRows(); if (!rows.length) { window.alert(window.arnsmesuMedia.i18n.select); return; } runSequential(rows, preview);
      }
      if (event.target.matches("[data-arnsmesu-batch-apply]")) {
        const rows = selectedRows(); if (!rows.length) { window.alert(window.arnsmesuMedia.i18n.select); return; } if (window.confirm(window.arnsmesuMedia.i18n.confirmApply)) runSequential(rows, apply);
      }
      if (event.target.matches("[data-arnsmesu-replace-preview]")) {
        const from = screen.querySelector("[data-arnsmesu-replace-from]").value;
        const to = screen.querySelector("[data-arnsmesu-replace-to]").value;
        if (!from) return;
        selectedRows().forEach(function (targetRow) { targetRow.querySelectorAll("[data-field]").forEach(function (input) { input.value = input.value.split(from).join(to); }); note(targetRow, window.arnsmesuMedia.i18n.previewed, false); });
      }
    });

    const selectAll = screen.querySelector("[data-arnsmesu-select-all]");
    if (selectAll) selectAll.addEventListener("change", function () { screen.querySelectorAll("[data-arnsmesu-select]").forEach(function (input) { input.checked = selectAll.checked; }); });
  });
})();
