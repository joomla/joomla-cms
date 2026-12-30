import { getMails, clearEmails, startMailServer } from './mail.mjs';
import { writeRelativeFile, deleteRelativePath, copyRelativeFile } from './fs.mjs';
import { queryTestDB, deleteInsertedItems } from './db.mjs';
import { checkForLogs, clearLogs } from './logs.mjs';
import writeReport from './report.mjs';

/**
 * Returns the name of the directory below tests/System/integration which a spec pattern covers.
 *
 * @param {string} pattern The spec pattern
 *
 * @returns {string}
 */
function specGroup(pattern) {
  const match = pattern.match(/integration\/([^/]+)\//);

  return match ? match[1] : '';
}

/**
 * Splits a comma separated list of spec groups.
 *
 * @param {string} list The list
 *
 * @returns {string[]}
 */
function groupList(list) {
  return (list || '').split(',').map((group) => group.trim()).filter(Boolean);
}

/**
 * Limits the spec patterns to a part of the spec groups, so that the system tests can be split over several CI jobs.
 *
 * SYSTEM_TEST_GROUPS only runs the given groups, SYSTEM_TEST_EXCLUDE_GROUPS runs all groups except the given ones.
 * Both take a comma separated list of directory names below tests/System/integration, e.g. "administrator,site".
 * The installation always runs first, because all other specs need an installed site.
 *
 * @param {object} config The configuration
 *
 * @returns {void}
 */
function limitSpecGroups(config) {
  const include = groupList(process.env.SYSTEM_TEST_GROUPS);
  const exclude = groupList(process.env.SYSTEM_TEST_EXCLUDE_GROUPS);

  if (!include.length && !exclude.length) {
    return;
  }

  const patterns = [].concat(config.specPattern);
  const known = patterns.map(specGroup);
  const unknown = [...include, ...exclude].filter((group) => !known.includes(group));

  // A typo would silently skip tests, so it stops the run
  if (unknown.length) {
    throw new Error(`Unknown system test groups: ${unknown.join(', ')}. Known groups: ${known.join(', ')}`);
  }

  config.specPattern = patterns.filter((pattern) => {
    const group = specGroup(pattern);

    if (group === 'install') {
      return true;
    }

    return (!include.length || include.includes(group)) && !exclude.includes(group);
  });
}

/**
 * Does the setup of the plugins.
 *
 * @param {*} on
 * @param {object} config The configuration
 *
 * @returns {object} The changed configuration
 *
 * @see https://docs.cypress.io/guides/references/configuration#setupNodeEvents
 */
export default function setupPlugins(on, config) {
  limitSpecGroups(config);

  on('task', {
    queryDB: (query) => queryTestDB(query, config),
    cleanupDB: () => deleteInsertedItems(config),
    writeRelativeFile: ({ path, content, mode }) => writeRelativeFile(path, content, config, mode),
    deleteRelativePath: (path) => deleteRelativePath(path, config),
    copyRelativeFile: ({ source, destination }) => copyRelativeFile(source, destination, config),
    checkForLogs: () => checkForLogs(config),
    clearLogs: () => clearLogs(config),
    getMails: () => getMails(),
    clearEmails: () => clearEmails(),
    startMailServer: () => startMailServer(config),
  });

  on('after:run', (results) => writeReport(results, config));

  return config;
}
