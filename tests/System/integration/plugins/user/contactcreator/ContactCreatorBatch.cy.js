describe('Test that the batch option of the contact creator user plugin', () => {
  beforeEach(() => {
    cy.db_enableExtension('1', 'plg_user_contactcreator');
    cy.db_updateExtensionParameter('category', '4', 'plg_user_contactcreator');
  });

  afterEach(() => {
    cy.task('queryDB', "DELETE FROM #__contact_details WHERE email_to LIKE 'batch%@example.com'");
    cy.task('queryDB', "UPDATE #__assets SET rules = '{}' WHERE name = 'com_contact.category.4'");
    cy.db_updateExtensionParameter('autopublish', '0', 'plg_user_contactcreator');
    cy.db_enableExtension('0', 'plg_user_contactcreator');
  });

  context('for a Super User', () => {
    beforeEach(() => cy.doAdministratorLogin());

    it('is not shown when the plugin is disabled', () => {
      cy.db_enableExtension('0', 'plg_user_contactcreator');
      cy.db_createUser({ name: 'Batch user 1', username: 'batch1', email: 'batch1@example.com' }).then(() => {
        cy.visit('/administrator/index.php?option=com_users&view=users&filter=');
        cy.searchForItem('Batch user');
        cy.checkAllResults();
        cy.clickToolbarButton('Action');
        cy.contains('Batch').click();

        // The element joomla-dialog has no size of its own, so wait for the content of the dialog
        cy.get('joomla-dialog').contains('button', 'Process');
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

  context('for a backend user who is not a Super User', () => {
    beforeEach(() => {
      cy.db_createUser({
        name: 'Backend admin', username: 'backendadmin', email: 'backendadmin@example.com', group_id: 7,
      }).then(() => {
        cy.doAdministratorLogin('backendadmin', 'test', false);
        // The welcome tour starts on the first login of a user
        cy.cancelTour();
      });
    });

    it('is not shown without the permission to create contacts in the category of the plugin', () => {
      // Deny the group Administrator to create contacts in the category of the plugin, afterEach resets it
      cy.task('queryDB', "UPDATE #__assets SET rules = '{\"core.create\":{\"7\":0}}' WHERE name = 'com_contact.category.4'");
      cy.db_createUser({ name: 'Batch user 1', username: 'batch1', email: 'batch1@example.com' }).then(() => {
        cy.visit('/administrator/index.php?option=com_users&view=users&filter=');
        cy.searchForItem('Batch user');
        cy.checkAllResults();
        cy.clickToolbarButton('Action');
        cy.contains('Batch').click();

        // The element joomla-dialog has no size of its own, so wait for the content of the dialog
        cy.get('joomla-dialog').contains('button', 'Process');
        cy.get('joomla-dialog [name="batch[contactcreator][create]"]').should('not.exist');
      });
    });

    it('can create published contacts with the permission to publish contacts in the category of the plugin', () => {
      cy.db_updateExtensionParameter('autopublish', '1', 'plg_user_contactcreator');
      cy.db_createUser({ name: 'Batch user 1', username: 'batch1', email: 'batch1@example.com' }).then(() => {
        cy.visit('/administrator/index.php?option=com_users&view=users&filter=');
        cy.searchForItem('Batch user');
        cy.checkAllResults();
        cy.clickToolbarButton('Action');
        cy.contains('Batch').click();
        cy.get('joomla-dialog [name="batch[contactcreator][create]"][value="1"]').check({ force: true });
        cy.get('joomla-dialog').contains('button', 'Process').click();

        cy.checkForSystemMessage('Contact created.');
        cy.task('queryDB', "SELECT published FROM #__contact_details WHERE email_to = 'batch1@example.com'")
          .then((contacts) => expect(Number(contacts[0].published)).to.equal(1));
      });
    });

    it('creates unpublished contacts without the permission to publish contacts in the category of the plugin', () => {
      cy.db_updateExtensionParameter('autopublish', '1', 'plg_user_contactcreator');
      // Deny the group Administrator to publish contacts in the category of the plugin, afterEach resets it
      cy.task('queryDB', "UPDATE #__assets SET rules = '{\"core.edit.state\":{\"7\":0}}' WHERE name = 'com_contact.category.4'");
      cy.db_createUser({ name: 'Batch user 1', username: 'batch1', email: 'batch1@example.com' }).then(() => {
        cy.visit('/administrator/index.php?option=com_users&view=users&filter=');
        cy.searchForItem('Batch user');
        cy.checkAllResults();
        cy.clickToolbarButton('Action');
        cy.contains('Batch').click();
        cy.get('joomla-dialog [name="batch[contactcreator][create]"][value="1"]').check({ force: true });
        cy.get('joomla-dialog').contains('button', 'Process').click();

        cy.checkForSystemMessage('Contact created.');
        cy.task('queryDB', "SELECT published FROM #__contact_details WHERE email_to = 'batch1@example.com'")
          .then((contacts) => expect(Number(contacts[0].published)).to.equal(0));
      });
    });

    it('does not create contacts for Super Users', () => {
      cy.visit('/administrator/index.php?option=com_users&view=users&filter=');

      // The list has no checkbox for Super Users, so the batch is sent directly
      cy.task('queryDB', `SELECT id, (SELECT COUNT(*) FROM #__contact_details WHERE user_id = u.id) AS contacts FROM #__users u WHERE username = '${Cypress.expose('username')}'`).then((users) => {
        cy.window().then((win) => {
          cy.request({
            method: 'POST',
            url: '/administrator/index.php?option=com_users&view=users',
            form: true,
            body: {
              task: 'user.batch',
              'cid[]': users[0].id,
              'batch[contactcreator][create]': 1,
              [win.Joomla.getOptions('csrf.token')]: 1,
            },
          }).its('body').should('contain', 'perform batch operations on Super Users');
          cy.task('queryDB', `SELECT id FROM #__contact_details WHERE user_id = ${users[0].id}`)
            .then((contacts) => expect(contacts).to.have.length(Number(users[0].contacts)));
        });
      });
    });
  });
});
