(function () {
	"use strict";

	if (!window.tinymce || !window.tinymce.PluginManager) return;

	window.tinymce.PluginManager.add("arnsmesu_typography_reset", function (editor) {
		function cleanNode(node) {
			if (!node || node.nodeType !== 1) return;
			editor.dom.setStyle(node, "font-family", "");
			editor.dom.setStyle(node, "font-size", "");
			if (node.nodeName === "FONT") {
				editor.dom.remove(node, true);
				return;
			}
			if (node.nodeName === "SPAN" && !node.getAttribute("style") && !node.className) {
				editor.dom.remove(node, true);
			}
		}

		function resetSelection() {
			try {
				editor.formatter.remove("fontname");
				editor.formatter.remove("fontsize");
			} catch (error) {
				// Older TinyMCE builds are handled by the DOM cleanup below.
			}

			// With no text range, clean only the current inline node. For an active
			// selection TinyMCE's formatters above deliberately limit the reset to
			// the selected characters instead of changing the complete paragraph.
			if (editor.selection.isCollapsed()) {
				cleanNode(editor.selection.getNode());
			}
			editor.nodeChanged();
			editor.fire("change");
		}

		editor.addButton("arnsmesu_reset_typography", {
			text: "Default",
			tooltip: "Reset selected font and size to Default / Inherit",
			onclick: resetSelection
		});

		editor.on("BeforeExecCommand", function (event) {
			var command = String(event.command || "").toLowerCase();
			var value = String(event.value || "").toLowerCase();
			if (command === "fontname" && value === "inherit") {
				if (event.preventDefault) event.preventDefault();
				resetSelection();
			}
		});
	});
})();
