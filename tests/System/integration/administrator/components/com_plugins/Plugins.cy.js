describe('Test in backend that the plugins list', () => {
  beforeEach(() => {
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php?option=com_plugins&view=plugins');
  });

  it('has a title', () => {
    cy.get('h1.page-title').should('contain.text', 'Plugins');
  });

  it('can display a list of plugins', () => {
    cy.contains('Action Log - Joomla');
  });

  it('can unpublish a plugin', () => {
    cy.searchForItem('Action Log - Joomla');
    cy.checkAllResults();
    cy.contains('Disable').click();
    cy.on('window:confirm', () => true);
    cy.checkForSystemMessage('Plugin disabled.');
  });

  it('can publish a plugin', () => {
    cy.searchForItem('Action Log - Joomla');
    cy.checkAllResults();
    cy.contains('Enable').click();
    cy.on('window:confirm', () => true);
    cy.checkForSystemMessage('Plugin enabled.');
  });

  it('can edit a plugin', () => {
    cy.searchForItem('Action Log - Joomla');
    cy.get('a').contains('Action Log - Joomla').click();
    cy.contains('Plugins: Action Log - Joomla');
    cy.contains('Close').click();
  });

  it('keeps the stored folder and element when the readonly fields are changed', () => {
    cy.task('queryDB', "SELECT extension_id FROM #__extensions WHERE type = 'plugin' AND folder = 'actionlog' AND element = 'joomla'")
      .then((rows) => {
        const id = rows[0].extension_id;

        cy.visit(`/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=${id}`);
        cy.get('#jform_folder').invoke('val', 'system');
        cy.get('#jform_element').invoke('val', 'cache');
        cy.clickToolbarButton('Save & Close');

        cy.checkForSystemMessage('Plugin saved.');
        cy.task('queryDB', `SELECT folder, element FROM #__extensions WHERE extension_id = ${id}`)
          .should((result) => {
            expect(result[0].folder).to.eq('actionlog');
            expect(result[0].element).to.eq('joomla');
          });
      });
  });
});
