describe('Test that the batch option of the contact creator user plugin', () => {
  beforeEach(() => {
    cy.db_enableExtension('1', 'plg_user_contactcreator');
    cy.db_updateExtensionParameter('category', '4', 'plg_user_contactcreator');
    cy.doAdministratorLogin();
  });

  afterEach(() => {
    cy.task('queryDB', "DELETE FROM #__contact_details WHERE email_to LIKE 'batch%@example.com'");
    cy.db_enableExtension('0', 'plg_user_contactcreator');
  });

  it('is not shown when the plugin is disabled', () => {
    cy.db_enableExtension('0', 'plg_user_contactcreator');
    cy.db_createUser({ name: 'Batch user 1', username: 'batch1', email: 'batch1@example.com' }).then(() => {
      cy.visit('/administrator/index.php?option=com_users&view=users&filter=');
      cy.searchForItem('Batch user');
      cy.checkAllResults();
      cy.clickToolbarButton('Action');
      cy.contains('Batch').click();

      cy.get('joomla-dialog').should('be.visible');
      cy.get('joomla-dialog [name="batch[contactcreator][create]"]').should('not.exist');
    });
  });

  it('can create contacts for the selected users without a linked contact', () => {
    cy.db_createUser({ name: 'Batch user 1', username: 'batch1', email: 'batch1@example.com' })
      .then((id) => cy.db_createContact({ name: 'Existing contact', user_id: id, email_to: 'batch1@example.com' }))
      .then(() => cy.db_createUser({ name: 'Batch user 2', username: 'batch2', email: 'batch2@example.com' }))
      .then(() => {
        cy.visit('/administrator/index.php?option=com_users&view=users&filter=');
        cy.searchForItem('Batch user');
        cy.checkAllResults();
        cy.clickToolbarButton('Action');
        cy.contains('Batch').click();

        cy.get('joomla-dialog').contains('Create Contacts');
        cy.get('joomla-dialog [name="batch[contactcreator][create]"][value="1"]').check({ force: true });
        cy.get('joomla-dialog').contains('button', 'Process').click();

        cy.checkForSystemMessage('Contact created.');
        cy.task('queryDB', "SELECT name FROM #__contact_details WHERE email_to = 'batch2@example.com'")
          .then((contacts) => {
            expect(contacts).to.have.length(1);
            expect(contacts[0].name).to.equal('Batch user 2');
          });
        cy.task('queryDB', "SELECT name FROM #__contact_details WHERE email_to = 'batch1@example.com'")
          .then((contacts) => {
            expect(contacts).to.have.length(1);
            expect(contacts[0].name).to.equal('Existing contact');
          });
      });
  });

  it('still reports missing batch information when no option is chosen', () => {
    cy.db_createUser({ name: 'Batch user 1', username: 'batch1', email: 'batch1@example.com' }).then(() => {
      cy.visit('/administrator/index.php?option=com_users&view=users&filter=');
      cy.searchForItem('Batch user');
      cy.checkAllResults();
      cy.clickToolbarButton('Action');
      cy.contains('Batch').click();
      cy.get('joomla-dialog').contains('button', 'Process').click();

      cy.checkForSystemMessage('Insufficient information to perform the batch operation');
    });
  });
});
