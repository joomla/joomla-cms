/**
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

document.querySelectorAll('.js-show-description').forEach((link) => {
  link.addEventListener('click', (event) => {
    const tabs = link.closest('joomla-tab');
    const description = tabs?.querySelector('#description');

    if (description && typeof tabs.activateTab === 'function') {
      event.preventDefault();
      tabs.activateTab(description);
    }
  });
});
