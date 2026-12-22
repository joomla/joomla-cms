describe('Test in backend that the article form', () => {
  beforeEach(() => {
    cy.doAdministratorLogin();
    // Clear the filter
    cy.visit('/administrator/index.php?option=com_content&filter=');
  });
  afterEach(() => cy.task('queryDB', "DELETE FROM #__content WHERE title = 'Test article'"));

  it('can create an article', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.get('#jform_title').clear().type('Test article');
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('Article saved.');
    cy.contains('Test article');
  });

  it('can change access level of a test article', () => {
    cy.db_createArticle({ title: 'Test article' }).then((article) => {
      cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${article.id}`);
      cy.get('#jform_access').select('Special');
      cy.clickToolbarButton('Save & Close');

      cy.get('td').contains('Special').should('exist');
    });
  });

  it('check redirection to list view', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.intercept('index.php?option=com_content&view=articles').as('listview');
    cy.clickToolbarButton('Cancel');

    cy.wait('@listview');
  });

  it('can pick a publishing date with the keyboard', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.contains('[role="tab"]', 'Publishing').click();
    cy.get('#jform_publish_up').type('2026-10-26 10:00:00');
    cy.get('#jform_publish_up_btn').click();

    cy.focused().should('have.attr', 'aria-label', 'Monday, 26 October 2026').trigger('keydown', { key: 'ArrowRight' });
    cy.focused().should('have.attr', 'aria-label', 'Tuesday, 27 October 2026');
    cy.get('#jform_publish_up').should('have.value', '2026-10-26 10:00:00');

    cy.focused().trigger('keydown', { key: 'Enter' });
    cy.get('#jform_publish_up').should('have.value', '2026-10-27 10:00:00');

    cy.focused().trigger('keydown', { key: 'Escape' });
    cy.focused().should('have.id', 'jform_publish_up_btn').and('have.attr', 'aria-expanded', 'false');
  });
});
