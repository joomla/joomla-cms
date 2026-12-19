/**
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
import { JoomlaEditor } from 'editor-api';
import JoomlaDialog from 'joomla.dialog';
import DraftRuntime from './src/drafts.es6.js';
import {
  capture, changedFields, editorContents, fieldOf, formEditors, inEditor, matchesFields, replaceFields, watch,
} from './src/form-state.es6.js';
import { compareValues, fieldLabels, restoreForm } from './src/draft-compare.es6.js';
import {
  errorMessage, fromTemplate, messageArea, openDrafts,
} from './src/draft-dialog.es6.js';

/** Session storage key of the draft that a page hands to the form it submits to. */
const HANDOVER = 'plg_system_autosave.handover';

/**
 * The time, in milliseconds, between two reads of the editors while none of them has the focus. An editor changes
 * without the focus only through a script, e.g. an editor button that inserts an image.
 */
const EDITORS_IDLE = 10000;

/**
 * The editors are read at most one part of this many of the time. Reading an editor serializes its whole content,
 * which takes long for a long text, e.g. 126 ms for 100 kB in TinyMCE, so such an editor is read less often.
 */
const EDITORS_SHARE = 20;

/**
 * Hand a draft to the next form: the draft restored by the reload task of the form, or the draft of a form
 * that is saved. When the save fails, Joomla shows the form again with its values, and that form continues the draft.
 * The next form opens with the changed fields of the draft, so it also gets their names: it changes them too.
 *
 * @param {Object}   configuration       The form configuration.
 * @param {Object}   handover
 * @param {string}   handover.draftId    The draft.
 * @param {boolean}  handover.restored   Whether the draft is restored, rather than saved.
 * @param {number}   handover.revision   The revision of the restored draft that was read, or null.
 * @param {string[]} handover.changed    The names of the fields that the next form shows changed.
 * @param {string}   [handover.previous] The draft of the form that restores, whose changes the next form shows too.
 * @param {Object}   handover.restoredFrom  The drafts that the forms restored, with the revision that was read,
 *                                          which are kept until the form is saved.
 */
const handOver = (configuration, handover) => {
  try {
    globalThis.sessionStorage.setItem(HANDOVER, JSON.stringify({ context: configuration.context, ...handover }));
  } catch (error) {
    // Without session storage the draft stays available until it is saved, discarded or expires.
  }
};

/**
 * Take the draft that the previous page handed to this form, if any.
 *
 * @param {Object} configuration  The form configuration.
 *
 * @returns {Object|null} The handover, as handOver() stores it.
 */
const takeOver = (configuration) => {
  try {
    const value = JSON.parse(globalThis.sessionStorage.getItem(HANDOVER));
    globalThis.sessionStorage.removeItem(HANDOVER);
    const valid = value?.context === configuration.context && typeof value.draftId === 'string'
      && Array.isArray(value.changed) && value.changed.every((name) => typeof name === 'string')
      && ['string', 'undefined'].includes(typeof value.previous)
      && Object.values(value.restoredFrom ?? {}).every((revision) => Number.isInteger(revision));
    return valid ? value : null;
  } catch (error) {
    return null;
  }
};

/**
 * Autosave the changes of an edit form and offer its drafts for comparison, restore or discard.
 *
 * @param {HTMLFormElement} form           The edit form.
 * @param {Object}          configuration  The form configuration.
 */
