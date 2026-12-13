/**
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

import JoomlaDialog from 'joomla.dialog';

/**
 * Copy the content of a template of the draft controls into the document.
 *
 * @param {HTMLElement} ui    The draft controls.
 * @param {string}      name  The template name, e.g. alert for data-draft-alert-template.
 *
 * @returns {HTMLElement|null}
 */
export const fromTemplate = (ui, name) => {
  const element = ui.querySelector(`template[data-draft-${name}-template]`)?.content.firstElementChild;

  return element ? ui.ownerDocument.importNode(element, true) : null;
};

/**
 * Get the system message area, where Joomla shows its messages, e.g. "Article saved."
 *
 * @param {HTMLElement} ui  The draft controls, used when the template has no message area.
 *
 * @returns {HTMLElement}
 */
export const messageArea = (ui) => ui.ownerDocument.getElementById('system-message-container') || ui;

/**
 * The language keys of the errors that the user can act on, by error code.
 */
const ERRORS = {
  authentication_required: 'AUTH',
  invalid_token: 'AUTH',
  forbidden: 'ACCESS',
  checkout_conflict: 'CHECKOUT',
  base_revision_conflict: 'BASE',
  draft_not_found: 'EXPIRED',
  target_not_found: 'EXPIRED',
  draft_expired: 'EXPIRED',
  draft_retired: 'EXPIRED',
  draft_changed: 'CHANGED',
  payload_too_large: 'SIZE',
  input_limit: 'INPUT',
};

/**
 * Get the message of an error code. Other errors, such as a server that cannot be reached, have the given message.
 *
 * @param {string} code      The error code.
 * @param {string} fallback  The language key suffix of other errors.
 *
 * @returns {string}
 */
export const errorMessage = (code, fallback = 'TRANSPORT') => Joomla.Text._(`PLG_SYSTEM_AUTOSAVE_DRAFT_ERROR_${ERRORS[code] || fallback}`);

/**
 * Show the drafts in a dialog that works like the Versions dialog: a toolbar above a list with checkboxes.
 *
 * As in Versions, the toolbar buttons are enabled once an entry is selected; Restore and Compare
 * need one selected entry, Discard one or more. The date of an entry compares it with the form.
 *
 * @param {Object}        options
 * @param {HTMLElement}   options.ui        The draft controls with the templates.
 * @param {Array<Object>} options.entries   The drafts, newest first: id, updated, updatedLabel, expires
 *                                          and expiresLabel. The labels are dates formatted by Joomla,
 *                                          as in the Versions list.
 * @param {Object}        options.actions   Promises: compare(id) resolves to the comparison to show,
 *                                          restore(id), discard(id), and refresh() that offers the drafts
 *                                          again after one changed.
 * @param {Function}      options.onChange  Called with the remaining drafts when drafts were removed.
 * @param {Function}      options.onClose   Called when the dialog closes.
 *
 * @returns {JoomlaDialog|null}
 */
