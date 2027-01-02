describe('Test that console command config', () => {
  it('can set sitename', () => {
    cy.task('executeCli', { args: ['config:set', `sitename="${Cypress.expose('sitename')}"`] })
      .its('stdout')
      .should('contain', '[OK] Configuration set');
  });

  it('can not set invalid database name', () => {
    cy.task('executeCli', { args: ['config:set', 'db=invalid'], failOnNonZeroExit: false }).then((result) => {
      cy.wrap(result).its('exitCode')
        .should('equal', 4);
      cy.wrap(result).its('stdout')
        .should('contain', '[ERROR] Cannot connect to database');
    });
  });
});

describe('Test CLI command config:get', () => {
  it('can get all configuration options', () => {
    cy.task('executeCli', { args: ['config:get'] })
      .then((result) => {
        expect(result.stdout).to.contain('Option');
        expect(result.stdout).to.contain('Value');
        expect(result.stdout).to.contain('sitename');
        expect(result.stdout).to.contain(Cypress.expose('sitename'));
        expect(result.stdout).to.contain('dbtype');
      });
  });

  it('can get database configuration group', () => {
    cy.task('executeCli', { args: ['config:get', '--group=db'] })
      .then((result) => {
        // Check output contains expected database configuration options
        expect(result.stdout).to.contain('dbtype');
        expect(result.stdout).to.contain('host');
        expect(result.stdout).to.contain('user');
        expect(result.stdout).to.contain('password');
        expect(result.stdout).to.contain('dbprefix');
        expect(result.stdout).to.contain('dbencryption');
        expect(result.stdout).to.contain('dbsslverifyservercert');
        // Check for specific values
        expect(result.stdout.toLowerCase()).to.contain(Cypress.expose('db_type').toLowerCase());
        expect(result.stdout).to.contain('root');
        expect(result.stdout).to.contain(Cypress.expose('db_name'));
      });
  });

  it('can get mail configuration group', () => {
    cy.task('executeCli', { args: ['config:get', '--group=mail'] })
      .then((result) => {
        // Check output contains expected mail configuration options
        expect(result.stdout).to.contain('mailonline');
        expect(result.stdout).to.contain('mailer');
        expect(result.stdout).to.contain('mailfrom');
        expect(result.stdout).to.contain('sendmail');
        expect(result.stdout).to.contain('smtpauth');
        expect(result.stdout).to.contain('smtpuser');
        expect(result.stdout).to.contain('smtppass');
        expect(result.stdout).to.contain('smtphost');
        expect(result.stdout).to.contain('smtpsecure');
        expect(result.stdout).to.contain('smtpport');
      });
  });

  it('can get session configuration group', () => {
    cy.task('executeCli', { args: ['config:get', '--group=session'] })
      .then((result) => {
        // Check output contains expected session configuration options
        expect(result.stdout).to.contain('session_handler');
        expect(result.stdout).to.contain('shared_session');
        expect(result.stdout).to.contain('session_metadata');

        // Check for specific values
        expect(result.stdout).to.contain('database');
        expect(result.stdout).to.contain('false');
      });
  });

  it('get error for non existent configuration group', () => {
    cy.task('executeCli', { args: ['config:get', '--group=test'], failOnNonZeroExit: false })
      .then((result) => {
        expect(result.exitCode).to.equal(1);
        expect(result.stdout).to.contain('[ERROR] Group *test* not found');
      });
  });
});