const mountDraftForm = (form, configuration) => {
  const editors = JoomlaEditor;
  const ui = form.ownerDocument.getElementById(configuration.controlsId);
  if (!ui?.matches('[data-draft-ui]')) return;
  const disposers = [];
  let destroyed = false;
  let problem = null;
  let recovery = null;
  let recover = () => {};
  // Whether the drafts of other tabs or visits could not be detected yet.
  let undetected = false;

  /**
   * Report a state that needs attention once, as Joomla reports a problem: a warning in the system message area,
   * which is an alert that screen readers announce. Autosave shows nothing while it works, so that it does not
   * distract from the form, and so that nobody takes an autosave for a Save. A problem that is over, e.g. once the
   * server can be reached again, is no longer reported.
   */
  const report = (state, code) => {
    // An autosave or a detection that runs does not end a problem; its result does.
    if (['detecting', 'dirty', 'preserving'].includes(state)) return;
    const key = ['offline', 'conflict', 'unavailable'].includes(state) && code !== 'disposed_form' ? `${state} ${code}` : null;
    if (problem?.key === key) return;
    if (problem?.alert?.isConnected) problem.alert.close();
    problem = null;
    if (!key) return;
    let text = errorMessage(code, 'UNAVAILABLE');
    if (state === 'offline') text = Joomla.Text._('PLG_SYSTEM_AUTOSAVE_DRAFT_ERROR_OFFLINE');
    if (state === 'conflict') text = errorMessage('base_revision_conflict');
    const area = messageArea(ui);
    Joomla.renderMessages({ warning: [text] }, area, true);
    problem = { key, alert: area.lastElementChild };
  };

  const render = ({ state, code }) => {
    report(state, code);
    // A server that cannot be reached is tried again after the interval, and no more often.
    clearTimeout(recovery);
    if (state === 'offline') recovery = setTimeout(() => recover(), configuration.interval);
    // An autosave that reached the server also detects the drafts that could not be detected before, and the
    // offered drafts again when it removed drafts, e.g. the oldest drafts above the limit.
    else if (state === 'preserved' && (undetected || runtime.pruned)) recover();
  };

  if (!configuration.available) {
    render({ state: 'unavailable', code: configuration.errorCode });
    return;
  }

  const listen = (target, event, callback, options) => {
    target.addEventListener(event, callback, options);
    disposers.push(() => target.removeEventListener(event, callback, options));
  };

  // The form shows the values of a draft that the previous page handed to it: a restored draft, which the reload
  // task of the form shows, or the draft of the previous page, e.g. of a save that failed. The handed draft is removed
  // once this form keeps the values.
  const handed = takeOver(configuration);
  const source = configuration.unsaved ? handed?.draftId ?? null : null;
  // This form continues the work of that draft, so its values are unsaved. The edit form keeps showing the
  // session data until it is saved or closed, also when the page is reloaded; the work done since is then in the
  // draft of the previous page, which the form offers like any other draft. Without such work, that draft has the
  // values that the form shows, so it is not offered.
  const continued = source !== null;
  // The fields that the previous page changed: this form shows them changed, so its draft keeps them.
  const inherited = continued ? handed.changed : [];
  // The drafts restored into this form, with the revision that was read. They are kept until the form is saved, which
  // discards them, so that a Cancel offers them again.
  const restoredFrom = { ...(continued ? handed.restoredFrom : {}) };
  if (continued && handed.restored) restoredFrom[source] = handed.revision;
  // The fields that the draft never stores are not read, so a change of them alone is not autosaved or compared.
  const excluded = matchesFields(configuration.excluded || []);
  const field = fieldOf(configuration.subforms || []);
  // The content of the editors as last read: the values of the other fields are read each time.
  let contents = new Map();
  let editorsRead = 0;
  let editorsCost = 0;
  const readEditors = () => {
    const start = globalThis.performance.now();
    contents = editorContents(form, editors);
    editorsCost = globalThis.performance.now() - start;
    editorsRead = Date.now();
  };
  const read = (editorsChanged = true) => {
    if (editorsChanged) readEditors();
    return capture(form, editors, excluded, contents);
  };
  // The form as rendered.
  let initial = read();
  let last = JSON.stringify(initial);
  /**
   * Get the changes of the form: the fields that differ from how the form opened, and the fields that the previous
   * page changed, in the order of the form, with their values. A restore puts only these fields into a form.
   *
   * @param {Array<Array<string>>} values  The values of the form.
   *
   * @returns {{changed: string[], payload: Array<Array<string>>}}
   */
  const changes = (values) => {
    settleEditors();
    settleFields(values);
    const names = new Set([...inherited, ...changedFields(initial, values, field)]);
    const order = [...values, ...initial].map(([name]) => field(name));
    const changed = [...new Set([...order, ...inherited])].filter((name) => names.has(name));
    const isChanged = matchesFields(changed);
    return { changed, payload: values.filter(([name]) => isChanged(name)) };
  };
  const runtime = new DraftRuntime({
    configuration,
    capture: () => changes(read()),
    shown: read,
    onState: render,
  });

  /**
   * Editors rewrite their content when they start, e.g. an empty editor reports nothing where its textarea
   * held whitespace. The content an editor first reports is the content the form opened with, unless the
   * user already works in that editor.
   */
  const started = new Set();
  const settleEditors = () => {
    const active = editors?.getActive?.()?.getId?.();
    contents.forEach((content, name) => {
      if (started.has(name)) return;
      started.add(name);
      if (form.elements.namedItem(name)?.id === active) return;
      initial = initial.map(([field, value]) => [field, field === name ? content : value]);
    });
  };
  /**
   * The names of the fields that the user changed. A control reports a change by the user with input and change
   * events, e.g. a checkbox or a list, and a subform with subform-row-add for the row it adds. A field can also be
   * changed through a control of its own without a name, e.g. the search input of a fancy select, which adds a term
   * that is typed without a change event. So the names in the control group of the field count, as Joomla renders a
   * field. These listeners run first, before the form is checked.
   */
  const touched = new Set();
  const touch = (element) => {
    const group = element.closest?.('.control-group');
    (group ? [element, ...group.querySelectorAll('[name]')] : [element]).forEach(({ name }) => name && touched.add(name));
  };
  listen(form, 'input', ({ target }) => touch(target), true);
  listen(form, 'change', ({ target }) => touch(target), true);
  listen(form, 'subform-row-add', ({ detail }) => {
    detail?.row?.querySelectorAll('[name]').forEach((element) => touched.add(element.name));
  }, true);
  /**
   * Add the fields that a script added after the page loaded to the values the form opened with, e.g. the ordering of a
   * module, which is loaded from the server. A field that the user adds a value to, e.g. a checkbox, is an edit.
   *
   * @param {Array<Array<string>>} values  The values of the form.
   */
  const settleFields = (values) => {
    // Once the form has changed, an added field can be the result of that change.
    if (continued || runtime.revision > 0) return;
    const known = new Set(initial.map(([name]) => name));
    const edited = changedFields(initial, values.filter(([name]) => known.has(name) || touched.has(name)), field);
    const added = changedFields(initial, values, field).filter((name) => !edited.includes(name));
    if (added.length) initial = replaceFields(initial, values, added);
  };
  /**
   * Check the form for changes.
   *
   * @param {boolean} editorsChanged  Whether the editors can have changed since they were last read. Typing in
   *                                  another field changes none.
   */
  const check = (editorsChanged = true) => {
    if (destroyed) return;
    if (editorsChanged) readEditors();
    settleEditors();
    const values = read(false);
    const key = JSON.stringify(values);
    if (key === last) return;
    last = key;
    settleFields(values);
    // Values that are back to how the form opened, before anything was kept, need no autosave.
    if (!continued && !runtime.mayHaveDraft && !runtime.pending && !changedFields(initial, values, field).length) return;
    runtime.changed();
  };
  // An event of a form control is checked at once; it reads the editors when it comes from one, e.g. typing in
  // CodeMirror. The editors in an iframe report no events, so the timer reads them: while one of them has the focus,
  // and while none has, every EDITORS_IDLE, both as EDITORS_SHARE allows. A hidden page is checked when it is hidden.
  const changedBy = (event) => inEditor(form, editors, event?.target);
  disposers.push(watch(form, (event) => {
    if (event) {
      check(changedBy(event));
      return;
    }
    if (form.ownerDocument.visibilityState !== 'visible') return;
    const focused = inEditor(form, editors, form.ownerDocument.activeElement);
    if (Date.now() - editorsRead >= Math.max(focused ? 0 : EDITORS_IDLE, editorsCost * EDITORS_SHARE)) check();
  }));

  // A choice in a list, a checkbox or a switch, a text field that is left, or the editor that is left finishes
  // a change, so it is autosaved soon, without waiting for a pause in typing.
  const finished = (event) => {
    check(changedBy(event));
    runtime.finished();
  };
  listen(form, 'change', finished);
  listen(form, 'focusout', finished);
  // A subform adds, removes and moves its rows without an input or change event, e.g. with its buttons, and reports
  // a row that it removes before it removes it, so the form is checked after.
  ['subform-row-add', 'subform-row-remove', 'subform-order-changed'].forEach((type) => {
    listen(form, type, (event) => setTimeout(() => finished(event), 0));
  });

  // A hidden page can be frozen or closed without notice, so its changes are autosaved at once.
  listen(form.ownerDocument, 'visibilitychange', () => {
    if (form.ownerDocument.visibilityState === 'hidden') {
      check();
      runtime.hide();
    } else {
      runtime.show();
    }
  });

  /**
   * Whether the form shows the content of its editor fields, which the server names. An editor that has started
   * shows its own content, e.g. TinyMCE, whose field holds the content with the indentation of its layout until then.
   * An editor that shows its field, e.g. the editor None or an editor that is toggled off, has no other content.
   */
  const isEditorField = matchesFields(configuration.editors || []);
  const editorsShown = () => Array.from(form.elements)
    .filter((element) => element.name && isEditorField(element.name))
    .every((element) => started.has(element.name)
      || (editors?.get?.(element.id) && element.type !== 'hidden' && element.style.display !== 'none'));
  let showEditors;
  // Detection sends the values that the form shows, so it waits for the editors, as long as they take to start.
  const editorsReady = new Promise((resolve) => { showEditors = resolve; });

  // The editor API announces no start of an editor, so the form looks for its started editors while it opens.
  let editorChecks = 0;
  const awaitEditors = () => {
    if (destroyed) return;
    readEditors();
    settleEditors();
    editorChecks += 1;
    const fields = formEditors(form, editors).map(([element]) => element);
    const waiting = !fields.length || fields.some((element) => !started.has(element.name));
    const shown = editorsShown();
    if (shown || editorChecks >= 50) showEditors();
    if ((waiting || !shown) && editorChecks < 50) setTimeout(awaitEditors, 200);
  };
  // A form without editor fields has no editor to wait for. The checks of the form settle an editor that starts later
  // before they compare the values, so they need no looking for editors here.
  if ((configuration.editors || []).length) {
    awaitEditors();
  } else {
    showEditors();
  }

  // Joomla.submitform produces a submit event. The save closes this draft, which the request names.
  const removeMetadata = () => form.querySelectorAll('[data-draft-metadata]').forEach((element) => element.remove());
  // The task of the submission that leaves the page. Joomla.submitform() keeps the task in the form when a listener
  // cancels the submission, so the task field does not tell whether the form was submitted with it.
  let submitted = null;
  listen(form, 'submit', (event) => {
    removeMetadata();
    const task = form.elements.namedItem('task')?.value || null;
    submitted = event.defaultPrevented ? null : task;
    setTimeout(() => {
      if (event.defaultPrevented && submitted === task) submitted = null;
    }, 0);
    if (event.defaultPrevented || !configuration.saveTasks.includes(task)) return;
    // The save names the draft of this form, which it deletes, and the drafts that this form restored, which it
    // discards as they were read.
    const metadata = (name, value) => {
      const hidden = form.ownerDocument.createElement('input');
      hidden.type = 'hidden';
      hidden.name = name;
      hidden.value = value;
      hidden.setAttribute('data-draft-metadata', '');
      form.append(hidden);
    };
    metadata('autosave[draft_id]', configuration.draftId);
    Object.entries(restoredFrom).forEach(([id, revision]) => metadata(`autosave[restored][${id}]`, revision));
    handOver(configuration, {
      draftId: configuration.draftId, restored: false, revision: null, changed: changes(read()).changed, restoredFrom,
    });
    runtime.submit(true);
    // A submission that a later listener cancels keeps the form open, so autosave continues.
    setTimeout(() => {
      if (!destroyed && event.defaultPrevented) {
        removeMetadata();
        takeOver(configuration);
        runtime.submit(false);
      }
    }, 0);
  }, true);

  // The drafts of this item from other tabs or visits, newest first.
  let candidates = [];
  let alert = null;
  // The alert offers drafts when an item is opened. A form that continues a draft, e.g. a restored draft or the draft of
  // a save that failed, is that work, so it offers none: the user chose this work. The other drafts are kept and
  // offered when the item is opened again.
  let dismissed = continued;
  let dialog = null;
  // The actions of the alert buttons, keyed by data-draft-action.
  const alertActions = {};

  const removeAlert = () => {
    const current = alert;
    alert = null;
    if (current?.isConnected) current.close();
  };

  // A draft is compared and restored as it was listed, by its revision: a draft that changed since is not read.
  const readDraft = async (sourceId, revision) => {
    const result = await runtime.read(sourceId, revision);
    return destroyed ? null : result;
  };

  // A restore puts the changed fields of the draft into the form as it is, so the other fields keep their values,
  // e.g. those that another tab saved since. Restoring asks first only when it replaces edits in this form or newer
  // saved values of the item, and names the fields that it puts back.
  const restore = async (sourceId, revision) => {
    const result = await readDraft(sourceId, revision);
    if (!result) return;
    const values = read();
    // PHP drops the fields of a request above its max_input_vars, the task last, so such a restore would show
    // nothing. It is refused, and the draft stays available.
    const target = restoreForm(form, replaceFields(values, result.payload, result.changed), excluded);
    if (target.elements.length > configuration.inputLimit) {
      throw Object.assign(new Error('Too many fields to restore'), { code: 'input_limit' });
    }
    // Autosave counts changes only after the editors have started, so an untouched form is not an edited one.
    const edited = configuration.unsaved || runtime.revision > 0;
    if ((result.conflict || edited) && !(await JoomlaDialog.confirm(
      Joomla.Text._(result.conflict ? 'PLG_SYSTEM_AUTOSAVE_RESTORE_CONFIRM_CONFLICT' : 'PLG_SYSTEM_AUTOSAVE_RESTORE_CONFIRM')
        .replace('%s', fieldLabels(form, result.changed)),
      Joomla.Text._('PLG_SYSTEM_AUTOSAVE_RESTORE_CONFIRM_TITLE'),
    ))) return;
    if (destroyed) return;
    // The restored form shows the changes of this form and of the draft, and continues the draft of this form when
    // it may hold values. A draft without values is deleted as this page is left.
    const shown = new Set([...changes(values).changed, ...result.changed]);
    handOver(configuration, {
      draftId: sourceId,
      restored: true,
      revision: result.client_revision,
      changed: [...shown],
      previous: runtime.mayHaveDraft ? configuration.draftId : undefined,
      restoredFrom,
    });
    form.ownerDocument.body.append(target);
    Joomla.submitform(configuration.reloadTask, target);
  };

  // A comparison shows the form as a restore would show it: the form with the changed fields of the draft.
  const compare = async (sourceId, revision) => {
    const result = await readDraft(sourceId, revision);
    if (!result) return null;
    const values = read();
    return compareValues(form, values, replaceFields(values, result.payload, result.changed), result.changed, {
      caption: Joomla.Text._('PLG_SYSTEM_AUTOSAVE_COMPARE_TITLE'),
      columns: [Joomla.Text._('PLG_SYSTEM_AUTOSAVE_COMPARE_CURRENT'), Joomla.Text._('PLG_SYSTEM_AUTOSAVE_COMPARE_DRAFT')],
      none: Joomla.Text._('PLG_SYSTEM_AUTOSAVE_COMPARE_NONE'),
    });
  };

  /**
   * Compare two drafts as the Versions comparison compares two versions, the older on the left. Each side is the form
   * as a restore of that draft would show it, so a field that only one draft changed shows its value in the form on
   * the other side.
   *
   * @param {Object} older  The older draft, as listed: draft_id, client_revision and modified_label.
   * @param {Object} newer  The newer draft, as listed.
   *
   * @returns {Promise<HTMLElement|null>}
   */
  const compareDrafts = async (older, newer) => {
    // A failed read names its draft, e.g. one that expired, so the dialog can remove it from the list.
    const readListed = (draft) => readDraft(draft.draft_id, draft.client_revision)
      .catch((error) => { throw Object.assign(error, { draftId: draft.draft_id }); });
    const first = await readListed(older);
    const second = first && await readListed(newer);
    if (!second) return null;
    const values = read();
    const heading = (draft) => Joomla.Text._('PLG_SYSTEM_AUTOSAVE_COMPARE_FROM').replace('%s', draft.modified_label);
    return compareValues(
      form,
      replaceFields(values, first.payload, first.changed),
      replaceFields(values, second.payload, second.changed),
      [...new Set([...first.changed, ...second.changed])],
      {
        caption: Joomla.Text._('PLG_SYSTEM_AUTOSAVE_COMPARE_TITLE_DRAFTS'),
        columns: [heading(older), heading(newer)],
        none: Joomla.Text._('PLG_SYSTEM_AUTOSAVE_COMPARE_NONE_DRAFTS'),
      },
    );
  };

  /**
   * Show the drafts of this item in the system message area. Closing the alert hides it for this page view;
   * the drafts are kept until they are restored, discarded or expire.
   */
  const showAlert = () => {
    if (!candidates.length) {
      removeAlert();
      return;
    }
    if (dismissed) return;
    if (!alert) {
      const element = fromTemplate(ui, 'alert');
      element.addEventListener('joomla.alert.close', () => {
        if (alert === element) {
          dismissed = true;
          alert = null;
        }
      });
      element.addEventListener('click', (event) => {
        const button = event.target.closest('[data-draft-action]');
        if (button && !button.disabled && !destroyed) alertActions[button.dataset.draftAction]?.(button);
      });
      alert = element;
      messageArea(ui).append(element);
    }
    const [latest] = candidates;
    const type = latest.conflict ? 'warning' : 'info';
    const messages = new Set([candidates.length > 1 ? 'several' : 'one']);
    if (latest.conflict) messages.add('conflict');
    // The type icon and its hidden name, as Joomla.renderMessages shows them.
    const name = alert.querySelector('[data-draft-alert-type]');
    alert.setAttribute('type', type);
    alert.querySelector('[data-draft-alert-icon]').className = type;
    name.textContent = name.dataset[type];
    alert.querySelectorAll('[data-draft-alert-message]').forEach((element) => {
      element.hidden = !messages.has(element.dataset.draftAlertMessage);
    });
    alert.querySelectorAll('[data-draft-latest]').forEach((time) => {
      time.dateTime = latest.modified;
      time.textContent = latest.modified_label;
    });
  };

  // One detection runs at a time, so an older result cannot replace a newer one. A detection that is asked for
  // while one runs gets the result of that one.
  let detection = null;
  const refresh = () => {
    detection ??= (async () => {
      await editorsReady;
      if (destroyed) return;
      let result;
      try {
        result = await runtime.candidates();
        undetected = false;
      } catch (error) {
        undetected = true;
        throw error;
      }
      if (destroyed) return;
      // The drafts that this form continues or restored are this work.
      candidates = result.candidates.filter((candidate) => candidate.draft_id !== source
        && !Object.hasOwn(restoredFrom, candidate.draft_id));
      showAlert();
    })().finally(() => {
      detection = null;
    });
    return detection;
  };

  alertActions.review = () => {
    if (dialog || !candidates.length) return;
    // The dialog shows the drafts as they are listed now, also when a later detection lists them again. Its actions
    // compare, restore and discard each draft as the dialog shows it.
    const listed = new Map(candidates.map((candidate) => [candidate.draft_id, candidate]));
    const revision = (id) => listed.get(id).client_revision;
    dialog = openDrafts({
      ui,
      entries: candidates.map((candidate) => ({
        id: candidate.draft_id,
        updated: candidate.modified,
        updatedLabel: candidate.modified_label,
        expires: candidate.expires,
        expiresLabel: candidate.expires_label,
      })),
      actions: {
        compare: (id) => compare(id, revision(id)),
        compareDrafts: (older, newer) => compareDrafts(listed.get(older), listed.get(newer)),
        restore: (id) => restore(id, revision(id)),
        discard: (id) => runtime.discard(id, revision(id)),
        // A draft that changed since it was listed is offered as it is now. Detection reports its own problems.
        refresh: () => refresh().catch(() => {}),
      },
      onChange: (remaining) => {
        candidates = candidates.filter((candidate) => remaining.some((entry) => entry.id === candidate.draft_id));
        showAlert();
      },
      onClose: () => { dialog = null; },
    });
  };

  alertActions['discard-all'] = async (button) => {
    button.disabled = true;
    try {
      if (!(await JoomlaDialog.confirm(
        Joomla.Text._('PLG_SYSTEM_AUTOSAVE_DISCARD_CONFIRM_ALL'),
        Joomla.Text._('PLG_SYSTEM_AUTOSAVE_DISCARD_CONFIRM_TITLE'),
      )) || destroyed) return;
      // The drafts are discarded as they are listed.
      await candidates.reduce(
        (previous, candidate) => previous.then(() => runtime.discard(candidate.draft_id, candidate.client_revision)),
        Promise.resolve(),
      );
      if (destroyed) return;
      candidates = [];
      removeAlert();
      Joomla.renderMessages({ message: [Joomla.Text._('PLG_SYSTEM_AUTOSAVE_DISCARDED')] }, undefined, true);
    } catch (error) {
      if (destroyed || error.name === 'AbortError') return;
      Joomla.renderMessages({ [error.code === 'draft_changed' ? 'warning' : 'error']: [errorMessage(error.code)] }, undefined, true);
      // Show the drafts that are left, as they are now.
      refresh().catch(() => {});
    } finally {
      button.disabled = false;
    }
  };

  // A failed autosave, or the detection of drafts, is tried again without the user: after the interval and when the
  // browser is back online. A failure that the server reported, e.g. an expired session, is not tried again.
  recover = () => {
    if (destroyed) return;
    if (runtime.submitting) {
      if (runtime.state === 'offline') recovery = setTimeout(() => recover(), configuration.interval);
    } else if (runtime.state === 'offline' && runtime.failed) {
      runtime.retry();
    } else if (undetected || (runtime.pruned && candidates.length)) {
      refresh().catch(() => {
        // Detection reports its own problems.
      });
    }
  };
  listen(globalThis.window, 'online', () => recover());

  if (continued) {
    runtime.changed();
  }

  if (source) {
    // Confirm the restore as Joomla confirms a restored version. A failed save shows its own message.
    if (handed.restored) {
      Joomla.renderMessages({ message: [Joomla.Text._('PLG_SYSTEM_AUTOSAVE_RESTORED')] }, undefined, true);
    }
    // Close the draft of the previous page only after its values are preserved in this form's draft, as a save closes
    // it: that page is gone, but an autosave that it sent as it was left can still arrive, and is refused. The previous
    // page of a restore kept its own changes in its own draft, which this form continues too. The restored draft is
    // kept until this form is saved, see restoredFrom.
    runtime.flush()
      .then((preserved) => {
        if (!preserved) return null;
        const previous = handed.restored ? handed.previous : source;
        return previous && previous !== configuration.draftId ? runtime.close(previous) : null;
      })
      .catch(() => {
        // A failed preservation is reported; the restored draft stays available, as does a draft that changed.
      })
      .then(() => (destroyed ? null : refresh()))
      .catch(() => {
        // Detection reports its own problems.
      });
  } else {
    refresh().catch(() => {
      // Detection reports its own problems.
    });
  }

  const dispose = () => {
    if (destroyed) return;
    // Also stops a recovery that is waiting.
    render({ state: 'unavailable', code: 'disposed_form' });
    removeMetadata();
    destroyed = true;
    if (dialog) dialog.close();
    removeAlert();
    runtime.destroy();
    disposers.forEach((stop) => stop());
  };

  // The page is left: closed, reloaded or replaced. The browser hides it only after pagehide, when the form is
  // disposed, so changes that are not autosaved yet are sent now, with a request that outlives the page.
  listen(globalThis.window, 'pagehide', (event) => {
    check();
    const autosaving = runtime.pending || runtime.inFlight;
    // The reload task of the form shows this form again with its values, e.g. after the field type or the category
    // changed, as a failed save does. That form continues the draft of this page.
    const task = submitted;
    const handing = (autosaving || runtime.lastPreserved) && task === configuration.reloadTask;
    if (handing) {
      handOver(configuration, {
        draftId: configuration.draftId, restored: false, revision: null, changed: changes(read()).changed, restoredFrom,
      });
    }
    // Cancel on the form of a new item throws the work of this form away, as FormController::cancel() does with its
    // unsaved values, and the drafts that it restored are offered again. Close on the form of a saved item, which is
    // also how the item is checked in, keeps the work, as leaving the page in any other way does, e.g. closing the
    // browser; a cancel that a script cancels also keeps it. Once the server acknowledged an autosave of this form, its
    // draft holds the changes of the drafts that it restored, as every autosave of this form names their fields, so
    // these are discarded, unless the next page continues this form, e.g. after a save. An autosave that was only sent,
    // or that the server refused, may have stored nothing, so the restored drafts then keep their changes.
    if (task === configuration.cancelTask && configuration.newItem) {
      runtime.abandon();
    } else {
      runtime.leave(handing);
      if (!handing && !configuration.saveTasks.includes(task) && runtime.lastPreserved !== null) {
        Object.entries(restoredFrom).forEach(([id, revision]) => runtime.discard(id, revision).catch(() => {
          // The page is gone; a restored draft that changed since it was read keeps its newer work.
        }));
      }
    }
    if (event.persisted) {
      // A page restored from the browser cache has stopped autosaving, and its access may have expired. Load the
      // form again.
      globalThis.window.addEventListener('pageshow', (restoredPage) => {
        if (restoredPage.persisted) globalThis.window.location.reload();
      }, { once: true });
    }
    dispose();
  });
};

/**
 * Mount autosave on the edit form of the page. Every core edit layout names its form adminForm.
 */
const start = () => {
  const configuration = Joomla.getOptions('plg_system_autosave');
  const form = configuration ? document.querySelector(`form[name="${configuration.formId}"]`) : null;
  if (form) mountDraftForm(form, configuration);
};

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
else start();
