describe('Test that console command scheduler', () => {
  it('can list scheduled tasks', () => {
    cy.exec(`php ${Cypress.expose('cmsPath')}/cli/joomla.php scheduler:list`)
      .its('stdout')
      .should('contain', 'Rotate Logs');
  });

  it('can update scheduled task state', () => {
    cy.exec(`php ${Cypress.expose('cmsPath')}/cli/joomla.php scheduler:state --id=1 --state=1 -n`)
      .its('stdout')
      .should('contain', 'Task ID 1 enabled.');
  });

  it('cannot update state of non-existent task', () => {
    cy.exec(`php ${Cypress.expose('cmsPath')}/cli/joomla.php scheduler:state --id=123 --state=1 -n`, { failOnNonZeroExit: false })
      .its('stdout')
      .should('contain', "Task ID '123' does not exist!");
  });

  it('cannot update to non-existent state for a task', () => {
    cy.exec(`php ${Cypress.expose('cmsPath')}/cli/joomla.php scheduler:state --id=1 --state=123 -n`, { failOnNonZeroExit: false })
      .its('stdout')
      .should('contain', 'Invalid state passed!');
  });

  it('can run a task', () => {
    cy.exec(`php ${Cypress.expose('cmsPath')}/cli/joomla.php scheduler:run --id=1`)
      .its('stdout')
      .should('contain', 'Task#01 \'Rotate Logs\' processed in');
  });

  it('cannot run a non existent task', () => {
    cy.exec(`php ${Cypress.expose('cmsPath')}/cli/joomla.php scheduler:run --id=123`, { failOnNonZeroExit: false })
      .its('stdout')
      .should('contain', 'No matching task found!');
  });

  it('cannot run a not due task', () => {
    cy.exec(`php ${Cypress.expose('cmsPath')}/cli/joomla.php scheduler:run`, { failOnNonZeroExit: false })
      .its('stdout')
      .should('contain', 'No tasks due!');
  });

  it('sends a translated private message email when a task notifies the super users', () => {
    cy.task('clearEmails');
    cy.db_createUser({ name: 'test user', username: 'test', email: 'test@example.com' })
      .then((userId) => cy.db_createPrivacyConsent({ user_id: userId, state: 1 }));
    cy.db_createSchedulerTask({
      title: 'Test consent task',
      type: 'privacy.consent',
      execution_rules: { 'rule-type': 'manual' },
      cron_rules: { type: 'manual', exp: '' },
      params: { consentexpiration: 365, remind: 30 },
    }).then((task) => {
      cy.exec(`php ${Cypress.expose('cmsPath')}/cli/joomla.php scheduler:run --id=${task.id}`)
        .its('stdout')
        .should('contain', 'Test consent task');
      cy.task('getMails').then((mails) => {
        const subjects = mails.map((mail) => mail.headers.subject);
        const bodies = mails.map((mail) => mail.body).join();

        cy.wrap(subjects).should('include', `[${Cypress.expose('sitename')}] - Privacy Consent Expired`);
        cy.wrap(bodies).should('contain', 'Privacy consent has expired for test.');
        cy.wrap(bodies).should('not.contain', 'COM_MESSAGES_NEW_MESSAGE');
      });
    });
  });
});
