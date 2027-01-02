describe('Test that console command list extensions', () => {
  [
    ['component', 'com_admin'],
    ['file', 'files_joomla'],
    ['language', 'English (en-GB)'],
    ['library', 'lib_joomla'],
    ['module', 'mod_custom'],
    ['package', 'English (en-GB) Language Pack'],
    ['plugin', 'plg_authentication_joomla'],
    ['template', 'cassiopeia'],
  ].forEach(([type, expected]) => {
    it(`can list extensions by type ${type}`, () => {
      cy.task('executeCli', { args: ['extension:list', `--type=${type}`] })
        .its('stdout')
        .should('contain', expected);
    });
  });
});
