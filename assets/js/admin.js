document.addEventListener("DOMContentLoaded", function () {
  // Translated texts of the screen (ARNSMESU_Admin_Assets, arnsmesuAdmin.text).
  const text = (window.arnsmesuAdmin && window.arnsmesuAdmin.text) || {};
  /** A translated text with its %s or %1$s, %2$s filled in. */
  function format(template) {
    const values = Array.prototype.slice.call(arguments, 1);
    let next = 0;
    return String(template || "").replace(/%(?:(\d+)\$)?s/g, function (match, position) {
      const value = position ? values[Number(position) - 1] : values[next++];
      return undefined === value ? "" : String(value);
    });
  }
  const requested = window.location.hash.replace("#", "");
  const shell = document.querySelector(".arnsmesu-admin[data-arnsmesu-view]");
  const view = shell ? shell.dataset.arnsmesuView : "";
  const settingsForm = document.querySelector(".arnsmesu-settings-form");

  if (shell && settingsForm) {
    const standalonePanels = {
      design: "arnsmesu-panel-design",
      icons: "arnsmesu-panel-icons",
      visibility: "arnsmesu-panel-visibility",
    };

    settingsForm.querySelectorAll(":scope > .arnsmesu-panel").forEach(function (panel) {
      panel.hidden = true;
      panel.classList.remove("is-active");
    });

    if (standalonePanels[view]) {
      const panel = document.getElementById(standalonePanels[view]);
      if (panel) {
        panel.hidden = false;
        panel.classList.add("is-active");
      }
    }

    // options.php sends the browser back to the form's _wp_http_referer; with the open section
    // (#…) on it, the screen opens again on the section that was saved instead of the first one.
    settingsForm.addEventListener("submit", function () {
      const referer = settingsForm.querySelector("input[name='_wp_http_referer']");
      if (referer && window.location.hash) {
        referer.value = referer.value.split("#")[0] + window.location.hash;
      }
    });
  }

  document.querySelectorAll("[data-arnsmesu-tablist]").forEach(function (tablist) {
    const tabs = Array.from(tablist.querySelectorAll(":scope > [role='tab']"));

    function activateTab(tab, updateHash) {
      if (!tab) return;
      tabs.forEach(function (item) {
        const active = item === tab;
        const panel = document.getElementById(item.getAttribute("aria-controls"));
        item.classList.toggle("is-active", active);
        item.setAttribute("aria-selected", active ? "true" : "false");
        item.tabIndex = active ? 0 : -1;
        if (panel) {
          panel.classList.toggle("is-active", active);
          panel.hidden = !active;
        }
      });
      if (updateHash && window.history && window.history.replaceState) {
        window.history.replaceState(null, "", "#" + tab.dataset.arnsmesuTabValue);
      }
    }

    tabs.forEach(function (tab, index) {
      tab.addEventListener("click", function () { activateTab(tab, true); });
      tab.addEventListener("keydown", function (event) {
        let next = index;
        const rtl = window.getComputedStyle(tablist).direction === "rtl";
        const forward = rtl ? "ArrowLeft" : "ArrowRight";
        const backward = rtl ? "ArrowRight" : "ArrowLeft";
        if (event.key === forward) next = (index + 1) % tabs.length;
        else if (event.key === backward) next = (index - 1 + tabs.length) % tabs.length;
        else if (event.key === "Home") next = 0;
        else if (event.key === "End") next = tabs.length - 1;
        else return;
        event.preventDefault();
        activateTab(tabs[next], true);
        tabs[next].focus();
      });
    });

    let initial = tabs.find(function (tab) {
      return tab.dataset.arnsmesuTabValue === requested || tab.getAttribute("aria-controls") === requested;
    });
    if (!initial && "primary" === tablist.dataset.arnsmesuTablist && requested.indexOf("visibility-") === 0) {
      initial = tabs.find(function (tab) { return tab.dataset.arnsmesuTabValue === "visibility"; });
    }
    activateTab(initial || tabs.find(function (tab) { return tab.getAttribute("aria-selected") === "true"; }) || tabs[0], false);
  });

  if (requested.indexOf("arnsmesu-panel-") === 0) {
    const anchoredPanel = document.getElementById(requested);
    if (anchoredPanel && !anchoredPanel.hidden) {
      window.requestAnimationFrame(function () { anchoredPanel.scrollIntoView({ block: "start" }); });
    }
  }

  const engineToggle = document.querySelector("[data-arnsmesu-engine-toggle]");
  const engineSettings = document.querySelector("[data-arnsmesu-engine-settings]");
  const engineRoot = document.querySelector("[data-arnsmesu-engine]");
  const engineStatus = document.querySelector("[data-arnsmesu-engine-status]");

	function syncEngineState() {
		if (!engineToggle || !engineSettings) return;
		const enabled = engineToggle.checked;
		if (engineRoot) engineRoot.classList.toggle("is-engine-enabled", enabled);
    if (engineStatus) {
      engineStatus.textContent = enabled ? engineStatus.dataset.enabledLabel : engineStatus.dataset.disabledLabel;
    }
  }

  if (engineToggle) engineToggle.addEventListener("change", syncEngineState);
  syncEngineState();

  document.querySelectorAll("[data-arnsmesu-qm-add]").forEach(function (button) {
    button.addEventListener("click", function (event) {
      event.preventDefault();
      var rows = document.querySelector("[data-arnsmesu-qm-rows]");
      var template = document.querySelector("[data-arnsmesu-qm-template]");
      if (!rows || !template) { return; }
      var uid = "new_" + Date.now().toString(36) + "_" + Math.floor(Math.random() * 10000).toString(36);
      // Clone the server-rendered row and give its field names (and ids) the new row key.
      var row = template.content.cloneNode(true).firstElementChild;
      if (!row) { return; }
      [row].concat(Array.from(row.querySelectorAll("*"))).forEach(function (element) {
        Array.from(element.attributes).forEach(function (attribute) {
          if (attribute.value.indexOf("__INDEX__") !== -1) {
            element.setAttribute(attribute.name, attribute.value.split("__INDEX__").join(uid));
          }
        });
      });
      rows.appendChild(row);
    });
  });

  document.addEventListener("click", function (event) {
    var removeButton = event.target.closest("[data-arnsmesu-qm-js-remove]");
    if (!removeButton) { return; }
    event.preventDefault();
    var row = removeButton.closest(".arnsmesu-qm-row");
    if (row) { row.remove(); }
  });

  // Copy buttons: copy the value of the field they name (the Site Banner shortcode).
  document.querySelectorAll("[data-arnsmesu-copy]").forEach(function (button) {
    button.addEventListener("click", function () {
      var field = document.getElementById(button.dataset.arnsmesuCopy);
      if (!field) { return; }
      field.select();
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(field.value);
      }
    });
  });

  document.querySelectorAll(".arnsmesu-media-button").forEach(function (button) {
    button.addEventListener("click", function () {
      const target = document.getElementById(button.dataset.target);
      const type = button.dataset.type || "image";
      if (!target || typeof wp === "undefined" || !wp.media) return;
      const frame = wp.media({
        title: type === "video" ? text.chooseVideo : text.chooseImage,
        button: { text: text.useFile },
        library: { type: type },
        multiple: false,
      });
      frame.on("select", function () {
        const attachment = frame.state().get("selection").first().toJSON();
        target.value = attachment.url || "";
        target.dispatchEvent(new Event("change", { bubbles: true }));
      });
      frame.open();
    });
  });

  document.querySelectorAll(".arnsmesu-media-clear").forEach(function (button) {
    button.addEventListener("click", function () {
      const target = document.getElementById(button.dataset.target);
      if (target) {
        target.value = "";
        target.dispatchEvent(new Event("change", { bubbles: true }));
        target.focus();
      }
    });
  });


  const manager = document.querySelector("[data-arnsmesu-icon-manager]");
  if (manager && window.arnsmesuIconManager && (!shell || view === "icons")) {
    const categoriesRoot = manager.querySelector("[data-arnsmesu-categories]");
    const categorySelect = manager.querySelector("[data-arnsmesu-category-select]");
    const grid = manager.querySelector("[data-arnsmesu-icon-grid]");
    const search = manager.querySelector("[data-arnsmesu-icon-search]");
    const myInputs = manager.querySelector("[data-arnsmesu-my-inputs]");
    const addButton = manager.querySelector("[data-arnsmesu-add-visible]");
    const pagination = manager.querySelector("[data-arnsmesu-icon-pagination]");
    const pageStatus = manager.querySelector("[data-arnsmesu-icon-page-status]");
    let catalog = null;
    let activeCategory = "";
    const defaultCategory = "__default__";
    const batchSize = 120;
    let visibleLimit = batchSize;
    let availableIconCount = 0;
    let scrollScheduled = false;
    let staged = new Set();
    const packPromises = new Map();
    const packStylePromises = new Map();
    let myIcons = new Set(Array.from(myInputs.querySelectorAll("input")).map(function (input) { return input.value; }));

    function loadPackStyle(group) {
      if (!group || !arnsmesuIconManager.catalogPackStyleUrls || !arnsmesuIconManager.catalogPackStyleUrls[group]) {
        return Promise.resolve();
      }
      if (packStylePromises.has(group)) return packStylePromises.get(group);
      const request = new Promise(function (resolve) {
        const link = document.createElement("link");
        link.rel = "stylesheet";
        link.href = arnsmesuIconManager.catalogPackStyleUrls[group];
        link.onload = resolve;
        link.onerror = resolve;
        document.head.appendChild(link);
      });
      packStylePromises.set(group, request);
      return request;
    }

    function loadPack(group) {
      if (!group || !arnsmesuIconManager.catalogPackUrls || !arnsmesuIconManager.catalogPackUrls[group]) {
        return Promise.reject(new Error("Unknown icon catalog pack."));
      }
      if (packPromises.has(group)) return packPromises.get(group);
      const request = Promise.all([
        fetch(arnsmesuIconManager.catalogPackUrls[group], { credentials: "same-origin" })
        .then(function (response) {
          if (!response.ok) throw new Error("The icon catalog pack could not be loaded.");
          return response.json();
        }),
        loadPackStyle(group),
      ]).then(function (result) {
          const data = result[0];
          Object.keys(data.categories || {}).forEach(function (slug) {
            catalog.categories[slug] = Object.assign(catalog.categories[slug] || {}, data.categories[slug]);
          });
          return data;
        });
      packPromises.set(group, request);
      return request;
    }

    function ensureCategory(slug) {
      const category = catalog && catalog.categories ? catalog.categories[slug] : null;
      if (!category) return Promise.reject(new Error("Unknown icon category."));
      if (Array.isArray(category.icons)) return Promise.resolve(category);
      return loadPack(category.pack).then(function () { return catalog.categories[slug]; });
    }

    function scrollableParents(element) {
      const parents = [];
      let parent = element ? element.parentElement : null;
      while (parent && parent !== document.body) {
        const style = window.getComputedStyle(parent);
        if (/(auto|scroll)/.test(style.overflowY) && parent.scrollHeight > parent.clientHeight) {
          parents.push(parent);
        }
        parent = parent.parentElement;
      }
      return parents;
    }

    function captureViewport() {
      return {
        x: window.scrollX,
        y: window.scrollY,
        parents: scrollableParents(manager).map(function (element) {
          return { element: element, top: element.scrollTop, left: element.scrollLeft };
        }),
      };
    }

    function restoreViewport(snapshot) {
      if (!snapshot) return;
      snapshot.parents.forEach(function (entry) {
        entry.element.scrollTop = entry.top;
        entry.element.scrollLeft = entry.left;
      });
      window.scrollTo({ top: snapshot.y, left: snapshot.x, behavior: "auto" });
    }

    function keepViewport(action) {
      const snapshot = captureViewport();
      const result = action();
      restoreViewport(snapshot);
      window.requestAnimationFrame(function () {
        restoreViewport(snapshot);
        window.requestAnimationFrame(function () { restoreViewport(snapshot); });
      });
      return result;
    }

    function enabledCategories() {
      return new Set(Array.from(categoriesRoot.querySelectorAll("input:checked")).map(function (input) { return input.value; }));
    }
    function syncMyInputs() {
      myInputs.innerHTML = "";
      myIcons.forEach(function (id) {
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = arnsmesuIconManager.optionKey + "[my_icons][]";
        input.value = id;
        myInputs.appendChild(input);
      });
    }
    function updateCounts() {
      if (!catalog) return;
      const enabled = enabledCategories();
      const ids = new Set(catalog.default_icons || []);
      let unloadedIconCount = 0;
      myIcons.forEach(function (id) { ids.add(id); });
      enabled.forEach(function (slug) {
        const category = catalog.categories[slug];
        if (category && Array.isArray(category.icons)) {
          category.icons.forEach(function (icon) { ids.add(icon.id); });
        } else if (category) {
          unloadedIconCount += Number(category.count) || 0;
        }
      });
      manager.querySelector("[data-arnsmesu-default-count]").textContent = (catalog.default_icons || []).length.toLocaleString();
      manager.querySelector("[data-arnsmesu-my-count]").textContent = myIcons.size.toLocaleString();
      manager.querySelector("[data-arnsmesu-category-count]").textContent = enabled.size.toLocaleString();
      manager.querySelector("[data-arnsmesu-active-count]").textContent = (ids.size + unloadedIconCount).toLocaleString();
    }
    function renderGrid(preserveScroll) {
      const previousScrollTop = preserveScroll ? grid.scrollTop : 0;
      grid.innerHTML = "";
      addButton.disabled = staged.size === 0;
      if (!catalog || !activeCategory) return;
      const isDefault = activeCategory === defaultCategory;
      const category = isDefault ? {
        label: text.defaultIcons,
        count: (catalog.default_icons || []).length,
        icons: (catalog.default_icons || []).map(function (id) {
          const labels = catalog.default_icon_labels || {};
          return { id: id, label: labels[id] || id.replace(/^pack-/, "").replace(/-/g, " ") };
        }),
      } : catalog.categories[activeCategory];
      if (!category) return;
      if (!Array.isArray(category.icons)) {
        grid.textContent = text.loadingPack;
        ensureCategory(activeCategory).then(renderGrid).catch(function () {
          grid.textContent = text.packFailed;
        });
        return;
      }
      const needle = search.value.trim().toLowerCase();
      manager.querySelector("[data-arnsmesu-browser-title]").textContent = category.label;
      manager.querySelector("[data-arnsmesu-browser-help]").textContent = format(isDefault ? text.defaultHelp : text.categoryHelp, category.count.toLocaleString());
      const filteredIcons = category.icons.filter(function (icon) { return !needle || icon.label.toLowerCase().includes(needle) || icon.id.includes(needle); });
      availableIconCount = filteredIcons.length;
      filteredIcons.slice(0, visibleLimit).forEach(function (icon) {
        const label = document.createElement("label");
        label.className = "arnsmesu-icon-item" + (isDefault ? " is-default" : (myIcons.has(icon.id) ? " is-added" : ""));
        if (!isDefault) {
          const input = document.createElement("input");
          input.type = "checkbox";
          input.value = icon.id;
          input.checked = myIcons.has(icon.id) || staged.has(icon.id);
          label.appendChild(input);
        }
        const glyph = document.createElement("span");
        glyph.className = "arn-icon arn-icon-" + icon.id;
        glyph.setAttribute("aria-hidden", "true");
        label.appendChild(glyph);
        const caption = document.createElement("small");
        caption.textContent = icon.label;
        label.appendChild(caption);
        const checkbox = label.querySelector("input");
        if (checkbox) checkbox.addEventListener("change", function (event) {
          const top = window.scrollY;
          if (event.target.checked) {
            staged.add(icon.id);
          } else {
            staged.delete(icon.id);
            if (myIcons.has(icon.id)) {
              myIcons.delete(icon.id);
              syncMyInputs();
              updateCounts();
              label.classList.remove("is-added");
            }
          }
          addButton.disabled = staged.size === 0;
          window.requestAnimationFrame(function () { window.scrollTo({ top: top, left: window.scrollX, behavior: "auto" }); });
        });
        grid.appendChild(label);
      });
      const shown = Math.min(visibleLimit, filteredIcons.length);
      pagination.hidden = shown >= filteredIcons.length;
      pageStatus.textContent = filteredIcons.length ? format(text.showing, shown.toLocaleString(), filteredIcons.length.toLocaleString()) : text.noMatch;
      if (preserveScroll) grid.scrollTop = previousScrollTop;
    }
    /** Category row button: a bold name and an empty count line the caller fills. */
    function categoryButton(name) {
      const button = document.createElement("button");
      button.type = "button";
      const title = document.createElement("strong");
      title.textContent = name;
      button.appendChild(title);
      button.appendChild(document.createElement("small"));
      return button;
    }
    function renderCategories() {
      categoriesRoot.innerHTML = "";
      categorySelect.innerHTML = "";
      const defaultOption = document.createElement("option");
      defaultOption.value = defaultCategory;
      defaultOption.textContent = format(text.defaultCount, (catalog.default_icons || []).length);
      categorySelect.appendChild(defaultOption);
      const saved = new Set((arnsmesuIconManager.enabledCategories || []).map(String));
      const defaultRow = document.createElement("div");
      defaultRow.className = "arnsmesu-icon-category is-default";
      defaultRow.appendChild(categoryButton(text.defaultIcons));
      defaultRow.querySelector("small").textContent = format(text.iconCount, (catalog.default_icons || []).length.toLocaleString());
      defaultRow.querySelector("button").addEventListener("click", function (event) {
        event.preventDefault();
        keepViewport(function () {
          activeCategory = defaultCategory;
          visibleLimit = batchSize;
          staged.clear();
          categorySelect.value = defaultCategory;
          renderGrid();
        });
      });
      categoriesRoot.appendChild(defaultRow);
      Object.keys(catalog.categories).forEach(function (slug) {
        const category = catalog.categories[slug];
        const row = document.createElement("div");
        row.className = "arnsmesu-icon-category";
        row.appendChild(categoryButton(category.label));
        const toggle = document.createElement("label");
        toggle.className = "arnsmesu-switch";
        const toggleInput = document.createElement("input");
        toggleInput.type = "checkbox";
        toggleInput.name = arnsmesuIconManager.optionKey + "[enabled_icon_categories][]";
        toggleInput.value = slug;
        toggleInput.checked = saved.has(slug);
        toggle.appendChild(toggleInput);
        toggle.appendChild(document.createElement("span"));
        row.appendChild(toggle);
        row.querySelector("small").textContent = format(text.iconCount, category.count.toLocaleString());
        row.querySelector("button").addEventListener("click", function (event) {
          event.preventDefault();
          keepViewport(function () {
            activeCategory = slug;
            visibleLimit = batchSize;
            staged.clear();
            categorySelect.value = slug;
            renderGrid();
          });
        });
        row.querySelector("input").addEventListener("change", function (event) {
          const snapshot = captureViewport();
          event.stopPropagation();
          updateCounts();
          restoreViewport(snapshot);
        });
        categoriesRoot.appendChild(row);
        const option = document.createElement("option"); option.value = slug; option.textContent = category.label + " (" + category.count + ")"; categorySelect.appendChild(option);
      });
      updateCounts();
    }
    categorySelect.addEventListener("change", function () {
      keepViewport(function () {
        activeCategory = categorySelect.value;
        visibleLimit = batchSize;
        staged.clear();
        renderGrid();
      });
    });
    search.addEventListener("input", function () {
      const needle = search.value.trim().toLowerCase();
      Array.from(categoriesRoot.children).forEach(function (row) { row.hidden = needle && !row.textContent.toLowerCase().includes(needle); });
      visibleLimit = batchSize;
      staged.clear();
      renderGrid();
    });
    grid.addEventListener("scroll", function () {
      if (scrollScheduled || visibleLimit >= availableIconCount || grid.scrollTop + grid.clientHeight < grid.scrollHeight - 120) return;
      scrollScheduled = true;
      window.requestAnimationFrame(function () {
        scrollScheduled = false;
        visibleLimit += batchSize;
        renderGrid(true);
      });
    });
    addButton.addEventListener("click", function (event) { event.preventDefault(); keepViewport(function () { staged.forEach(function (id) { myIcons.add(id); }); staged.clear(); syncMyInputs(); renderGrid(true); updateCounts(); }); });
    manager.querySelector("[data-arnsmesu-clear-my]").addEventListener("click", function (event) { event.preventDefault(); keepViewport(function () { myIcons.clear(); staged.clear(); syncMyInputs(); renderGrid(true); updateCounts(); }); });

    fetch(arnsmesuIconManager.catalogUrl, { credentials: "same-origin" })
      .then(function (response) {
        if (!response.ok) throw new Error("The icon catalog could not be loaded.");
        return response.json();
      })
      .then(function (data) {
        catalog = data;
        renderCategories();
        activeCategory = defaultCategory;
        categorySelect.value = defaultCategory;
        renderGrid();
        updateCounts();
      })
      .catch(function () {
        categoriesRoot.textContent = text.catalogFailed;
      });
  }
});
