import { logViolations } from '..';

/**
 * Checks if accessibility violations should fail the test through `--expose a11yFailOnViolation=true`.
 * By default violations are only logged and collected in tests/System/output/a11y-violations.yml.
 *
 * @returns {boolean}
 */
function failOnViolation() {
  return [true, 'true', 1, '1'].includes(Cypress.expose('a11yFailOnViolation'));
}

const wcagStandards = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22a', 'wcag22aa'];
const impactLevel = ['critical', 'serious', 'moderate', 'minor'];

Cypress.Commands.add('runAccessibilityScan', (theme = 'light', scope) => {
  const continueOnFail = !failOnViolation();
  const checkA11yParams = theme === 'light'
    ? {
        runOnly: {
          type: 'tag',
          values: wcagStandards,
        },
        includedImpacts: impactLevel,
      }
    : {
        runOnly: {
          type: 'tag',
          // Test color category in dark mode. No need to re-test everything else
          values: ['cat.color'],
        },
        includedImpacts: impactLevel,
        // Disable color-contrast-enhanced (AAA)
        rules: {
          'color-contrast-enhanced': { enabled: false },
        },
      };
  cy.injectAxe();
  cy.checkA11y(
    scope,
    checkA11yParams,
    (violations) => {
      logViolations(violations);
      cy.task('recordA11yViolations', {
        spec: Cypress.spec.relative,
        test: Cypress.currentTest.titlePath.join(' > '),
        attempt: Cypress.currentRetry,
        violations: violations.map(({
          id, impact, description, help, helpUrl, nodes,
        }) => ({
          id,
          impact,
          description,
          help,
          helpUrl,
          nodes: nodes.map(({ target, html, failureSummary }) => ({ target, html, failureSummary })),
        })),
      }, { log: false });
    },
    continueOnFail,
  );
});

// Animations can result in false positive contrast-errors
Cypress.on('window:before:load', (cyWindow) => {
  disableMotion(cyWindow);
});

function disableMotion(win) {
  const styleId = '__cy_disable_motion__';

  if (win.document.getElementById(styleId)) {
    return;
  }

  const style = win.document.createElement('style');
  style.id = styleId;
  style.textContent = `
    *,
    *::before,
    *::after {
      animation: none !important;
      transition: none !important;
      scroll-behavior: auto !important;
    }
  `;

  win.document.head.appendChild(style);
}