export function openDrafts({
  ui, entries, actions, onChange = () => {}, onClose = () => {},
}) {
  const template = ui.querySelector('template[data-draft-dialog-template]');
  const rowTemplate = ui.querySelector('template[data-draft-row-template]')?.content.firstElementChild;

  if (!template || !rowTemplate) {
    return null;
  }

  // The dialog copies the content of the template, as for the batch dialog of the lists. A detached element
  // would not do: on destroy, the dialog moves its content back to the parent it had, and it had none.
  const dialog = new JoomlaDialog({
    popupType: 'inline',
    textHeader: Joomla.Text._('PLG_SYSTEM_AUTOSAVE_DIALOG_TITLE'),
    textClose: Joomla.Text._('JCLOSE'),
    popupContent: template,
  });
  let closed = false;

  dialog.addEventListener('joomla-dialog:close', () => {
    closed = true;

    try {
      dialog.destroy();
    } finally {
      // The caller may open the dialog again, whatever happened while it was removed.
      onClose();
    }
  });
  dialog.show();

  const content = dialog.querySelector('[data-draft-dialog]');
  const find = (selector) => content.querySelector(selector);
  const form = find('form[data-draft-list]');
  const listToolbar = find('[data-draft-list-toolbar]');
  const detailToolbar = find('[data-draft-detail-toolbar]');
  const detail = find('[data-draft-detail]');
  const rows = find('[data-draft-rows]');
  const messages = find('[data-draft-dialog-messages]');
  const checkAll = form.elements['checkall-toggle'];
  const { stub } = form.dataset;
  let remaining = [...entries];
  let busy = false;
  let shown = null;

  const checked = () => Array.from(rows.querySelectorAll('[data-draft-select]:checked')).map((box) => box.value);

  // Count the selection in boxchecked, as Joomla.isChecked() does, so the toolbar buttons follow it.
  const sync = () => {
    const total = rows.querySelectorAll('[data-draft-select]').length;
    const count = checked().length;

    form.boxchecked.value = count;
    form.boxchecked.dispatchEvent(new CustomEvent('change', { bubbles: true, cancelable: true }));
    checkAll.checked = count > 0 && count === total;
    checkAll.disabled = total === 0;
  };

  const fill = (selected) => {
    rows.replaceChildren(...remaining.map((entry, index) => {
      const row = ui.ownerDocument.importNode(rowTemplate, true);
      const box = row.querySelector('[data-draft-select]');
      const label = row.querySelector('[data-draft-select-label]');
      const compare = row.querySelector('[data-draft-action="compare"]');

      // The row classes and the checkbox follow HTMLHelper grid.id, with this list's stub and form.
      row.className = `row${index % 2}`;
      box.id = `${stub}${index}`;
      box.value = entry.id;
      box.checked = selected.includes(entry.id);
      label.htmlFor = box.id;
      label.querySelector('span').textContent = `${Joomla.Text._('JSELECT')} ${entry.updatedLabel}`;
      [['[data-draft-updated]', entry.updated, entry.updatedLabel], ['[data-draft-expires]', entry.expires, entry.expiresLabel]]
        .forEach(([selector, value, text]) => {
          const time = row.querySelector(selector);

          time.dateTime = value;
          time.textContent = text;
        });

      compare.dataset.draftId = entry.id;

      return row;
    }));
    sync();

    // Let the list view script handle the new checkboxes, as it does for content added to a page.
    if (rows.isConnected) {
      rows.dispatchEvent(new CustomEvent('joomla:updated', { bubbles: true, cancelable: true }));
    }
  };

  // A message in the dialog is shown as the Versions dialog shows one, in the message container of the dialog.
  const show = (type, text) => {
    Joomla.renderMessages({ [type]: [text] }, messages);
  };

  const notify = (type, key) => {
    const text = key ? Joomla.Text._(key) : '';

    if (text) {
      show(type, text);
    }
  };

  const showList = () => {
    const opener = shown?.opener;

    detail.hidden = true;
    detailToolbar.hidden = true;
    form.hidden = false;
    listToolbar.hidden = false;
    find('[data-draft-detail-body]').replaceChildren();
    shown = null;
    opener?.focus();
  };

  const showDetail = (id, body, opener) => {
    const entry = remaining.find((item) => item.id === id);

    content.querySelectorAll('[data-draft-detail-time]').forEach((time) => {
      time.dateTime = entry.updated;
      time.textContent = entry.updatedLabel;
    });
    find('[data-draft-detail-body]').replaceChildren(body);
    form.hidden = true;
    listToolbar.hidden = true;
    detail.hidden = false;
    detailToolbar.hidden = false;
    shown = { id, opener };
    find('[data-draft-detail-heading]').focus();
  };

  // Drafts that were discarded, or have expired since the list was shown, leave the list.
  const remove = (ids) => {
    remaining = remaining.filter((entry) => !ids.includes(entry.id));
    onChange(remaining);

    if (shown && ids.includes(shown.id)) {
      showList();
    }

    fill(checked().filter((id) => !ids.includes(id)));
  };

  const run = async (button) => {
    const action = button.dataset.draftAction;
    let ids = shown ? [shown.id] : checked();

    if (button.dataset.draftId) {
      ids = [button.dataset.draftId];
    }

    if (action === 'back') {
      showList();

      return;
    }

    Joomla.removeMessages(messages);

    // As in Versions, these actions take one entry.
    if (action !== 'discard' && ids.length !== 1) {
      notify('error', 'PLG_SYSTEM_AUTOSAVE_DIALOG_SELECT_ONE');

      return;
    }

    if (!ids.length) {
      return;
    }

    busy = true;
    content.setAttribute('aria-busy', 'true');

    const gone = [];
    // The entry of the action that runs, e.g. of the discard that failed.
    let current = ids[0];

    try {
      if (action === 'compare') {
        const body = await actions.compare(ids[0]);

        if (body && !closed) {
          showDetail(ids[0], body, button);
        }
      } else if (action === 'restore') {
        await actions.restore(ids[0]);
      } else if (action === 'discard') {
        if (!await JoomlaDialog.confirm(
          Joomla.Text._('PLG_SYSTEM_AUTOSAVE_DISCARD_CONFIRM_SELECTED'),
          Joomla.Text._('PLG_SYSTEM_AUTOSAVE_DISCARD_CONFIRM_TITLE'),
        ) || closed) {
          return;
        }

        await ids.reduce((previous, id) => previous.then(() => {
          current = id;

          return actions.discard(id);
        }).then(() => gone.push(id)), Promise.resolve());

        if (remaining.length > gone.length) {
          notify('message', 'PLG_SYSTEM_AUTOSAVE_DISCARDED');
        } else {
          // Nothing is left to show: close the dialog and confirm on the page, as Joomla confirms a delete.
          dialog.close();
          Joomla.renderMessages({ message: [Joomla.Text._('PLG_SYSTEM_AUTOSAVE_DISCARDED')] }, undefined, true);
        }
      }
    } catch (error) {
      if (error.name !== 'AbortError' && !closed) {
        if (error.code === 'draft_not_found' || error.code === 'draft_expired') {
          gone.push(current);
          notify('warning', 'PLG_SYSTEM_AUTOSAVE_DIALOG_UNAVAILABLE');
        } else if (error.code === 'draft_changed') {
          // The draft was autosaved again since it was listed, e.g. in a form that is still open in another tab: it is
          // offered again on the page, as it is now.
          dialog.close();
          Joomla.renderMessages({ warning: [errorMessage(error.code)] }, undefined, true);
          actions.refresh?.();
        } else {
          show('error', errorMessage(error.code));
        }
      }
    } finally {
      busy = false;
      content.setAttribute('aria-busy', 'false');

      if (gone.length) {
        remove([...new Set(gone)]);
      }
    }
  };

  content.addEventListener('click', (event) => {
    const button = event.target.closest('[data-draft-action]');

    // A toolbar button waiting for a selection is disabled by its toolbar element, as in Versions.
    if (!button || !content.contains(button) || busy || button.closest('joomla-toolbar-button')?.disabled) {
      return;
    }

    run(button);
  });
  // The list is a form only for the list scripts; it is never submitted.
  form.addEventListener('submit', (event) => event.preventDefault());

  // The newest draft of this form is usually the one wanted, so it is selected. The list is on the page
  // now, so its toolbar buttons and the list view script follow the selection.
  fill(remaining.length ? [remaining[0].id] : []);

  return dialog;
}
