['light', 'dark'].forEach((theme) => {
  describe(`Test that guided tour has no detectable a11y violations - ${theme} mode`, () => {
    it('when tour starts', () => {
      cy.doAdministratorLogin();
      cy.setCookie('userColorScheme', theme);
      cy.visit('/administrator/index.php');
      cy.contains('Take a Tour').should('be.visible').click();
      cy.contains('Welcome to Joomla!').should('be.visible').click();
      cy.runAccessibilityScan(theme, '[data-shepherd-step-id="tourinfo"]');
    });
  });
});
