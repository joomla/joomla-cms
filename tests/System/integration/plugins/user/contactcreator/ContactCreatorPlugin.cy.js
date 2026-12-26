describe('Test that the contact creator user plugin', () => {
  beforeEach(() => {
    cy.db_enableExtension('1', 'plg_user_contactcreator');
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php?option=com_users&task=user.add');
    cy.get('#jform_name').clear().type('test user');
    cy.get('#jform_username').clear().type('test');
    cy.get('#jform_email').clear().type('test@example.com');
    cy.get('#jform_password').clear().type('testtesttest');
    cy.get('#jform_password2').clear().type('testtesttest');
  });

  afterEach(() => {
    cy.task('queryDB', "DELETE FROM #__contact_details WHERE email_to = 'test@example.com'");
    cy.task('queryDB', "DELETE FROM #__users WHERE username = 'test'");
    cy.db_updateExtensionParameter('exclude_user_group', [], 'plg_user_contactcreator');
    cy.db_updateExtensionParameter('access', '', 'plg_user_contactcreator');
    cy.db_updateExtensionParameter('createdby_newuser', '0', 'plg_user_contactcreator');
    cy.db_updateExtensionParameter('skip_same_email', '0', 'plg_user_contactcreator');
    cy.db_updateExtensionParameter('keep_name', '0', 'plg_user_contactcreator');
    cy.db_enableExtension('0', 'plg_user_contactcreator');
  });

  it('can create a contact for a new user', () => {
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('User saved');
    cy.task('queryDB', "SELECT name FROM #__contact_details WHERE email_to = 'test@example.com'")
      .then((contacts) => expect(contacts).to.have.length(1));
  });

  it('can create a contact for a new user outside the excluded groups', () => {
    cy.db_updateExtensionParameter('exclude_user_group', ['3'], 'plg_user_contactcreator');
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('User saved');
    cy.task('queryDB', "SELECT name FROM #__contact_details WHERE email_to = 'test@example.com'")
      .then((contacts) => expect(contacts).to.have.length(1));
  });

  it('does not create a contact for a new user in an excluded group', () => {
    cy.db_updateExtensionParameter('exclude_user_group', ['3'], 'plg_user_contactcreator');
    cy.get('#myTab div[role="tablist"] button[aria-controls="groups"]').click();
    cy.get('input[name="jform[groups][]"][value="3"]').check();
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('User saved');
    cy.task('queryDB', "SELECT name FROM #__contact_details WHERE email_to = 'test@example.com'")
      .then((contacts) => expect(contacts).to.have.length(0));
  });

  it('can create a contact with the default access level of the site', () => {
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('User saved');
    cy.task('queryDB', "SELECT access FROM #__contact_details WHERE email_to = 'test@example.com'")
      .then((contacts) => expect(Number(contacts[0].access)).to.equal(1));
  });

  it('can create a contact with the access level of the plugin', () => {
    cy.db_updateExtensionParameter('access', '3', 'plg_user_contactcreator');
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('User saved');
    cy.task('queryDB', "SELECT access FROM #__contact_details WHERE email_to = 'test@example.com'")
      .then((contacts) => expect(Number(contacts[0].access)).to.equal(3));
  });

  it('can create a contact with the current user as creator', () => {
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('User saved');
    cy.task('queryDB', "SELECT c.created_by, u.id FROM #__contact_details c, #__users u WHERE c.email_to = 'test@example.com' AND u.username = 'test'")
      .then((contacts) => expect(contacts[0].created_by).to.not.equal(contacts[0].id));
  });

  it('can create a contact with the new user as creator', () => {
    cy.db_updateExtensionParameter('createdby_newuser', '1', 'plg_user_contactcreator');
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('User saved');
    cy.task('queryDB', "SELECT c.created_by, u.id FROM #__contact_details c, #__users u WHERE c.email_to = 'test@example.com' AND u.username = 'test'")
      .then((contacts) => expect(contacts[0].created_by).to.equal(contacts[0].id));
  });

  it('can create a contact when a contact with the same email exists', () => {
    cy.db_createContact({ name: 'Test contact', email_to: 'test@example.com' });
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('User saved');
    cy.task('queryDB', "SELECT id FROM #__contact_details WHERE email_to = 'test@example.com'")
      .then((contacts) => expect(contacts).to.have.length(2));
  });

  it('does not create a contact when a contact with the same email exists and the option is enabled', () => {
    cy.db_updateExtensionParameter('skip_same_email', '1', 'plg_user_contactcreator');
    cy.db_createContact({ name: 'Test contact', email_to: 'test@example.com' });
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('User saved');
    cy.contains('No contact created for test user');
    cy.task('queryDB', "SELECT id FROM #__contact_details WHERE email_to = 'test@example.com'")
      .then((contacts) => expect(contacts).to.have.length(1));
  });

  it('can add a number to the name and alias of a contact with an existing name', () => {
    cy.db_createContact({ name: 'test user', alias: 'test-user', email_to: 'test@example.com' });
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('User saved');
    cy.task('queryDB', "SELECT c.name, c.alias FROM #__contact_details c, #__users u WHERE c.user_id = u.id AND u.username = 'test'")
      .then((contacts) => {
        expect(contacts[0].name).to.equal('test user (2)');
        expect(contacts[0].alias).to.equal('test-user-2');
      });
  });

  it('can keep the name of a contact with an existing name', () => {
    cy.db_updateExtensionParameter('keep_name', '1', 'plg_user_contactcreator');
    cy.db_createContact({ name: 'test user', alias: 'test-user', email_to: 'test@example.com' });
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('User saved');
    cy.task('queryDB', "SELECT c.name, c.alias FROM #__contact_details c, #__users u WHERE c.user_id = u.id AND u.username = 'test'")
      .then((contacts) => {
        expect(contacts[0].name).to.equal('test user');
        expect(contacts[0].alias).to.equal('test-user-2');
      });
  });
});
