import fs from 'fs';
import path from 'path';

/**
 * Removes ANSI color codes from an error message.
 *
 * @param {string} text The text
 *
 * @returns {string}
 */
function stripAnsi(text) {
  return String(text || '').replace(/\u001b\[[0-9;]*m/g, '');
}

/**
 * Escapes a string for use in an XML attribute or text node.
 *
 * @param {string} text The text
 *
 * @returns {string}
 */
function xml(text) {
  return stripAnsi(text).replace(/[<>&"']/g, (c) => ({
    '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;', "'": '&apos;',
  }[c]));
}

/**
 * Escapes a string for use in a markdown table cell.
 *
 * @param {string} text The text
 *
 * @returns {string}
 */
function cell(text) {
  return stripAnsi(text).split('\n')[0].replace(/\|/g, '\\|').replace(/</g, '&lt;').trim();
}

/**
 * Returns the failures of a spec run, including errors outside of a test, e.g. a broken spec file.
 *
 * @param {object} run The run of a single spec
 *
 * @returns {object[]}
 */
function failures(run) {
  const list = (run.tests || [])
    .filter((test) => test.state === 'failed')
    .map((test) => ({ title: test.title.join(' > '), error: test.displayError }));

  if (run.error && !list.length) {
    list.push({ title: '(spec file)', error: run.error });
  }

  return list;
}

/**
 * Writes a JUnit report of the run to tests/System/output/junit.xml and, when running in GitHub Actions,
 * a list of the failed tests to the job summary.
 *
 * @param {object} results The results of the run
 * @param {object} config The configuration
 */
export default function writeReport(results, config) {
  if (!results || !results.runs) {
    return;
  }

  const suites = results.runs.map((run) => {
    const failed = failures(run);
    const cases = (run.tests || []).map((test) => {
      const name = xml(test.title.join(' > '));
      const time = ((test.duration || 0) / 1000).toFixed(3);
      let body = '';

      if (test.state === 'failed') {
        body = `<failure message="${xml(cell(test.displayError))}">${xml(test.displayError)}</failure>`;
      } else if (test.state !== 'passed') {
        body = '<skipped/>';
      }

      return `    <testcase classname="${xml(run.spec.relative)}" name="${name}" time="${time}">${body}</testcase>`;
    });

    if (run.error && !(run.tests || []).some((test) => test.state === 'failed')) {
      cases.push(`    <testcase classname="${xml(run.spec.relative)}" name="(spec file)"><error message="${xml(cell(run.error))}">${xml(run.error)}</error></testcase>`);
    }

    const skipped = (run.tests || []).filter((test) => !['passed', 'failed'].includes(test.state)).length;
    const time = ((run.stats.duration || 0) / 1000).toFixed(3);

    return `  <testsuite name="${xml(run.spec.relative)}" tests="${cases.length}" failures="${failed.length}" skipped="${skipped}" time="${time}">\n${cases.join('\n')}\n  </testsuite>`;
  });

  const outputDir = path.join(config.projectRoot, 'tests/System/output');
  fs.mkdirSync(outputDir, { recursive: true });
  fs.writeFileSync(path.join(outputDir, 'junit.xml'), `<?xml version="1.0" encoding="UTF-8"?>\n<testsuites>\n${suites.join('\n')}\n</testsuites>\n`);

  if (!process.env.GITHUB_STEP_SUMMARY) {
    return;
  }

  const rows = results.runs.flatMap((run) => failures(run).map((f) => `| ${cell(run.spec.relative)} | ${cell(f.title)} | ${cell(f.error)} |`));
  const summary = [
    `### System tests (${results.browserName}): ${results.totalPassed} passed, ${results.totalFailed} failed, ${results.totalPending + results.totalSkipped} skipped`,
    '',
  ];

  if (rows.length) {
    summary.push('| Spec | Test | Error |', '|---|---|---|', ...rows, '');
  }

  fs.appendFileSync(process.env.GITHUB_STEP_SUMMARY, `${summary.join('\n')}\n`);
}
