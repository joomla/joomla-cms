/**
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
import { isPassword, matchesFields } from './form-state.es6.js';

/**
 * Group name and value pairs by name, keeping the submitted order of the values.
 *
 * @param {Array<Array<string>>} pairs  Name and value pairs.
 *
 * @returns {Map<string, Array<string>>}
 */
const group = (pairs) => {
  const values = new Map();

  pairs.forEach(([name, value]) => {
    if (!values.has(name)) {
      values.set(name, []);
    }

    values.get(name).push(value);
  });

  return values;
};

/**
 * Get the form controls submitting a name.
 *
 * @param {HTMLFormElement} form  The edit form.
 * @param {string}          name  The control name.
 *
 * @returns {Array<HTMLElement>}
 */
const controls = (form, name) => Array.from(form.elements).filter((element) => element.name === name);

/**
 * Get the label of a field as the form shows it. Joomla renders a field label with the ID <field id>-lbl. The
 * marks that the label hides from screen readers, such as the star of a required field, are left out.
 *
 * @param {HTMLFormElement} form  The edit form.
 * @param {string}          name  The control name.
 *
 * @returns {string} The label, or an empty string for a field without a label, such as a hidden field.
 */
const label = (form, name) => {
  const [element] = controls(form, name);
  const ids = [element?.id, element?.closest('fieldset')?.id].filter(Boolean);

  for (let index = 0; index < ids.length; index += 1) {
    const copy = form.ownerDocument.getElementById(`${ids[index]}-lbl`)?.cloneNode(true);
    copy?.querySelectorAll('[aria-hidden="true"]').forEach((mark) => mark.remove());
    const text = copy?.textContent.trim();

    if (text) {
      return text;
    }
  }

  return '';
};

/**
 * Get the label of a changed field as the form shows it. A field that submits its values below its name, e.g. a
 * subform, has the label of the outermost control group of its values, as Joomla renders a field with its label in a
 * control group. A subform without rows is found by its name.
 *
 * @param {HTMLFormElement} form   The edit form.
 * @param {string}          field  The name of the field.
 *
 * @returns {string} The label, or the name of a field without a label.
 */
const fieldLabel = (form, field) => {
  const own = label(form, field);

  if (own) {
    return own;
  }

  const matches = matchesFields([field]);
  const element = Array.from(form.elements).find((control) => control.name && matches(control.name))
    || Array.from(form.querySelectorAll('joomla-field-subform')).find((subform) => subform.getAttribute('name') === field);
  let group = null;

  for (let node = element?.closest('.control-group'); node && form.contains(node); node = node.parentElement?.closest('.control-group')) {
    group = node;
  }

  const copy = group?.querySelector('.control-label')?.cloneNode(true);
  copy?.querySelectorAll('[aria-hidden="true"]').forEach((mark) => mark.remove());

  return copy?.textContent.trim() || field;
};

/**
 * Get the labels of the changed fields, to name them before a restore.
 *
 * @param {HTMLFormElement} form    The edit form.
 * @param {string[]}        fields  The names of the changed fields.
 *
 * @returns {string} The labels, separated by commas.
 */
export function fieldLabels(form, fields) {
  return [...new Set(fields.map((field) => fieldLabel(form, field)))].join(', ');
}

/**
 * Show values as the form does: option text for lists and the label of a choice.
 *
 * @param {HTMLFormElement} form    The edit form.
 * @param {string}          name    The control name.
 * @param {Array<string>}   values  The submitted values.
 *
 * @returns {string}
 */
const display = (form, name, values) => {
  const elements = controls(form, name);
  const select = elements.find((element) => element.tagName === 'SELECT');

  return values.map((value) => {
    if (select) {
      const option = Array.from(select.options).find((item) => item.value === value);

      return option ? option.textContent.trim() : value;
    }

    const choice = elements.find((element) => (element.type === 'radio' || (element.type === 'checkbox' && name.endsWith('[]')))
      && element.value === value);
    const text = choice?.labels?.[0]?.textContent.trim();

    return text || value;
  }).join(', ');
};

