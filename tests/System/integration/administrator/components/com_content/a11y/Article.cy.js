const createTabs = [
  'Images and Links',
  'Options',
  'Schema',
  'Publishing',
  'Configure Edit Screen',
  'Permissions',
];

const addUrl = '/administrator/index.php?option=com_content&task=article.add';
const fixedPublishUp = '2025-02-10 12:00:00';
const expectFocusedTab = (tabContentId) => {
  cy.focused().should('have.attr', 'aria-controls', tabContentId);
};

describe('Test keyboard navigation', () => {
  before(() => {
    cy.doAdministratorLogin();
  });

  it('that tabs can be navigated with arrow keys', () => {
    cy.visit(addUrl);
    cy.contains('[role="tab"]', 'Content').type('{rightArrow}');
    expectFocusedTab('images');

    cy.focused().type('{rightArrow}');
    expectFocusedTab('attrib-attribs');

    cy.focused().type('{rightArrow}');
    expectFocusedTab('attrib-schema');

    cy.focused().type('{rightArrow}');
    expectFocusedTab('publishing');

    cy.focused().type('{rightArrow}');
    expectFocusedTab('editor');

    cy.focused().type('{rightArrow}');
    expectFocusedTab('permissions');

    cy.focused().type('{rightArrow}');
    expectFocusedTab('general');

    cy.focused().type('{leftArrow}');
    expectFocusedTab('permissions');
  });
});

['light', 'dark'].forEach((theme) => {
  describe(`Test that article create and edit have no detectable a11y violations - ${theme} mode`, () => {
    beforeEach(() => {
      cy.doAdministratorLogin();
      cy.setCookie('userColorScheme', theme);
    });

    after(() => {
      cy.task('queryDB', "DELETE FROM #__content WHERE title = 'Test article'");
    });

    // Create
    it('in initial view', () => {
      cy.visit(addUrl);
      cy.get('#toolbar-inlinehelp').should('be.visible').click();
      cy.get('#toolbar-dropdown-save-group > button').should('be.visible').click();
      cy.runAccessibilityScan(theme);
    });

    // Tabs in create view
    createTabs.forEach((tab) => {
      it(`when ${tab} is clicked`, () => {
        cy.visit(addUrl);
        cy.contains('[role="tab"]', tab).should('be.visible').click();
        cy.runAccessibilityScan(theme);
      });
    });

    it('when Publishing tab is clicked and datepicker is expanded', () => {
      cy.visit(addUrl);
      cy.contains('[role="tab"]', 'Publishing').should('be.visible').click();
      // Open the calendar on a fixed month in the past, so the layout of the days and the selectors of
      // violations don't depend on the current date and no day is marked as today
      cy.get('#jform_publish_up')
        .invoke('attr', 'data-alt-value', fixedPublishUp)
        .invoke('val', fixedPublishUp);
      cy.get('#jform_publish_up_btn').should('be.visible').click();
      cy.contains('.calendar-container .day', /^17$/).click();
      cy.runAccessibilityScan(theme);
    });

    it('when Publishing tab is clicked and select user dialog is open', () => {
      cy.visit(addUrl);
      cy.contains('[role="tab"]', 'Publishing').should('be.visible').click();
      cy.contains('Select User').should('be.visible').click();
      cy.get('joomla-dialog dialog[open]').should('be.visible');
      cy.runAccessibilityScan(theme, 'joomla-dialog');
    });

    it('when Permission tab is clicked and notes are expanded', () => {
      cy.visit(addUrl);
      cy.contains('[role="tab"]', 'Permission').should('be.visible').click();
      cy.get('summary').should('be.visible').click();
      cy.runAccessibilityScan(theme);
    });

    it('when Save is clicked and Title is empty', () => {
      cy.visit(addUrl);
      cy.get('#toolbar-apply').should('be.visible').click();
      cy.runAccessibilityScan(theme);
    });
  });
});
