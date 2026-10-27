(function ($) {
  "use strict";

  const eligibleControls = {
    "arnsmesu-advanced-heading": ["eyebrow", "before", "highlight", "after", "description"],
    "arnsmesu-icon-menu": ["heading", "label"],
  };
  let panelObserver = null;

	function insertAtCursor(field, shortcode, bookmark) {
		if (!field) return;
		const editor = window.tinymce && field.id ? window.tinymce.get(field.id) : null;
		if (editor && !editor.isHidden()) {
			editor.focus();
			if (bookmark) {
				try { editor.selection.moveToBookmark(bookmark); } catch (error) { /* Use the current caret if the editor rebuilt. */ }
			}
			editor.execCommand("mceInsertContent", false, shortcode);
			editor.save();
		} else {
			const value = field.value || "";
			const start = typeof field.selectionStart === "number" ? field.selectionStart : value.length;
			const end = typeof field.selectionEnd === "number" ? field.selectionEnd : start;
			field.value = value.slice(0, start) + shortcode + value.slice(end);
			field.focus();
			if (field.setSelectionRange) field.setSelectionRange(start + shortcode.length, start + shortcode.length);
		}
		field.dispatchEvent(new Event("input", { bubbles: true }));
		field.dispatchEvent(new Event("change", { bubbles: true }));
	}

	function closeCompanyPicker() {
		const picker = document.querySelector(".arnsmesu-company-picker");
		if (picker) picker.remove();
	}

	function openCompanyPicker(field) {
		closeCompanyPicker();
		const activeEditor = window.tinymce && field.id ? window.tinymce.get(field.id) : null;
		let bookmark = null;
		if (activeEditor && !activeEditor.isHidden()) {
			try { bookmark = activeEditor.selection.getBookmark(2, true); } catch (error) { bookmark = null; }
		}
		const data = window.arnsmesuEditorData || { groups: [], i18n: {} };
		const picker = document.createElement("div");
		picker.className = "arnsmesu-company-picker";
		const backdrop = document.createElement("div");
		backdrop.className = "arnsmesu-company-picker__backdrop";
		const dialog = document.createElement("section");
		dialog.className = "arnsmesu-company-picker__dialog";
		dialog.setAttribute("role", "dialog");
		dialog.setAttribute("aria-modal", "true");
		const header = document.createElement("header");
		const title = document.createElement("strong");
		const closeButton = document.createElement("button");
		closeButton.type = "button";
		closeButton.className = "arnsmesu-company-picker__close";
		header.appendChild(title);
		header.appendChild(closeButton);
		const search = document.createElement("input");
		search.className = "arnsmesu-company-picker__search";
		search.type = "search";
		const groups = document.createElement("div");
		groups.className = "arnsmesu-company-picker__groups";
		const empty = document.createElement("p");
		empty.className = "arnsmesu-company-picker__empty";
		empty.hidden = true;
		dialog.appendChild(header);
		dialog.appendChild(search);
		dialog.appendChild(groups);
		dialog.appendChild(empty);
		picker.appendChild(backdrop);
		picker.appendChild(dialog);
		title.textContent = data.i18n.title || "Company Data Shortcodes";
		closeButton.textContent = "×";
		closeButton.setAttribute("aria-label", data.i18n.close || "Close");
		search.placeholder = data.i18n.search || "Search company shortcodes...";
		empty.textContent = data.i18n.empty || "No matching fields found.";
		(data.groups || []).forEach(function (group) {
			const section = document.createElement("section");
			section.className = "arnsmesu-company-picker__group";
			const heading = document.createElement("h4");
			heading.textContent = group.label;
			section.appendChild(heading);
			(group.fields || []).forEach(function (item) {
				const button = document.createElement("button");
				button.type = "button";
				button.className = "arnsmesu-company-picker__field";
				button.dataset.search = (group.label + " " + item.label + " " + item.key).toLowerCase();
				const label = document.createElement("span");
				label.textContent = item.label;
				const code = document.createElement("code");
				code.textContent = item.shortcode;
				button.appendChild(label);
				button.appendChild(code);
				button.addEventListener("click", function () { insertAtCursor(field, item.shortcode, bookmark); closeCompanyPicker(); });
				section.appendChild(button);
			});
			groups.appendChild(section);
		});
		function closePicker(event) { if (event) event.preventDefault(); closeCompanyPicker(); }
		closeButton.addEventListener("click", closePicker);
		backdrop.addEventListener("click", closePicker);
		search.addEventListener("input", function () {
			const query = search.value.trim().toLowerCase();
			let matches = 0;
			groups.querySelectorAll(".arnsmesu-company-picker__group").forEach(function (section) {
				let sectionMatches = 0;
				section.querySelectorAll(".arnsmesu-company-picker__field").forEach(function (button) {
					const visible = !query || button.dataset.search.indexOf(query) !== -1;
					button.hidden = !visible;
					if (visible) { matches += 1; sectionMatches += 1; }
				});
				section.hidden = sectionMatches === 0;
			});
			empty.hidden = matches !== 0;
		});
		document.body.appendChild(picker);
		picker.addEventListener("keydown", function (event) { if (event.key === "Escape") closePicker(event); });
		search.focus();
	}

	function decorateSmartEditor(panel, model) {
		if (!model || model.get("widgetType") !== "arnsmesu-smart-text-editor") return;
		panel.querySelectorAll(".elementor-control-content").forEach(function (row) {
			if (row.querySelector(".arnsmesu-add-company-data")) return;
			const label = row.querySelector(".elementor-control-title");
			const field = row.querySelector("textarea");
			if (!label || !field) return;
			const button = document.createElement("button");
			button.type = "button";
			button.className = "arnsmesu-add-company-data";
			button.textContent = (window.arnsmesuEditorData && window.arnsmesuEditorData.i18n.button) || "Add Shortcode";
			button.addEventListener("mousedown", function (event) { event.preventDefault(); });
			button.addEventListener("click", function (event) { event.preventDefault(); openCompanyPicker(field); });
			label.parentNode.appendChild(button);
		});
	}

  function wrapSelection(field) {
    const value = field.value || "";
    const start = typeof field.selectionStart === "number" ? field.selectionStart : 0;
    const end = typeof field.selectionEnd === "number" ? field.selectionEnd : value.length;
    if (start === end) return;
    const selected = value.slice(start, end);
    if (/<\/?span\b/i.test(selected)) return;
    const open = '<span class="arnsmesu-ltr" dir="ltr">';
    field.value = value.slice(0, start) + open + selected + "</span>" + value.slice(end);
    field.dispatchEvent(new Event("input", { bubbles: true }));
    field.dispatchEvent(new Event("change", { bubbles: true }));
    field.focus();
    field.setSelectionRange(start + open.length, start + open.length + selected.length);
  }

  function decoratePanel(model) {
    const panel = document.querySelector("#elementor-panel-content-wrapper");
    if (!panel || !model) return;
	decorateSmartEditor(panel, model);
    (eligibleControls[model.get("widgetType")] || []).forEach(function (name) {
      panel.querySelectorAll(".elementor-control-" + name).forEach(function (row) {
        if (row.querySelector(".arnsmesu-add-ltr-span")) return;
        const label = row.querySelector(".elementor-control-title");
        const field = row.querySelector("textarea, input[type='text']");
        if (!label || !field) return;
        const button = document.createElement("button");
        button.type = "button";
        button.className = "arnsmesu-add-ltr-span";
        button.textContent = "LTR span";
        button.title = "Wrap the selected text in a safe LTR span";
        button.addEventListener("mousedown", function (event) { event.preventDefault(); });
        button.addEventListener("click", function (event) { event.preventDefault(); wrapSelection(field); });
        label.parentNode.appendChild(button);
      });
    });
  }

  function register() {
    if (!window.elementor || !elementor.hooks) return;
    elementor.hooks.addAction("panel/open_editor/widget", function (panel, model) {
      const content = document.querySelector("#elementor-panel-content-wrapper");
      const refresh = function () { window.requestAnimationFrame(function () { decoratePanel(model); }); };
      refresh();
      if (!content) return;
      if (panelObserver) panelObserver.disconnect();
      panelObserver = new MutationObserver(refresh);
      panelObserver.observe(content, { childList: true, subtree: true });
    });
  }

  $(window).on("elementor:init", register);
  if (window.elementor && elementor.hooks) register();
})(jQuery);
