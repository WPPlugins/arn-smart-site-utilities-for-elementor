/**
 * Push Notifications (VDX-F-056): the "Push notification" panel of the block
 * editor's post settings (no build step: wp.element.createElement).
 *
 * Before publishing: "Send to subscribers when published" (ticked by default
 * from the settings), an own title and text. The choices are post meta
 * (_arnvx_push_send, _arnvx_push_title, _arnvx_push_text) saved with the post;
 * the message is made once the post and its meta are saved and sent one
 * minute later (ARNSMESU_Push_Triggers). After publishing: the result.
 */
(function (wp, config) {
	"use strict";

	if (!wp || !wp.plugins || !config) {
		return;
	}

	var el = wp.element.createElement;
	var components = wp.components;
	var data = wp.data;
	var i18n = config.i18n;
	// WordPress 6.6 moved the panel to wp.editor; 6.5 has it in wp.editPost.
	var Panel = (wp.editor && wp.editor.PluginDocumentSettingPanel) || (wp.editPost && wp.editPost.PluginDocumentSettingPanel);

	if (!Panel) {
		return;
	}

	function PushPanel() {
		var post = data.useSelect(function (select) {
			var editor = select("core/editor");
			return {
				status: editor.getCurrentPostAttribute("status"),
				meta: editor.getEditedPostAttribute("meta") || {},
			};
		}, []);
		var editPost = data.useDispatch("core/editor").editPost;
		var children = [];

		function setMeta(key, value) {
			var change = {};
			change[key] = value;
			editPost({ meta: change });
		}

		if (!config.enabled) {
			children.push(el("p", { key: "off", className: "description" }, i18n.off));
		}
		if (config.result && config.result.note) {
			children.push(el("p", { key: "note", className: "description" }, config.result.note));
		}
		if ("publish" === post.status) {
			children.push(el("p", { key: "after" }, el("strong", null, i18n.after)));
			children.push(el("p", { key: "result" }, config.resultText || i18n.notSent));
			return el(Panel, { name: "arnsmesu-push", title: i18n.panel, className: "arnsmesu-push-editor" }, children);
		}

		children.push(el(components.CheckboxControl, {
			key: "send",
			label: i18n.send,
			checked: "1" === post.meta._arnvx_push_send,
			onChange: function (checked) {
				setMeta("_arnvx_push_send", checked ? "1" : "0");
			},
		}));
		children.push(el(components.TextControl, {
			key: "title",
			label: i18n.title,
			help: i18n.titleHelp,
			value: post.meta._arnvx_push_title || "",
			maxLength: 80,
			onChange: function (value) {
				setMeta("_arnvx_push_title", value);
			},
		}));
		children.push(el(components.TextareaControl, {
			key: "text",
			label: i18n.text,
			help: i18n.textHelp,
			value: post.meta._arnvx_push_text || "",
			maxLength: 180,
			rows: 3,
			onChange: function (value) {
				setMeta("_arnvx_push_text", value);
			},
		}));
		children.push(el("p", { key: "when", className: "description" }, i18n.when));

		return el(Panel, { name: "arnsmesu-push", title: i18n.panel, className: "arnsmesu-push-editor" }, children);
	}

	wp.plugins.registerPlugin("arnsmesu-push", {
		render: PushPanel,
		icon: "megaphone",
	});
})(window.wp, window.arnsmesuPushEditor);
