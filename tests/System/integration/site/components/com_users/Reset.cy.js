/**
 * Requests a password reset for the given email address and returns the verification code from the sent mail.
 *
 * @param {string} email The email address
 *
 * @returns string
 */
function requestResetToken(email) {
  cy.visit('/index.php?option=com_users&view=reset');
  cy.get('#jform_email').type(email);
  cy.get('.controls > .btn').click();
  cy.checkForSystemMessage('If the email address you entered is registered on this site you will shortly receive an email with a link to reset the password for your account.');

  return cy.task('getMails').then((mails) => {
    expect(mails.length).to.equal(1);

    return mails[0].body.match(/verification code is ([0-9a-f]{32})/)[1];
  });
}

/**
 * Submits the verification code in the confirm step of the password reset.
 *
 * @param {string} username The username
 * @param {string} token    The verification code
 */
function confirmResetToken(username, token) {
  cy.visit('/index.php?option=com_users&view=reset&layout=confirm');
  cy.get('#jform_username').clear().type(username);
  cy.get('#jform_token').clear().type(token);
  cy.get('.controls > .btn').click();
}

/**
 * Returns the activation and password reset columns of the user with the given email address.
 *
 * @param {string} email The email address
 *
 * @returns Object
 */
function getResetColumns(email) {
  return cy.task('queryDB', `SELECT \`activation\`, \`resetToken\`, \`resetTokenTime\` FROM #__users WHERE \`email\` = '${email}'`)
    .then((rows) => rows[0]);
}

describe('Test in frontend that the users reset view', () => {
  beforeEach(() => cy.task('clearEmails'));

  it('can send a reset email for a test user without a menu item', () => {
    cy.db_createUser({ email: 'test@example.com' })
      .then(() => {
        cy.visit('/index.php?option=com_users&view=reset');
        cy.get('#jform_email').type('test@example.com');
        cy.get('.controls > .btn').click();

        cy.task('getMails').then((mails) => {
          cy.checkForSystemMessage('If the email address you entered is registered on this site you will shortly receive an email with a link to reset the password for your account.');

          expect(mails.length).to.equal(1);
          cy.wrap(mails[0].body).should('have.string', 'To reset your password, you will need to submit this verification code');
          cy.wrap(mails[0].body).should('have.string', '/component/users/reset');
          cy.wrap(mails[0].sender).should('equal', Cypress.expose('email'));
          cy.wrap(mails[0].receivers).should('have.property', 'test@example.com');
        });
      });
  });

  it('can send a reset email for a test user in a menu item', () => {
    cy.db_createUser({ email: 'test@example.com' })
      .then(() => cy.db_createMenuItem({
        title: 'Automated test reset', alias: 'test-reset', path: 'test-reset', link: 'index.php?option=com_users&view=reset',
      }))
      .then(() => {
        cy.visit('/');
        cy.get('a:contains(Automated test reset)').click();
        cy.get('#jform_email').type('test@example.com');
        cy.get('.controls > .btn').click();

        cy.task('getMails').then((mails) => {
          cy.checkForSystemMessage('If the email address you entered is registered on this site you will shortly receive an email with a link to reset the password for your account.');

          expect(mails.length).to.equal(1);
          cy.wrap(mails[0].body).should('have.string', 'To reset your password, you will need to submit this verification code');
          cy.wrap(mails[0].body).should('have.string', '/test-reset');
          cy.wrap(mails[0].sender).should('equal', Cypress.expose('email'));
          cy.wrap(mails[0].receivers).should('have.property', 'test@example.com');
        });
      });
  });

  it('can not send a reset email for a user which is not registered', () => {
    cy.visit('/index.php?option=com_users&view=reset');
    cy.get('#jform_email').type('test@example.com');
    cy.get('.controls > .btn').click();

    cy.task('getMails').then((mails) => {
      cy.checkForSystemMessage('If the email address you entered is registered on this site you will shortly receive an email with a link to reset the password for your account.');

      expect(mails.length).to.equal(0);
    });
  });

  it('keeps the account activated when a reset is requested', () => {
    cy.db_createUser({ email: 'test@example.com' })
      .then(() => requestResetToken('test@example.com'))
      .then(() => getResetColumns('test@example.com'))
      .then((user) => {
        expect(user.activation).to.equal('');
        expect(user.resetToken).to.not.equal('');
        expect(user.resetTokenTime).to.not.equal(null);
      });
  });

  it('can reset the password with the verification code', () => {
    cy.db_createUser({ email: 'test@example.com' })
      .then(() => requestResetToken('test@example.com'))
      .then((token) => {
        confirmResetToken('test', token);
        cy.get('#jform_password1').type(`${Cypress.expose('password')}-reset`);
        cy.get('#jform_password2').type(`${Cypress.expose('password')}-reset`);
        cy.get('.controls > .btn').click();

        cy.checkForSystemMessage('Reset password successful. You may now login to the site.');
        getResetColumns('test@example.com').then((user) => {
          expect(user.activation).to.equal('');
          expect(user.resetToken).to.equal('');
          expect(user.resetTokenTime).to.equal(null);
        });
      });
  });

  it('can not use an expired verification code', () => {
    cy.db_createUser({ email: 'test@example.com' })
      .then(() => requestResetToken('test@example.com'))
      .then((token) => {
        cy.task('queryDB', "UPDATE #__users SET `resetTokenTime` = '2020-01-01 00:00:00' WHERE `email` = 'test@example.com'");
        confirmResetToken('test', token);

        cy.checkForSystemMessage('The verification code has expired. Please request a new password reset.');
        getResetColumns('test@example.com').then((user) => {
          expect(user.resetToken).to.equal('');
          expect(user.resetTokenTime).to.equal(null);
        });
      });
  });

  it('removes a pending reset when the user logs in', () => {
    cy.db_createUser({ email: 'test@example.com' })
      .then(() => requestResetToken('test@example.com'))
      .then(() => {
        cy.doFrontendLogin('test', 'test', false);

        getResetColumns('test@example.com').then((user) => {
          expect(user.resetToken).to.equal('');
          expect(user.resetTokenTime).to.equal(null);
        });
      });
  });

  it('can show the profile page when logged in', () => {
    cy.doFrontendLogin();
    cy.visit('/index.php?option=com_users&view=reset');
    cy.get('#users-profile-core').should('contain.text', 'Profile');
  });
});
