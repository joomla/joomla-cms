/**
 * @copyright   (C) 2016 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

!(function(document) {
  "use strict";

  /**
   * Initialise Coloris for advanced colour fields.
   *
   * Keep the existing field attributes so extensions do not need to change
   * their XML definitions when moving from Minicolors.
   */
  function initColorisFields(event) {
    const target = event.target;
    const fields = [];

    if (target.matches && target.matches('.coloris')) {
      fields.push(target);
    }

    if (target.querySelectorAll) {
      fields.push(...target.querySelectorAll('.coloris'));
    }

    if (!fields.length || typeof window.Coloris !== 'function') {
      return;
    }

    window.Coloris.set({
      rtl: document.documentElement.dir === 'rtl'
    });

    fields.forEach((field) => {
      if (field.dataset.colorisInitialized || !field.id) {
        return;
      }

      const validateColor = field.dataset.validate === 'color';
      const fieldFormat = validateColor ? 'hex' : (field.dataset.format || 'hex');
      const format = fieldFormat === 'rgba' ? 'rgb' : fieldFormat;
      const swatches = field.dataset.colors
        ? field.dataset.colors.split(',').map((color) => color.trim()).filter(Boolean)
        : [];
      const selector = '#' + window.CSS.escape(field.id);

      window.Coloris.setInstance(selector, {
        format: ['hex', 'rgb', 'hsl'].includes(format) ? format : 'hex',
        alpha: fieldFormat === 'rgba',
        forceAlpha: fieldFormat === 'rgba',
        swatches: swatches
      });

      field.dataset.colorisInitialized = 'true';
      window.Coloris({ el: selector });
    });
  }

  /**
   * Initialise at an initial page load.
   */
  document.addEventListener('DOMContentLoaded', initColorisFields);

  /**
   * Initialise when a part of the page was updated.
   */
  document.addEventListener('joomla:updated', initColorisFields);
})(document);
