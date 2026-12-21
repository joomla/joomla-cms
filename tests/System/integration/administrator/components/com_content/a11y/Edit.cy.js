Cypress.Commands.add('visitTestArticle', () => {
  cy.db_createArticle({ title: 'Test article' }).then((article) => {
    cy.visit(
      `/administrator/index.php?option=com_content&task=article.edit&id=${article.id}`,
    );
  });
});

describe('Test that focus is reset when modals are closed', () => {
  beforeEach(() => {
    cy.doAdministratorLogin();
    cy.visitTestArticle();
  });

  after(() => {
    cy.task('queryDB', "DELETE FROM #__content WHERE title = 'Test article'");
  });

  it('when Versions modal is closed', () => {
    cy.get('#toolbar-versions').should('be.visible').click();
    cy.focused().should('have.class', 'button-close').type('{enter}');
    cy.focused().should('contain', 'Versions');
  });

  it('when Preview modal is closed', () => {
    cy.get('#toolbar-preview').should('be.visible').click();
    cy.focused().should('have.id', 'modal-preview').type('{esc}');
    cy.focused().should('match', '[data-bs-target="#modal-preview"]');
  });

  it('when Accessibility Check modal is closed', () => {
    cy.get('#toolbar-jooa11y-preview').should('be.visible').click();
    cy.focused().should('have.id', 'modal-jooa11y-preview').type('{esc}');
    cy.focused().should('match', '[data-bs-target="#modal-jooa11y-preview"]');
  });
});

['light', 'dark'].forEach((theme) => {
  describe(`Test that article edit has no detectable a11y violations - ${theme} mode`, () => {
    beforeEach(() => {
      cy.doAdministratorLogin();
      cy.visitTestArticle();
      cy.setCookie('userColorScheme', theme);
    });

    after(() => {
      cy.task('queryDB', "DELETE FROM #__content WHERE title = 'Test article'");
    });

    it('in edit article initial view', () => {
      cy.runAccessibilityScan(theme);
    });

    it('in edit article view when Versions is clicked', () => {
      cy.get('#toolbar-versions').should('be.visible').click();
      cy.get('joomla-dialog dialog[open]').should('be.visible');
      cy.runAccessibilityScan(theme, 'joomla-dialog');
    });

    it('in edit article view when Preview is clicked', () => {
      cy.get('#toolbar-preview').should('be.visible').click();
      cy.get('#modal-preview').should('be.visible');
      cy.runAccessibilityScan(theme, '#modal-preview');
    });

    it('in edit article view when Accessibility Check is clicked', () => {
      cy.get('#toolbar-jooa11y-preview').should('be.visible').click();
      cy.get('#modal-jooa11y-preview').should('be.visible');
      cy.runAccessibilityScan(theme, '#modal-jooa11y-preview');
    });
  });
});
