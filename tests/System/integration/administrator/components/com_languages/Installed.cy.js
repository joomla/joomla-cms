describe('Test in backend that the installed languages', () => {
  beforeEach(() => {
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php?option=com_languages&view=installed');
  });

  it('can display the installed languages', () => {
    cy.get('h1.page-title').should('contain.text', 'Languages');
    cy.get('tr.row0').should('contain.text', 'English');
    cy.get('span.icon-color-featured').should('exist');
    cy.contains(' Install Languages ');
  });
});