/**
 * Highlight the words that differ, as the version comparison does.
 * Added and removed words are also named for screen readers, not shown by colour alone.
 *
 * @param {Document} document  The document.
 * @param {string}   before    The text on the left.
 * @param {string}   after     The text on the right.
 *
 * @returns {DocumentFragment}
 */
const difference = (document, before, after) => {
  const fragment = document.createDocumentFragment();

  globalThis.Diff.diffWords(before, after).forEach((part) => {
    let element = document.createElement('span');

    if (part.added || part.removed) {
      const change = document.createElement('span');

      element = document.createElement(part.added ? 'ins' : 'del');
      element.style.backgroundColor = part.added ? '#a6f3a6' : '#f8cbcb';
      change.className = 'visually-hidden';
      change.textContent = `${Joomla.Text._(part.added ? 'PLG_SYSTEM_AUTOSAVE_COMPARE_ADDED' : 'PLG_SYSTEM_AUTOSAVE_COMPARE_REMOVED')} `;
      element.append(change);
    }

    element.style.borderRadius = '.2rem';
    element.append(document.createTextNode(part.value));
    fragment.append(element);
  });

  return fragment;
};

/**
 * Build a table like the tables of the Versions dialog.
 *
 * @param {Document}            document  The document.
 * @param {string}              caption   The caption.
 * @param {Array<string>}       columns   The column headings.
 * @param {Array<HTMLElement>}  rows      The table rows.
 *
 * @returns {HTMLTableElement}
 */
const table = (document, caption, columns, rows) => {
  const element = document.createElement('table');
  const title = document.createElement('caption');
  const head = document.createElement('thead');
  const headings = document.createElement('tr');
  const body = document.createElement('tbody');

  element.className = 'table';
  title.className = 'visually-hidden';
  title.textContent = caption;
  columns.forEach((heading, index) => {
    const cell = document.createElement('th');

    cell.scope = 'col';
    // As in the Versions comparison, the field names take a quarter of the width.
    if (index === 0) {
      cell.className = 'w-25';
    }
    cell.textContent = heading;
    headings.append(cell);
  });
  head.append(headings);
  body.append(...rows);
  element.append(title, head, body);

  return element;
};

/**
 * Build a table row with a field heading and text cells.
 *
 * @param {Document}                       document  The document.
 * @param {string}                         heading   The field label.
 * @param {Array<string|DocumentFragment>} cells     The cell contents.
 *
 * @returns {HTMLTableRowElement}
 */
const row = (document, heading, cells) => {
  const element = document.createElement('tr');
  const field = document.createElement('th');

  field.scope = 'row';
  field.textContent = heading;
  element.append(field);
  cells.forEach((content) => {
    const cell = document.createElement('td');

    cell.append(content);
    element.append(cell);
  });

  return element;
};

/**
 * Show a message instead of an empty table.
 *
 * @param {Document} document  The document.
 * @param {string}   text      The message.
 *
 * @returns {HTMLParagraphElement}
 */
const message = (document, text) => {
  const element = document.createElement('p');

  element.textContent = text;

  return element;
};

/**
 * Show where two sets of form values differ in some fields, as the Versions comparison shows two versions: the form
 * and the form as a restore of a draft shows it, or the form as each of two drafts would restore it. A restore puts
 * only the changed fields of a draft into the form, so the other fields are the same on both sides and not shown.
 *
 * @param {HTMLFormElement}      form          The edit form.
 * @param {Array<Array<string>>} before        The values on the left, e.g. of the form.
 * @param {Array<Array<string>>} after         The values on the right.
 * @param {string[]}             fields        The names of the fields to compare, e.g. the changed fields of a draft.
 * @param {Object}               texts
 * @param {string}               texts.caption  The caption of the table.
 * @param {string[]}             texts.columns  The headings of the two value columns.
 * @param {string}               texts.none     The message when the fields do not differ.
 *
 * @returns {HTMLElement}
 */
