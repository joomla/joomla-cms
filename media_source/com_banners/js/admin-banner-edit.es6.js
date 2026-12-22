/**
 * @copyright  (C) 2018 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

((document) => {
  'use strict';

  const updateBannerFields = (value) => {
    const imgWrapper = document.getElementById('image');
    const custom = document.getElementById('custom');

    switch (value) {
      case '0':
        // Image
        imgWrapper.classList.remove('hidden');
        custom.classList.add('hidden');
        break;
      case '1':
        // Custom
        imgWrapper.classList.add('hidden');
        custom.classList.remove('hidden');
        break;
      default:
        // Do nothing
    }
  };

  document.addEventListener('DOMContentLoaded', () => {
    const jformType = document.getElementById('jform_type');

    if (jformType) {
      // Hide/show parameters initially
      updateBannerFields(jformType.value);

      // Hide/show parameters when the type has been selected
      jformType.addEventListener('change', ({ target }) => {
        updateBannerFields(target.value);
      });
    }

    document.querySelectorAll('[data-banners-reset]').forEach((button) => {
      button.addEventListener('click', () => {
        const targetInput = document.getElementById(button.dataset.bannersReset);
        if (targetInput) {
          targetInput.value = '0';
        }
      });
    });

    document.querySelectorAll('[data-banners-imptotal-unlimited]').forEach((input) => {
      input.addEventListener('change', () => {
        const checkbox = document.getElementById(input.dataset.bannersImptotalUnlimited);
        if (checkbox) {
          checkbox.checked = input.value === '';
        }
      });
    });

    document.querySelectorAll('[data-banners-imptotal-target]').forEach((checkbox) => {
      checkbox.addEventListener('change', () => {
        if (checkbox.checked) {
          const targetInput = document.getElementById(checkbox.dataset.bannersImptotalTarget);
          if (targetInput) {
            targetInput.value = '';
          }
        }
      });
    });
  });
})(document);
