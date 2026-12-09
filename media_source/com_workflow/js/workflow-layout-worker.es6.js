/**
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * Web Worker for the workflow editor's "Arrange Stages": the search for a drawing
 * with as few crossings as possible takes a few seconds, so it runs here, off the
 * page's main thread, and the editor stays responsive.
 *
 * In:  { job }  (see src/utils/arrange-job.es6.js)
 * Out: { type: 'progress', positions, metrics, run, runs }  after every run of the search
 *      { type: 'done', positions, metrics }
 *      { type: 'error', message }
 */
import { arrangeLayout } from '../src/utils/arrange-job.es6.js';

self.addEventListener('message', ({ data }) => {
  try {
    const result = arrangeLayout(data.job, (progress) => self.postMessage({ type: 'progress', ...progress }));
    self.postMessage({ type: 'done', ...result });
  } catch (error) {
    self.postMessage({ type: 'error', message: String(error?.message || error) });
  }
});
