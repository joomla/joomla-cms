describe('Test that console command cache', () => {
  it('can clean cache', () => {
    const cachedFile = Cypress.expose('cmsPath') + 'administrator/cache/test.txt';
    cy.task('writeRelativeFile', { path: 'administrator/cache/test.txt', content: 'test delete file from cache', mode: 0o666 });
    cy.task('executeCli', { args: ['cache:clean'] })
      .its('stdout')
      .should('contain', 'Cache cleaned');
    cy.readFile(cachedFile).should('not.exist');
  });
});

describe('Test that console command session', () => {
  [
    { name: 'garbage collection', command: 'session:gc', expected: 'Garbage collection completed' },
    { name: 'metadata garbage collection', command: 'session:metadata:gc', expected: 'Metadata garbage collection completed' },
  ].forEach(({ name, command, expected }) => {
    it(`can ${name}`, () => {
      cy.task('executeCli', { args: [command] })
        .its('stdout')
        .should('contain', expected);
    });
  });
});

describe('Test that console command site', () => {
  // The tests depend on their order: the site is set down first and up again afterwards
  it('can set the site down', () => {
    cy.task('executeCli', { args: ['site:down'] })
      .its('stdout')
      .should('contain', 'Website is now offline');
  });
  it('can set the site up', () => {
    cy.task('executeCli', { args: ['site:up'] })
      .its('stdout')
      .should('contain', 'Website is now online');
  });
});

describe('Test that console command check extensions update', () => {
  it('can check update', () => {
    cy.task('executeCli', { args: ['update:extensions:check'] })
      .its('stdout')
      .should('contain', 'There are no updates available');
  });
});

describe('Test that console command finder', () => {
  it('can index content', () => {
    cy.task('executeCli', { args: ['finder:index'] })
      .its('stdout')
      .should('contain', 'Total Processing Time');
  });
  it('can purge and index content', () => {
    cy.task('executeCli', { args: ['finder:index', 'purge'] })
      .its('stdout')
      .should('contain', 'Clear index')
      .should('contain', 'Total Processing Time');
  });
});
