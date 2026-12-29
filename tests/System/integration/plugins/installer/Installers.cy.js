describe('Test that the installer plugins', () => {
  [
    { plugin: 'folder', tab: 'Install from Folder', legend: 'Install from Folder' },
    { plugin: 'package', tab: 'Upload Package File', legend: 'Upload & Install Joomla Extension' },
    { plugin: 'web', tab: 'Install from Web', legend: 'Install from Web' },
  ].forEach(({ plugin, tab, legend }) => {
    it(`${plugin} installer is shown in extension installer`, () => {
      cy.doAdministratorLogin();
      cy.visit('/administrator/index.php?option=com_installer&view=install');
      cy.get(`button[role="tab"]:contains(${tab})`).click();

      cy.contains('legend', legend);
    });
  });
});
