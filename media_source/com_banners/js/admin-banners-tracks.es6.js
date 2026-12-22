/**
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

((document, Joomla) => {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    const exportTrigger = document.querySelector('[data-banners-tracks-export]');
    if (exportTrigger && Joomla && Joomla.iframeButtonClick) {
      exportTrigger.addEventListener('click', () => {
        Joomla.iframeButtonClick({
          iframeSelector: exportTrigger.dataset.iframeSelector || '#downloadModal',
          buttonSelector: exportTrigger.dataset.buttonSelector || '#exportBtn',
        });
      });
    }

    const exportBtn = document.getElementById('exportBtn');
    if (exportBtn && exportBtn.form && exportBtn.form.id === 'download-form') {
      exportBtn.addEventListener('click', () => {
        exportBtn.form.submit();
        window.top.setTimeout(() => {
          if (window.parent && window.parent.Joomla && window.parent.Joomla.Modal && window.parent.Joomla.Modal.getCurrent()) {
            window.parent.Joomla.Modal.getCurrent().close();
          }
        }, 700);
      });
    }
  });
})(document, window.Joomla);
