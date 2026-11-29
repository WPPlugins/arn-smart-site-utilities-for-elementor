/*
 * Setup wizard (VDX-F-008): ARN Utilities → Setup. The steps work without this
 * script; it adds the profile summary of the site type step, the plugin buttons
 * (admin-ajax), the Media Library for the logo and the site icon, the Apply
 * progress (one admin-ajax request per step, a step tried again) and the undo window.
 */
(function () {
  "use strict";

  const settings = window.arnsmesuSetup || { ajaxUrl: "", i18n: {} };
  const i18n = settings.i18n || {};

  // Waits before a step is tried again by itself (milliseconds): two more tries at most.
  const RETRY_WAITS = [3000, 8000];

  // One admin-ajax request of the wizard; resolves with the "data" of a success answer.
  // A failure rejects with the server's message, or the translated general one (network errors included);
  // "passing" marks a failure that may not happen again: no answer, an answer that is not JSON (a time
  // limit or a fatal error of the server) or a gateway error (502, 503, 504).
  function request(body) {
    return fetch(settings.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      body: body
    }).then(function (response) {
      const gateway = response.status >= 502 && response.status <= 504;
      return response.json().then(function (answer) {
        return { answer: answer, passing: gateway };
      }, function () {
        return { answer: { success: false, data: {} }, passing: true };
      });
    }, function () {
      return { answer: { success: false, data: {} }, passing: true };
    }).then(function (result) {
      const answer = result.answer;
      if (!answer || !answer.success) {
        const error = new Error(answer && answer.data && answer.data.message ? answer.data.message : i18n.failed);
        error.data = answer && answer.data ? answer.data : {};
        error.passing = result.passing;
        throw error;
      }
      return answer.data || {};
    });
  }

  // A status mark with its words for screen readers ("✓" + "Done").
  function mark(element, symbol, words) {
    const hidden = document.createElement("span");
    hidden.className = "screen-reader-text";
    hidden.textContent = words;
    element.textContent = symbol;
    element.appendChild(hidden);
  }

  // Site type: the summary row follows the chosen level and the sub-option of its card,
  // with what they bring (the level's "data-includes": sub-option => text, "" its own choice).
  const summaryTitle = document.querySelector("[data-arnsmesu-setup-summary-title]");
  const summaryText = document.querySelector("[data-arnsmesu-setup-summary]");
  const summaryIncludes = document.querySelector("[data-arnsmesu-setup-includes]");
  function showSummary() {
    const level = document.querySelector(".arnsmesu-setup__level input[type=radio]:checked");
    if (!level) return;
    const card = level.closest(".arnsmesu-setup__card");
    const variant = card ? card.querySelector(".arnsmesu-setup__variant input[type=radio]:checked") : null;
    const variantTitle = variant ? variant.getAttribute("data-title") || "" : "";
    summaryTitle.textContent = (level.getAttribute("data-title") || "") + (variantTitle ? " · " + variantTitle : "");
    summaryText.textContent = level.getAttribute("data-summary") || "";
    if (summaryIncludes) {
      let includes = {};
      try {
        includes = JSON.parse(level.getAttribute("data-includes") || "{}") || {};
      } catch (error) {
        includes = {};
      }
      summaryIncludes.textContent = includes[variant ? variant.value : ""] || "";
    }
  }
  if (summaryTitle && summaryText) {
    document.querySelectorAll(".arnsmesu-setup__level input[type=radio], .arnsmesu-setup__variant input[type=radio]").forEach(function (radio) {
      radio.addEventListener("change", showSummary);
    });
  }

  // Plugins: install and activate without leaving the step.
  const continueButton = document.querySelector("[data-arnsmesu-setup-continue]");
  document.querySelectorAll("form[data-arnsmesu-setup-plugin]").forEach(function (form) {
    form.addEventListener("submit", function (event) {
      event.preventDefault();
      const button = document.querySelector("button[form='" + form.id + "']");
      const row = button ? button.closest(".arnsmesu-setup__row") : null;
      if (!button || button.disabled || !row) return;
      const label = button.textContent;
      const oldNote = row.querySelector(".arnsmesu-setup__status.is-error");
      button.disabled = true;
      button.textContent = i18n.working;
      request(new FormData(form)).then(function (data) {
        const status = document.createElement("span");
        status.className = "arnsmesu-setup__status is-ok";
        status.setAttribute("tabindex", "-1");
        status.textContent = i18n.active;
        if (oldNote) oldNote.remove();
        button.replaceWith(status);
        if (continueButton && data.ready) {
          continueButton.disabled = false;
          continueButton.focus();
        } else {
          status.focus();
        }
      }).catch(function (error) {
        button.disabled = false;
        button.textContent = label;
        let note = oldNote;
        if (!note) {
          note = document.createElement("span");
          note.className = "arnsmesu-setup__status is-error";
          note.setAttribute("role", "alert");
          row.querySelector("div").appendChild(note);
        }
        note.textContent = error.message;
      });
    });
  });

  // Company: the logo from the Media Library (its address goes into the field).
  const logo = document.querySelector("[data-arnsmesu-setup-logo]");
  if (logo && window.wp && window.wp.media) {
    const choose = logo.querySelector("[data-arnsmesu-setup-logo-choose]");
    const field = logo.querySelector("[data-arnsmesu-setup-logo-url]");
    const image = logo.querySelector("[data-arnsmesu-setup-logo-image]");
    let frame = null;
    choose.hidden = false;
    choose.addEventListener("click", function () {
      if (!frame) {
        frame = window.wp.media({
          title: i18n.logoTitle,
          button: { text: i18n.logoUse },
          library: { type: "image" },
          multiple: false
        });
        frame.on("select", function () {
          const attachment = frame.state().get("selection").first().toJSON();
          field.value = attachment.url || "";
          image.src = field.value;
          image.hidden = field.value === "";
        });
      }
      frame.open();
    });
    field.addEventListener("change", function () {
      image.src = field.value;
      image.hidden = field.value === "";
    });
  }

  // Company: the site icon from the Media Library (its attachment ID goes into the hidden field).
  const icon = document.querySelector("[data-arnsmesu-setup-icon]");
  if (icon && window.wp && window.wp.media) {
    const chooseIcon = icon.querySelector("[data-arnsmesu-setup-icon-choose]");
    const iconId = icon.querySelector("[data-arnsmesu-setup-icon-id]");
    const iconImage = icon.querySelector("[data-arnsmesu-setup-icon-image]");
    let iconFrame = null;
    chooseIcon.hidden = false;
    chooseIcon.addEventListener("click", function () {
      if (!iconFrame) {
        iconFrame = window.wp.media({
          title: i18n.iconTitle,
          button: { text: i18n.iconUse },
          library: { type: "image" },
          multiple: false
        });
        iconFrame.on("select", function () {
          const attachment = iconFrame.state().get("selection").first().toJSON();
          const sizes = attachment.sizes || {};
          iconId.value = attachment.id ? String(attachment.id) : "";
          iconImage.src = sizes.thumbnail ? sizes.thumbnail.url : attachment.url || "";
          iconImage.hidden = iconId.value === "";
        });
      }
      iconFrame.open();
    });
  }

  // Undo: the window instead of the undo screen; the form is sent once. Once an apply ran on
  // this page the window's lines are out of date: the links then open the undo screen.
  const undoDialog = document.getElementById("arnsmesu-setup-undo");
  let undoStale = false;
  document.querySelectorAll("[data-arnsmesu-setup-undo]").forEach(function (link) {
    link.addEventListener("click", function (event) {
      if (undoStale || !undoDialog || typeof undoDialog.showModal !== "function") return;
      event.preventDefault();
      undoDialog.showModal();
    });
  });
  if (undoDialog) {
    undoDialog.querySelectorAll("[data-arnsmesu-setup-close]").forEach(function (button) {
      button.addEventListener("click", function () {
        undoDialog.close();
      });
    });
  }
  const undoForm = document.querySelector("form[data-arnsmesu-setup-undo-form]");
  if (undoForm) {
    // A finished setup offers its settings and its content on their own: Undo needs one of them ticked.
    const undoParts = document.querySelectorAll("input[type=checkbox][form='" + undoForm.id + "']");
    undoParts.forEach(function (box) {
      box.addEventListener("change", function () {
        const none = !Array.prototype.some.call(undoParts, function (part) {
          return part.checked;
        });
        document.querySelectorAll("button[form='" + undoForm.id + "']").forEach(function (button) {
          button.disabled = none;
        });
      });
    });
    undoForm.addEventListener("submit", function (event) {
      if (undoForm.getAttribute("data-sent")) {
        event.preventDefault();
        return;
      }
      undoForm.setAttribute("data-sent", "1");
      document.querySelectorAll("button[form='" + undoForm.id + "']").forEach(function (button) {
        button.disabled = true;
      });
    });
  }

  // Apply: save the choices, then one request per step; each step is marked in the list
  // with its notes. Notes keep the list on screen; otherwise the done screen opens.
  const applyForm = document.querySelector("form[data-arnsmesu-setup-apply]");
  if (!applyForm) return;
  const runList = applyForm.querySelector("[data-arnsmesu-setup-run]");
  const errorBox = applyForm.querySelector("[data-arnsmesu-setup-error]");
  const errorText = applyForm.querySelector("[data-arnsmesu-setup-error-text]");
  const errorUndo = applyForm.querySelector("[data-arnsmesu-setup-error-undo]");
  const retryButton = applyForm.querySelector("[data-arnsmesu-setup-retry]");
  const finishedBox = applyForm.querySelector("[data-arnsmesu-setup-finished]");
  const doneLink = applyForm.querySelector("[data-arnsmesu-setup-done]");
  const applyButton = applyForm.querySelector("[data-arnsmesu-setup-apply-button]");
  const nonce = applyForm.querySelector("input[name=_wpnonce]").value;
  const applyLabel = applyButton.textContent;
  let running = false;
  // The step that stopped, run again by "Try this step again".
  let resume = null;

  function leaveGuard(event) {
    event.preventDefault();
    event.returnValue = i18n.leave;
    return i18n.leave;
  }

  // While the steps run, the links and boxes of the wizard wait.
  function hold(on) {
    running = on;
    applyForm.querySelectorAll("input[type=checkbox]").forEach(function (box) {
      box.disabled = on;
    });
    if (on) {
      window.addEventListener("beforeunload", leaveGuard);
    } else {
      window.removeEventListener("beforeunload", leaveGuard);
    }
  }
  document.addEventListener("click", function (event) {
    const link = event.target.closest ? event.target.closest(".arnsmesu-setup a") : null;
    if (running && link) event.preventDefault();
  });

  function stepBody(id) {
    const body = new FormData();
    body.append("action", "arnsmesu_setup_apply");
    body.append("_wpnonce", nonce);
    body.append("run", id);
    return body;
  }

  function addRow(step) {
    const item = document.createElement("li");
    const text = document.createElement("span");
    const status = document.createElement("span");
    text.textContent = step.label;
    status.className = "arnsmesu-setup__status";
    item.appendChild(text);
    item.appendChild(status);
    runList.appendChild(item);
    return { item: item, text: text, status: status };
  }

  // A step stopped: its row is marked, the message shows with "Try this step again" (again), when a
  // step stopped, and "Undo what was applied"; Apply opens again.
  function stop(row, error, again) {
    if (row) {
      row.item.className = "is-failed";
      row.status.className = "arnsmesu-setup__status is-error";
      mark(row.status, "✕", i18n.stepFailed);
    }
    errorText.textContent = error.message + " " + i18n.stopped;
    errorUndo.hidden = !(error.data && error.data.undo);
    resume = again || null;
    retryButton.hidden = !resume;
    errorBox.hidden = false;
    hold(false);
    applyButton.disabled = false;
    applyButton.textContent = applyLabel;
  }

  retryButton.addEventListener("click", function () {
    if (!resume || running) return;
    const again = resume;
    resume = null;
    retryButton.hidden = true;
    errorBox.hidden = true;
    applyButton.disabled = true;
    applyButton.textContent = i18n.applying;
    hold(true);
    again();
  });

  function finish(done, notes) {
    hold(false);
    if (!notes) {
      window.location.assign(done);
      return;
    }
    finishedBox.hidden = false;
    applyButton.hidden = true;
    doneLink.hidden = false;
    doneLink.focus();
  }

  // One step after another. A step that stopped for its time budget (the server's "retry") or with no
  // usable answer ("passing") runs again by itself after a wait (RETRY_WAITS); after that, or for any
  // other error, the list stops at it and "Try this step again" runs it again.
  function runSteps(steps, index, done, notes, tries) {
    if (index >= steps.length) {
      finish(done, notes);
      return;
    }
    const row = steps[index].row;
    const tried = tries || 0;
    row.item.className = "is-running";
    if (!tried) {
      row.status.className = "arnsmesu-setup__status";
      row.status.textContent = i18n.working;
    }
    request(stepBody(steps[index].id)).then(function (data) {
      row.item.className = "is-done";
      row.status.className = "arnsmesu-setup__status is-ok";
      mark(row.status, "✓", i18n.stepDone);
      (data.notes || []).forEach(function (note) {
        const small = document.createElement("small");
        small.textContent = note;
        row.text.appendChild(small);
      });
      runSteps(steps, index + 1, done, notes + (data.notes || []).length, 0);
    }).catch(function (error) {
      if ((error.passing || (error.data && error.data.retry)) && tried < RETRY_WAITS.length) {
        // "Trying again (1 of 2)…" until the step runs again.
        row.status.textContent = String(i18n.retrying).replace("%1$d", String(tried + 1)).replace("%2$d", String(RETRY_WAITS.length));
        window.setTimeout(function () {
          runSteps(steps, index, done, notes, tried + 1);
        }, RETRY_WAITS[tried]);
        return;
      }
      stop(row, error, function () {
        runSteps(steps, index, done, notes, 0);
      });
    });
  }

  applyForm.addEventListener("submit", function (event) {
    event.preventDefault();
    if (applyButton.disabled || running) return;
    if (applyForm.hasAttribute("data-arnsmesu-setup-replaces") && !window.confirm(i18n.replaceUndo)) return;
    applyButton.disabled = true;
    applyButton.textContent = i18n.applying;
    errorBox.hidden = true;
    resume = null;
    runList.textContent = "";
    // The form's own fields first (the sample pages choice), then hold the screen.
    const body = new FormData(applyForm);
    hold(true);
    undoStale = true;
    request(body).then(function (data) {
      const steps = (data.steps || []).map(function (step) {
        return { id: step.id, row: addRow(step) };
      });
      runList.hidden = false;
      runSteps(steps, 0, data.done, 0, 0);
    }).catch(function (error) {
      stop(null, error);
    });
  });
})();
