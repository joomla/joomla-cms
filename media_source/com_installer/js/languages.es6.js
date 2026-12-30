/**
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

document.addEventListener('DOMContentLoaded', () => {
  const installer = document.getElementById('installer-languages');
  const installUrl = document.getElementById('install_url');

  if (!installer || !installUrl) {
    return;
  }

  installer.addEventListener('click', (event) => {
    const button = event.target.closest('input[type="button"][data-install-url]');

    if (!button) {
      return;
    }

    installUrl.value = button.dataset.installUrl;
    Joomla.submitbutton('install.install');
    document.body.appendChild(document.createElement('joomla-core-loader'));
  });
});
