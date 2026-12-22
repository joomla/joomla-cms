/**
 * @copyright  (C) 2019 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
((Joomla) => {
  const id = Joomla.getOptions('category-change');
  const element = document.querySelector(`#${id}`);

  if (!element) {
    throw new Error('Category Id element not found');
  }

  if (element.getAttribute('data-refresh-catid') && element.value !== element.getAttribute('data-cat-id')) {
    element.value = element.getAttribute('data-refresh-catid');
  } else {
    // No custom fields
    element.setAttribute('data-refresh-catid', element.value);
  }

  // The reload redirects back to the form with the chosen category. Return focus to the visible category control.
  const focusKey = 'joomla-category-change-focus';
  const fancySelect = element.closest('joomla-field-fancy-select');
  const reloadState = () => `${fancySelect?.getAttribute('data-refresh-section')}:${element.value}`;
  const reloadedWith = sessionStorage.getItem(focusKey);
  sessionStorage.removeItem(focusKey);

  if (reloadedWith === reloadState()) {
    window.addEventListener('load', () => {
      // Leave focus alone if the user has already moved it.
      if (document.activeElement !== document.body) {
        return;
      }

      const tab = element.closest('joomla-tab-element');

      // Show the tab or accordion panel that holds the category first.
      if (tab && !tab.hasAttribute('active')) {
        [...document.querySelectorAll(`[aria-controls="${tab.id}"]`)]
          .find((button) => button.getClientRects().length)?.click();
      }

      fancySelect?.querySelector('[role="combobox"]')?.focus();
    });
  }

  window.Joomla.categoryHasChanged = (el) => {
    if (el.value === el.getAttribute('data-refresh-catid')) {
      return;
    }

    document.body.appendChild(document.createElement('joomla-core-loader'));

    // Custom Fields
    if (el.getAttribute('data-refresh-section')) {
      document.querySelector('input[name=task]').value = `${el.getAttribute('data-refresh-section')}.reload`;
    }

    sessionStorage.setItem(focusKey, reloadState());

    Joomla.submitform(`${el.getAttribute('data-refresh-section')}.reload`, element.form);
  };
})(Joomla);
