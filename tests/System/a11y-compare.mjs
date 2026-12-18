/**
 * Compares the accessibility violations of a system test run against the baseline, or updates the baseline.
 *
 * Usage: node tests/System/a11y-compare.mjs [--update|--prune] <baseline.yml> <violations.yml>
 *
 * A violation is identified by spec, test, axe rule and the selector of the failing element.
 *
 * Without option, the files are compared: every violation which is not in the baseline is reported
 * as error and the script exits with 1. Violations from the baseline which were not found anymore
 * are reported as notice, they can be removed from the baseline with --prune.
 * When running on GitHub Actions, annotations and a job summary are written.
 *
 * --update  Replaces the baseline with all violations of the run, including new ones. Use it for the
 *           first baseline or when new violations are deliberately accepted.
 * --prune   Removes the violations from the baseline which were not found in the run. New violations
 *           are never added, so the baseline only shrinks.
 *
 * The violations file has to come from a complete run of the accessibility tests, otherwise the
 * violations of the tests which didn't run are treated as fixed.
 */
import { appendFileSync, existsSync, readFileSync, writeFileSync } from 'node:fs';
import yaml from 'js-yaml';
import { sortViolations } from './plugins/a11yLog.mjs';

const BASELINE_HEADER = `# Known accessibility violations of the system tests.
# Violations listed here don't fail the accessibility check in CI, new ones do.
# The format is the same as tests/System/output/a11y-violations.yml, written by the system tests.
# Update it with: node tests/System/a11y-compare.mjs [--update|--prune] a11y-baseline.yml <violations.yml>
`;

const args = process.argv.slice(2);
const mode = args.find((arg) => arg.startsWith('--'));
const [baselineFile, resultFile] = args.filter((arg) => !arg.startsWith('--'));

if (!baselineFile || !resultFile || (mode && !['--update', '--prune'].includes(mode))) {
  console.error('Usage: node tests/System/a11y-compare.mjs [--update|--prune] <baseline.yml> <violations.yml>');
  process.exit(2);
}

/**
 * Builds the identifying key of a violation on one element.
 *
 * @param {object} violation The violation
 * @param {object} node The node of the violation
 *
 * @returns {string}
 */
function keyOf(violation, node) {
  return JSON.stringify([violation.spec, violation.test, violation.rule, node.target]);
}

/**
 * Reads the violations list of a file.
 *
 * @param {string} file The file path
 *
 * @returns {Array}
 */
function read(file) {
  if (!existsSync(file)) {
    console.error(`::error title=Accessibility check::File ${file} does not exist`);
    process.exit(2);
  }

  const data = yaml.load(readFileSync(file, 'utf8')) || {};

  if (data.violations !== undefined && !Array.isArray(data.violations)) {
    console.error(`::error title=Accessibility check::${file} must contain a list "violations"`);
    process.exit(2);
  }

  return data.violations || [];
}

/**
 * Returns a map of the identifying key to the details of every violated element.
 *
 * @param {Array} violations The violations
 *
 * @returns {Map<string, object>}
 */
function flatten(violations) {
  const items = new Map();

  violations.forEach((violation) => {
    (violation.nodes || []).forEach((node) => {
      items.set(keyOf(violation, node), {
        spec: violation.spec,
        test: violation.test,
        rule: violation.rule,
        impact: violation.impact,
        help: violation.help,
        helpUrl: violation.helpUrl,
        target: node.target,
        html: node.html,
        failureSummary: node.failureSummary,
      });
    });
  });

  return items;
}

/**
 * Writes the baseline file.
 *
 * @param {Array} violations The violations
 */
function writeBaseline(violations) {
  writeFileSync(
    baselineFile,
    BASELINE_HEADER + yaml.dump({ violations: sortViolations(violations) }, { lineWidth: -1, noRefs: true }),
  );
}

/**
 * Escapes a value for a GitHub Actions workflow command.
 *
 * @param {string} value The value
 *
 * @returns {string}
 */
function escape(value) {
  return String(value ?? '').replace(/%/g, '%25').replace(/\r/g, '%0D').replace(/\n/g, '%0A');
}

/**
 * Escapes a value for a markdown table cell.
 *
 * @param {string} value The value
 *
 * @returns {string}
 */
function cell(value) {
  return String(value ?? '').replace(/\|/g, '\\|').replace(/\r?\n/g, ' ');
}

const baselineViolations = read(baselineFile);
const resultViolations = read(resultFile);
const baseline = flatten(baselineViolations);
const result = flatten(resultViolations);

const added = [...result].filter(([key]) => !baseline.has(key)).map(([, item]) => item);
const fixed = [...baseline].filter(([key]) => !result.has(key)).map(([, item]) => item);

if (mode === '--update') {
  writeBaseline(resultViolations);
  console.log(`[a11y] Replaced ${baselineFile} with ${result.size} violations: ${added.length} added, ${fixed.length} removed`);
  process.exit(0);
}

if (mode === '--prune') {
  const pruned = baselineViolations
    .map((violation) => ({
      ...violation,
      nodes: (violation.nodes || []).filter((node) => result.has(keyOf(violation, node))),
    }))
    .filter((violation) => violation.nodes.length);

  writeBaseline(pruned);
  console.log(`[a11y] Removed ${fixed.length} fixed violations from ${baselineFile}, ${baseline.size - fixed.length} remain`);

  if (added.length) {
    console.log(`[a11y] ${added.length} new violations were not added, fix them or use --update to accept them`);
  }

  process.exit(0);
}

added.forEach((item) => {
  const message = [
    `Journey: ${item.test}`,
    `Rule: ${item.rule} (${item.impact})`,
    `Element: ${item.target}`,
    `HTML: ${item.html}`,
    `Problem: ${item.help}`,
    item.failureSummary,
    `How to fix: ${item.helpUrl}`,
  ].filter(Boolean).join('\n');

  console.log(`::error file=${escape(item.spec)},title=${escape(`New accessibility violation: ${item.rule}`)}::${escape(message)}`);
});

fixed.forEach((item) => {
  console.log(`::notice file=${escape(item.spec)},title=${escape(`Accessibility violation fixed: ${item.rule}`)}::${escape(
    `Journey: ${item.test}\nElement: ${item.target}\nThis entry can be removed from ${baselineFile} with --prune.`,
  )}`);
});

console.log(`[a11y] ${result.size} violations found, ${baseline.size} in the baseline, ${added.length} new, ${fixed.length} fixed`);

if (process.env.GITHUB_STEP_SUMMARY) {
  const table = (items) => [
    '| Journey | Rule | Impact | Element | How to fix |',
    '| --- | --- | --- | --- | --- |',
    ...items.map((item) => `| ${cell(`${item.spec}: ${item.test}`)} | ${cell(item.rule)} | ${cell(item.impact)} | \`${cell(item.target)}\` | [${cell(item.help)}](${item.helpUrl}) |`),
  ].join('\n');

  let summary = '## Accessibility check\n\n';
  summary += `${result.size} violations found, ${baseline.size} in the baseline, ${added.length} new, ${fixed.length} fixed.\n\n`;

  if (added.length) {
    summary += `### New violations\n\n${table(added)}\n\n`;
  }

  if (fixed.length) {
    summary += `### Fixed violations (can be removed from the baseline with --prune)\n\n${table(fixed)}\n\n`;
  }

  appendFileSync(process.env.GITHUB_STEP_SUMMARY, summary);
}

process.exit(added.length ? 1 : 0);
