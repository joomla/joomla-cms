/**
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * Registers the proof of work workers and the Joomla translations with the ALTCHA widget.
 *
 * The widget is loaded as the "external" build, which does not include any workers.
 * Every algorithm the server can issue a challenge for has to be registered here.
 */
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
    i18n.set(options.language, { ...i18n.get('en'), ...options.strings });
  }
}
