['light', 'dark'].forEach((theme) => {
  describe(`Test that article list view has no detectable a11y violations - ${theme} mode`, () => {
    beforeEach(() => {
      cy.doAdministratorLogin();
      cy.setCookie('userColorScheme', theme);
    });

    it('in article list view', () => {
      // Without articles the list shows the empty state, which has no search tools
      cy.db_createArticle({ title: 'Test article' });
      cy.visit('/administrator/index.php?option=com_content&view=articles');
      cy.contains('Filter Options').should('be.visible').click();
      cy.runAccessibilityScan(theme, '#j-main-container');
    });
  });
});
