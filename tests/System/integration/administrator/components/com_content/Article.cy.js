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

  it('warns about the category reload and returns focus to the category', () => {
    cy.db_createField({ title: 'Category reload field' });
    cy.db_createCategory({ title: 'Second category', language: '*' }).as('categoryId');
    cy.db_createArticle({ title: 'Test article' }).then((article) => {
      cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${article.id}`);
    });
    cy.get('#jform_title').clear().type('Unsaved title');
    cy.get('#jform_catid-lbl').should('contain.text', 'changing the category reloads the editing form');
    cy.intercept('POST', '**/administrator/index.php?option=com_content&layout=edit&id=*').as('reloadCategory');
    cy.get('[role="combobox"][aria-labelledby="jform_catid-lbl"]').click();
    cy.contains('[data-choice-selectable]', 'Second category').click();
    cy.wait('@reloadCategory');
    cy.get('[role="combobox"][aria-labelledby="jform_catid-lbl"]').should('have.focus');
    cy.get('@categoryId').then((id) => cy.get('#jform_catid').should('have.value', String(id)));
    cy.get('#jform_title').should('have.value', 'Unsaved title');
    cy.clickToolbarButton('Cancel');
    cy.contains('Test article');
    cy.task('queryDB', "DELETE FROM #__fields WHERE title = 'Category reload field'");
    cy.task('queryDB', "DELETE FROM #__categories WHERE title = 'Second category'");
  });

  it('check redirection to list view', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.intercept('index.php?option=com_content&view=articles').as('listview');
    cy.clickToolbarButton('Cancel');

    cy.wait('@listview');
  });
});
