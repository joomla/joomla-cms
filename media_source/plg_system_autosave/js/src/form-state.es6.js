/**
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * The editors that show the content of their field.
 *
 * @type {WeakSet<Object>}
 */
const loaded = new WeakSet();

/**
 * Get the editors of a form with their fields, through JoomlaEditor.get() of the Joomla editor API. Any editor
 * that registers with the API under the ID of its form field is found, whatever the type of the field.
 *
 * @param {HTMLFormElement} form     The edit form.
 * @param {Object}          editors  The Joomla editor API.
 *
 * @returns {Array<Array>} Pairs of a field and its editor.
 */
export function formEditors(form, editors) {
  return Array.from(form.elements)
    .filter((element) => element.id && element.name)
    .map((element) => [element, editors?.get?.(element.id) || null])
    .filter(([, editor]) => editor);
}

/**
 * Whether a node is in an editor of a form. An editor shows itself beside its field, in the element around the field,
 * e.g. TinyMCE its iframe and toolbar, and CodeMirror its view. The editor API tells only which editor had the focus
 * last, not whether it still has it.
 *
 * @param {HTMLFormElement} form     The edit form.
 * @param {Object}          editors  The Joomla editor API.
 * @param {?Node}           node     The node, e.g. the element that has the focus.
 *
 * @returns {boolean}
 */
export function inEditor(form, editors, node) {
  return !!node && formEditors(form, editors).some(([element]) => element.parentElement?.contains(node));
}

/**
 * Read the content of the editors of a form that have started, by field name.
 *
 * An editor's field is updated only when the form is submitted, so editor content comes from the
 * Joomla editor API. An editor that runs hides its field: TinyMCE and CodeMirror hide their textarea with
 * display: none, and an editor may also keep its content in a hidden input. An editor that has not started yet,
 * or is toggled off and shows its field, is not read: its field holds the content, also on a tab that is not shown.
 * A toggled off TinyMCE still reports the content it had when it was hidden.
 * Editors register with the API before they load the content of their field, and report no content until then,
 * e.g. TinyMCE, so an editor that reports none while its field was rendered with content is still loading. The
 * rendered content is the field's default value: editors also write their own markup into the field, e.g. TinyMCE
 * writes <p><br data-mce-bogus="1"></p> for no content when the page is left, which is no content of the form.
 *
 * @param {HTMLFormElement} form     The edit form.
 * @param {Object}          editors  The Joomla editor API.
 *
 * @returns {Map<string, string>}
 */
export function editorContents(form, editors) {
  const contents = new Map();

  formEditors(form, editors).forEach(([element, editor]) => {
    if (element.type !== 'hidden' && element.style.display !== 'none') {
      return;
    }

    try {
      const content = editor.getValue();

      if (content !== '' || String(element.defaultValue ?? '').trim() === '') {
        loaded.add(editor);
      }

      if (loaded.has(editor)) {
        contents.set(element.name, content);
      }
    } catch (error) {
      // The editor has not started yet, so its field holds the content.
    }
  });

  return contents;
}

/**
 * Whether a form control holds a password. The password field of Joomla shows its value in a text input while
 * the user looks at it, so its input is also known by the password group around it.
 *
 * @param {Element} element  The form control.
 *
 * @returns {boolean}
 */
export function isPassword(element) {
  return element.type === 'password' || element.matches('.password-group input');
}

/**
 * Get a test for the values of some fields, as the server tests them: a name matches its own values and the values
 * submitted below it, e.g. the rows of a subform, and [] in a name matches any row of a repeatable subform.
 *
 * @param {string[]} names  The names of the fields, e.g. jform[params][hideitems].
 *
 * @returns {Function} Whether a submitted name is a value of one of the fields.
 */
export function matchesFields(names) {
  if (!names.length) return () => false;
  const patterns = names.map((name) => name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replaceAll('\\[\\]', '\\[[^\\[\\]]*\\]'));
  const pattern = new RegExp(`^(?:${patterns.join('|')})(?:\\[|$)`);
  return (name) => pattern.test(name);
}

