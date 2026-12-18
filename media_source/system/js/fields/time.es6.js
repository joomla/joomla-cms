/**
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * Validation handler for a time field with min and/or max (class validate-time-range).
 * The browser compares the time with min and max, also for a range that runs past midnight
 * (min later than max).
 */
document.addEventListener('DOMContentLoaded', () => {
  if (!document.formvalidator) {
    return;
  }

  document.formvalidator.setHandler(
    'time-range',
    (value, element) => !element.validity.rangeUnderflow && !element.validity.rangeOverflow,
  );
});
