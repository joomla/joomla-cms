describe('Test in frontend that the languages module', () => {
  it('can display languages', () => {
    cy.db_createModule({ title: 'Languages', module: 'mod_languages' })
      .then(() => {
        cy.visit('/');
        cy.contains('Languages');
        cy.get('.mod-languages').should('contain.text', 'Select your language');
        cy.get('.mod-languages ul.mod-languages__list').should('exist');
      });
  });
});