/**
 * Read the jform values of a form as the name and value pairs the browser submits.
 *
 * Disabled controls and files are not part of a submitted form, so they are not read. Passwords are never part of
 * a draft, so they are not read either, nor the fields that the draft excludes, e.g. those that the edit layout does
 * not show from the form data.
 *
 * @param {HTMLFormElement}     form      The edit form.
 * @param {Object}              editors   The Joomla editor API.
 * @param {Function}            excluded  Whether a submitted name is excluded, as matchesFields() returns it.
 * @param {Map<string, string>} contents  The content of the editors, as editorContents() read it.
 *
 * @returns {Array<Array<string>>}
 */
export function capture(form, editors, excluded = () => false, contents = editorContents(form, editors)) {
  const pairs = [];
  const data = new FormData(form);

  Array.from(form.elements).filter(isPassword).forEach((element) => data.delete(element.name));

  data.forEach((value, name) => {
    if (typeof value !== 'string' || !name.startsWith('jform[') || excluded(name)) {
      return;
    }

    pairs.push([name, contents.has(name) ? contents.get(name) : value]);
  });

  return pairs;
}

/**
 * Get the field of each submitted name. A field is changed as a whole: all values that it submits under its name,
 * e.g. a list of checkboxes, and a subform with all of its rows, whose order the user can change without changing
 * their names. A subform that is not in another subform is such a field.
 *
 * @param {string[]} subforms  The names of the subforms, e.g. jform[params][rows].
 *
 * @returns {Function} The name of the field of a submitted name.
 */
export function fieldOf(subforms) {
  const tests = subforms.map((name) => [name, matchesFields([name])]);
  return (name) => tests.find(([, test]) => test(name))?.[0] ?? name;
}

/**
 * Get the fields whose values differ, in the order of the form. A field that submits no more values, e.g. a checkbox
 * that is unchecked or a subform row that is removed, differs too.
 *
 * @param {Array<Array<string>>} before  The earlier values.
 * @param {Array<Array<string>>} after   The values now.
 * @param {Function}             field   The field of a submitted name, as fieldOf() returns it.
 *
 * @returns {string[]} The names of the fields.
 */
export function changedFields(before, after, field) {
  const fields = (pairs) => pairs.reduce((map, pair) => map.set(field(pair[0]), [...(map.get(field(pair[0])) || []), pair]), new Map());
  const earlier = fields(before);
  const now = fields(after);

  return [...new Set([...now.keys(), ...earlier.keys()])]
    .filter((name) => JSON.stringify(earlier.get(name) || []) !== JSON.stringify(now.get(name) || []));
}

/**
 * Put the values of some fields into the values of a form, where the form has the field, or after its values.
 * The other fields keep their values.
 *
 * @param {Array<Array<string>>} values       The values of the form.
 * @param {Array<Array<string>>} replacement  The values of the fields, e.g. of a draft.
 * @param {string[]}             fields       The names of the fields.
 *
 * @returns {Array<Array<string>>}
 */
export function replaceFields(values, replacement, fields) {
  const tests = fields.map((name) => [name, matchesFields([name])]);
  const fieldOfValue = (name) => tests.find(([, test]) => test(name))?.[0];
  const valuesOf = (field) => replacement.filter(([name]) => fieldOfValue(name) === field);
  const placed = new Set();
  const merged = [];

  values.forEach((pair) => {
    const field = fieldOfValue(pair[0]);

    if (field === undefined) {
      merged.push(pair);
    } else if (!placed.has(field)) {
      placed.add(field);
      merged.push(...valuesOf(field));
    }
  });
  fields.filter((field) => !placed.has(field)).forEach((field) => merged.push(...valuesOf(field)));

  return merged;
}

/**
 * Call back when the form may have changed.
 *
 * Form controls report changes with input and change events, which the callback gets. Editors in an iframe do not,
 * so the callback also runs on a timer without an event, as often as a pause in typing is autosaved: every second.
 *
 * @param {HTMLFormElement} form      The edit form.
 * @param {Function}        callback  Checks the form.
 * @param {number}          interval  Milliseconds between timed checks.
 *
 * @returns {Function} Stops watching.
 */
export function watch(form, callback, interval = 1000) {
  const view = form.ownerDocument.defaultView;
  const timer = view.setInterval(() => callback(), interval);

  form.addEventListener('input', callback);
  form.addEventListener('change', callback);

  return () => {
    view.clearInterval(timer);
    form.removeEventListener('input', callback);
    form.removeEventListener('change', callback);
  };
}
