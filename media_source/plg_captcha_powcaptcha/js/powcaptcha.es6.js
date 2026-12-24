/**
 * @package     Joomla.Plugin
 * @subpackage  Captcha.POWCaptcha
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * Registers the proof-of-work workers and the Joomla translations with the ALTCHA widget.
 *
 * The CSP friendly "external" build of ALTCHA ships without bundled workers, so every
 * algorithm the server may issue has to be registered here. Algorithms are only looked up
 * when a challenge is solved and translations are reactive, so it is safe to run this
 * after the widget script has been executed.
 */
if (!window.Joomla) {
  throw new Error('Joomla API is not properly initialised');
}

if (!globalThis.$altcha) {
  throw new Error('The ALTCHA widget is not loaded');
}

const options = Joomla.getOptions('plg_captcha_powcaptcha');

if (options) {
  const { algorithms, i18n } = globalThis.$altcha;

  Object.entries(options.algorithms || {}).forEach(([algorithm, workerUrl]) => {
    algorithms.set(algorithm, () => new Worker(workerUrl));
  });

  if (options.language && options.strings) {
    i18n.set(options.language, { ...(i18n.get('en') || {}), ...options.strings });
  }
}
