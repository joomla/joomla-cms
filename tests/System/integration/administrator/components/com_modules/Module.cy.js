describe('Test in backend that the module form', () => {
  beforeEach(() => {
    cy.doAdministratorLogin();
    // Clear the filter
    cy.visit('/administrator/index.php?option=com_modules&filter=');
  });
  afterEach(() => cy.task('queryDB', "DELETE FROM #__modules WHERE title = 'Test module'"));

  it('can create a module', () => {
    cy.visit('/administrator/index.php?option=com_modules&task=module.add&client_id=0&eid=44');
    cy.get('#jform_title').clear().type('Test module');
    cy.clickToolbarButton('Save & Close');

    cy.checkForSystemMessage('Module saved');
    cy.contains('Test module');
  });

  it('can edit a module', () => {
    cy.db_createModule({ title: 'Test module', module: 'mod_custom' }).then((id) => {
      cy.visit(`/administrator/index.php?option=com_modules&task=module.edit&id=${id}`);
      cy.get('#jform_title').clear().type('Test module edited');
      cy.clickToolbarButton('Save & Close');

      cy.contains('Test module edited');
    });
  });

  it('keeps the stored module and client when the readonly fields are changed', () => {
    cy.db_createModule({ title: 'Test module', module: 'mod_custom' }).then((id) => {
      cy.visit(`/administrator/index.php?option=com_modules&task=module.edit&id=${id}`);
      cy.get('#jform_module').invoke('val', 'mod_menu');
      cy.get('#jform_client_id').invoke('val', '1');
      cy.clickToolbarButton('Save & Close');

      cy.checkForSystemMessage('Module saved');
      cy.task('queryDB', `SELECT module, client_id FROM #__modules WHERE id = ${id}`)
        .should((rows) => {
          expect(rows[0].module).to.eq('mod_custom');
          expect(Number(rows[0].client_id)).to.eq(0);
        });
    });
  });
});
