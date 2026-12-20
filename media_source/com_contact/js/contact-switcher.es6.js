/**
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
const contact = document.getElementById('select_contact');

if (contact) {
  contact.addEventListener('change', () => {
    window.location.href = contact.value;
  });
}
