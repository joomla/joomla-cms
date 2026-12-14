['light', 'dark'].forEach((theme) => {
  describe(`Test that guided tour has no detectable a11y violations - ${theme} mode`, () => {
    beforeEach(() => {
      cy.doAdministratorLogin();
      cy.setCookie('userColorScheme', theme);
      cy.visit('/administrator/index.php');
      cy.contains('Take a Tour').should('be.visible').click();
      cy.contains('Welcome to Joomla!').should('be.visible').click();
    });

    it('when tour starts', () => {
      cy.runAccessibilityScan(theme, '[data-shepherd-step-id="tourinfo"]');
    });

    it('when tour starts, focus is set', () => {
      cy.get('[data-shepherd-step-id="tourinfo"]').should('have.focus');
    });
  });
});
