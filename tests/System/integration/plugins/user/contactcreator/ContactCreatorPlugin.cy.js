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
    cy.task('queryDB', "DELETE FROM #__action_logs WHERE extension = 'com_contact.contact'");
    cy.task('queryDB', "DELETE FROM #__contact_details WHERE email_to = 'test@example.com'");
    cy.task('queryDB', "DELETE FROM #__users WHERE username = 'test'");
    cy.db_enableExtension('0', 'plg_user_contactcreator');
  });

  it('can create a contact for a new user', () => {
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('User saved');
    cy.task('queryDB', "SELECT c.name FROM #__contact_details c, #__users u WHERE c.user_id = u.id AND u.username = 'test'")
      .then((contacts) => expect(contacts[0].name).to.equal('test user'));
  });

  it('can log the creation of the contact in the action logs', () => {
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('User saved');
    cy.task('queryDB', "SELECT a.id FROM #__action_logs a, #__contact_details c WHERE a.extension = 'com_contact.contact' AND a.item_id = c.id AND c.email_to = 'test@example.com'")
      .then((logs) => expect(logs).to.have.length(1));
  });
});