export function compareValues(form, before, after, fields, { caption, columns, none }) {
  const document = form.ownerDocument;
  const changed = matchesFields(fields);
  const beforeValues = group(before.filter(([name]) => changed(name)));
  const afterValues = group(after.filter(([name]) => changed(name)));
  const names = [...new Set([...afterValues.keys(), ...beforeValues.keys()])];
  const rows = [];
  const shown = [];

  names.forEach((name) => {
    const beforeValue = beforeValues.get(name) || [];
    const afterValue = afterValues.get(name) || [];

    // The submitted values decide whether a field changed; the form shows them as it does, e.g. option text. Two
    // values that show the same, e.g. two options with the same text, are shown as they are submitted.
    if (JSON.stringify(beforeValue) === JSON.stringify(afterValue)) {
      return;
    }

    let left = display(form, name, beforeValue);
    let right = display(form, name, afterValue);

    if (left === right) {
      left = beforeValue.join(', ');
      right = afterValue.join(', ');
    }

    shown.push(name);
    rows.push(row(document, label(form, name) || name, [left, right, difference(document, left, right)]));
  });

  // A field whose values differ only in their order, e.g. a subform whose rows were moved, has the same values under
  // each name, so it is shown as a whole: its values in the order of the form. A subform also submits its own name
  // without a value, so that it is saved empty without rows, which shows nothing.
  fields.forEach((field) => {
    const matches = matchesFields([field]);
    const ordered = (pairs) => pairs.filter(([name, value]) => matches(name) && !(name === field && value === ''))
      .map(([, value]) => value).join(', ');
    const left = ordered(before);
    const right = ordered(after);

    if (left !== right && !shown.some((name) => matches(name))) {
      rows.push(row(document, fieldLabel(form, field), [left, right, difference(document, left, right)]));
    }
  });

  if (!rows.length) {
    return message(document, none);
  }

  return table(document, caption, [
    Joomla.Text._('PLG_SYSTEM_AUTOSAVE_COMPARE_FIELD'),
    ...columns,
    Joomla.Text._('PLG_SYSTEM_AUTOSAVE_COMPARE_CHANGES'),
  ], rows);
}

/**
 * Build the form that submits values to the reload task of the edit form, which shows them without saving: the
 * values of the form, with the changed fields of a draft.
 *
 * The control fields of the edit form are kept, such as the form token and the return URL. The values that a draft
 * never stores are kept as the form shows them: passwords, e.g. a saved API key, which a save would otherwise clear,
 * and the excluded fields, e.g. the counters of a banner, which the reload task would otherwise show empty. Such a
 * value in a subform row that the values do not have is left out with its row. The task field comes last, as
 * Joomla.submitform() sets it.
 *
 * @param {HTMLFormElement}      form      The edit form.
 * @param {Array<Array<string>>} pairs     The values to show.
 * @param {Function}             excluded  Whether a submitted name is excluded, as matchesFields() returns it.
 *
 * @returns {HTMLFormElement} The form, not yet in the document.
 */
export function restoreForm(form, pairs, excluded = () => false) {
  const document = form.ownerDocument;
  const target = document.createElement('form');
  const add = (name, value) => {
    const input = document.createElement('input');

    input.type = 'hidden';
    input.name = name;
    input.value = value;
    target.append(input);
  };

  target.method = 'post';
  target.action = form.action;
  target.hidden = true;

  Array.from(form.elements).forEach((element) => {
    if (element.type !== 'hidden' || element.disabled || !element.name || element.name === 'task'
      || element.name.startsWith('jform[') || element.name.startsWith('autosave[')) {
      return;
    }

    add(element.name, element.value);
  });

  pairs.forEach(([name, value]) => add(name, value));

  // The form submits these values as the browser does: the selected options and checked choices, no disabled
  // controls and no files.
  new FormData(form).forEach((value, name) => {
    if (typeof value !== 'string' || !name.startsWith('jform[')) return;
    const element = Array.from(form.elements).find((control) => control.name === name);
    if (!excluded(name) && !(element && isPassword(element))) return;
    const row = element?.closest('.subform-repeatable-group[data-group]');
    const key = row ? `[${row.dataset.group}]` : '';
    const at = key ? name.indexOf(key) : -1;
    if (at !== -1 && !pairs.some(([pair]) => pair.startsWith(name.slice(0, at + key.length)))) return;
    add(name, value);
  });

  add('task', '');

  return target;
}
