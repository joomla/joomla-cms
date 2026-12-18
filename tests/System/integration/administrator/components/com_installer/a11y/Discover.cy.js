const discoverUrl = '/administrator/index.php?option=com_installer&view=discover';
const componentPath = 'administrator/components/com_discover';

['light', 'dark'].forEach((theme) => {
  describe(`Test that the discover view has no detectable a11y violations - ${theme} mode`, () => {
    beforeEach(() => {
      cy.doAdministratorLogin();
      cy.setCookie('userColorScheme', theme);
    });

    afterEach(() => {
      cy.task('deleteRelativePath', componentPath);
      cy.task('queryDB', "DELETE FROM #__extensions WHERE element = 'com_discover'");
    });

    it('in Discover view when an extension is discovered', () => {
      cy.visit(discoverUrl);

      // Copy the component stub, the task creates the missing component folder
      cy.fixture('com_installer/discover.xml').then((manifest) => {
        cy.task('writeRelativeFile', { path: `${componentPath}/discover.xml`, content: manifest });
      });

      cy.get('#toolbar-discover').should('be.visible').click();
      cy.contains('#content table td', /com_discover/i).should('be.visible');
      cy.runAccessibilityScan(theme, '#content');
    });
  });
});
