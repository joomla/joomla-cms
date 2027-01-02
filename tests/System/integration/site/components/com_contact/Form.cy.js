describe('Test in frontend that the contact form view', () => {
  let contactRules = null;

  afterEach(() => {
    cy.task('queryDB', 'DELETE FROM #__contact_details');

    if (contactRules !== null) {
      cy.task('queryDB', `UPDATE #__assets SET rules = '${contactRules}' WHERE name = 'com_contact'`);
      contactRules = null;
    }
  });

  it('can create a contact through a form', () => {
    cy.doFrontendLogin();
    cy.visit('/index.php?option=com_contact&view=form&layout=edit');
    cy.get('#jform_name').type('test contact 1');
    cy.get('.mb-2 > .btn-primary').click();

    cy.task('queryDB', 'SELECT catid FROM #__contact_details WHERE name = \'test contact 1\'').then((id) => {
      cy.visit(`/index.php?option=com_contact&view=category&id=${id[0].catid}`);

      cy.contains('test contact 1').should('exist');
    });
  });

  it('can send an email on contact form submission ', () => {
    cy.task('clearEmails');
    cy.db_getUserId().then((id) => cy.db_createContact({ name: 'test contact', user_id: id }))
      .then((contact) => {
        cy.visit(`/index.php?option=com_contact&view=contact&id=${contact.id}`);
        cy.get('#jform_contact_name').type('Test User');
        cy.get('#jform_contact_email').type('testuser@example.com');
        cy.get('#jform_contact_emailmsg').type('Test Subject');
        cy.get('#jform_contact_message').type('Test message content');
        cy.get('button.btn.btn-primary.validate[type="submit"]').click();

        cy.task('getMails').then((mails) => {
          expect(mails.length).to.be.greaterThan(0);
          cy.wrap(mails[0].body).should('contain', 'Test message content');
        });
      });
  });

  it('can redirect a guest to the login', () => {
    cy.visit('/index.php?option=com_contact&view=form&layout=edit');

    cy.contains('Please login first').should('exist');
    cy.get('#username').should('exist');
  });

  it('can return a guest to the form after the login', () => {
    cy.visit('/index.php?option=com_contact&view=form&layout=edit');
    cy.get('#username').type(Cypress.expose('username'));
    cy.get('#password').type(Cypress.expose('password'));
    cy.get('.controls > button[type="submit"].btn').click();

    cy.get('#jform_name').should('exist');
  });

  it('can deny a guest a JSON request to the form', () => {
    cy.request({ url: '/index.php?option=com_contact&view=form&layout=edit&format=json', failOnStatusCode: false })
      .its('status').should('equal', 403);
  });

  it('can redirect a guest from the linked contact to the login', () => {
    cy.visit('/index.php?option=com_contact&view=form&layout=linkedcontact');

    cy.get('#username').should('exist');
  });

  it('can open the form of the linked contact', () => {
    cy.doFrontendLogin();
    cy.db_getUserId().then((id) => cy.db_createContact({ name: 'test contact', user_id: id }));
    cy.visit('/index.php?option=com_contact&view=form&layout=linkedcontact');

    cy.get('#jform_name').should('have.value', 'test contact');
  });

  it('can return to the contact page after saving the linked contact', () => {
    cy.doFrontendLogin();
    cy.db_getUserId().then((id) => cy.db_createContact({ name: 'test contact', user_id: id }));
    cy.visit('/index.php?option=com_contact&view=form&layout=linkedcontact');
    cy.get('#jform_name').clear().type('test contact changed');
    cy.get('.mb-2 > .btn-primary').click();

    cy.get('.contact').should('contain.text', 'test contact changed');
  });

  it('can list the linked contacts', () => {
    cy.doFrontendLogin();
    cy.db_getUserId().then((id) => {
      cy.db_createContact({ name: 'test contact 1', alias: 'test-contact-1', user_id: id });
      cy.db_createContact({ name: 'test contact 2', alias: 'test-contact-2', user_id: id });
    });
    cy.visit('/index.php?option=com_contact&view=form&layout=linkedcontact');

    cy.get('.com-contact-linkedcontact a').should('have.length', 2);
    cy.contains('a', 'test contact 1').click();
    cy.get('#jform_name').should('have.value', 'test contact 1');
  });

  it('can show a message without a linked contact', () => {
    cy.doFrontendLogin();
    cy.visit('/index.php?option=com_contact&view=form&layout=linkedcontact');

    cy.contains('There is no contact linked to your user account.').should('exist');
  });

  it('can show a linked contact without permission as not editable', () => {
    cy.db_createUser({ username: 'test' })
      .then((id) => cy.db_createContact({ name: 'test contact', user_id: id }));
    cy.doFrontendLogin('test', 'test', false);
    cy.visit('/index.php?option=com_contact&view=form&layout=linkedcontact');

    cy.get('.com-contact-linkedcontact').should('contain.text', 'test contact');
    cy.contains('You are not allowed to edit this contact.').should('exist');
  });

  it('can open the form of the own linked contact with edit own', () => {
    cy.api_setAssetRules('com_contact', { 'core.edit.own': { 2: 1 } }).then((previous) => {
      contactRules = previous;
    });
    cy.db_createUser({ username: 'test' })
      .then((id) => cy.db_createContact({ name: 'test contact', user_id: id, created_by: id }));
    cy.doFrontendLogin('test', 'test', false);
    cy.visit('/index.php?option=com_contact&view=form&layout=linkedcontact');

    cy.get('#jform_name').should('have.value', 'test contact');
  });
});
