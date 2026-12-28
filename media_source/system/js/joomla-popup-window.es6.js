/**
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * Open a link in a popup browser window on click, without an inline event handler, eg:
 *
 * <a href="content/url.html" data-joomla-popup-window="width=600,height=600">Click</a>
 * <a href="content/url.html" data-joomla-popup-window="width=600,height=600" data-popup-name="targetWindow">Click</a>
 */
document.addEventListener('click', (event) => {
  const link = event.target.closest('a[data-joomla-popup-window]');
  if (!link) return;
  event.preventDefault();

  window.open(link.href, link.dataset.popupName || '', link.dataset.joomlaPopupWindow);
});
