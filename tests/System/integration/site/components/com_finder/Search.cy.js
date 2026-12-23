describe('Test in frontend that the smart search view', () => {
  it('can display smart search', () => {
    cy.db_createMenuItem({ title: 'automated test smart search', link: 'index.php?option=com_finder&view=search' })
      .then(() => {
        cy.visit('/');
        cy.get('a:contains(automated test smart search)').click();

        cy.get('#q').should('exist');
        cy.get('.input-group > .btn-primary').should('exist');
      });
  });

  it('can remove a date condition from the search terms', () => {
    cy.db_createMenuItem({
      title: 'automated test smart search',
      link: 'index.php?option=com_finder&view=search',
      params: JSON.stringify({ show_advanced: 1, expand_advanced: 1, show_date_filters: 1 }),
    })
      .then(() => {
        cy.visit('/');
        cy.get('a:contains(automated test smart search)').click();

        cy.get('#q').type('joomla after:2026-06-30{enter}');
        cy.get('#search-query-explained').should('contain', '30 June 2026');
        cy.get('#filter_date1').should('have.value', '');
        cy.get('#finder-filter-w1').should('have.value', 'before');
        cy.get('.js-finder-searchform').should('have.attr', 'action').and('not.contain', 'd1=');

        cy.get('#q').clear().type('joomla{enter}');
        cy.get('#q').should('have.value', 'joomla');
        cy.get('#search-query-explained').should('not.contain', '30 June 2026');
      });
  });

  it('can keep the date of the date filter', () => {
    cy.db_createMenuItem({
      title: 'automated test smart search',
      link: 'index.php?option=com_finder&view=search',
      params: JSON.stringify({ show_advanced: 1, expand_advanced: 1, show_date_filters: 1 }),
    })
      .then(() => {
        cy.visit('/');
        cy.get('a:contains(automated test smart search)').click();

        cy.get('#finder-filter-w1').select('after');
        cy.get('#filter_date1').type('2026-06-30');
        cy.get('#q').type('joomla{enter}');
        cy.get('#search-query-explained').should('contain', '30 June 2026');
        cy.get('#filter_date1').should('have.value', '2026-06-30');
        cy.get('#finder-filter-w1').should('have.value', 'after');
        cy.get('.js-finder-searchform').should('have.attr', 'action').and('contain', 'd1=2026-06-30');
      });
  });
});
