describe('Test in backend that the module form', () => {
  beforeEach(() => {
    cy.doAdministratorLogin();
    // Clear the filter
    cy.visit('/administrator/index.php?option=com_modules&filter=');
  });
  afterEach(() => {
    cy.task('queryDB', "DELETE FROM #__modules WHERE title = 'Test module'");
    cy.task('queryDB', "DELETE FROM #__assets WHERE name LIKE 'com_modules.module.%' AND title LIKE 'Test module%'");
  });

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

  it('keeps the ordering when a module is saved without changes', () => {
    cy.db_createModule({ title: 'Test module first', module: 'mod_custom', position: 'test-ordering', ordering: 2 });
    cy.db_createModule({ title: 'Test module second', module: 'mod_custom', position: 'test-ordering', ordering: 3 });
    cy.db_createModule({ title: 'Test module third', module: 'mod_custom', position: 'test-ordering', ordering: 4 }).then((id) => {
      cy.visit(`/administrator/index.php?option=com_modules&task=module.edit&id=${id}`);
      // The list is loaded with an AJAX request
      cy.get('joomla-field-module-order select').should('exist');
      cy.clickToolbarButton('Save & Close');

      cy.checkForSystemMessage('Module saved');
      cy.task('queryDB', `SELECT title FROM #__modules WHERE id = ${id} AND ordering = 4`).should('have.length', 1);
    });
  });

  it('does not move a module with the ordering 0 to the end when it is saved without changes', () => {
    cy.db_createModule({ title: 'Test module second', module: 'mod_custom', position: 'test-ordering', ordering: 1 });
    cy.db_createModule({ title: 'Test module third', module: 'mod_custom', position: 'test-ordering', ordering: 2 });
    cy.db_createModule({ title: 'Test module first', module: 'mod_custom', position: 'test-ordering', ordering: 0 }).then((id) => {
      cy.visit(`/administrator/index.php?option=com_modules&task=module.edit&id=${id}`);
      cy.get('joomla-field-module-order select').should('exist');
      cy.clickToolbarButton('Save & Close');

      cy.checkForSystemMessage('Module saved');
      cy.task('queryDB', `SELECT title FROM #__modules WHERE id = ${id} AND ordering = 1`).should('have.length', 1);
    });
  });

  it('can move a module when all modules have the same ordering', () => {
    cy.db_createModule({ title: 'Test module other', module: 'mod_custom', position: 'test-ordering', ordering: 1 });
    cy.db_createModule({ title: 'Test module another', module: 'mod_custom', position: 'test-ordering', ordering: 1 });
    cy.db_createModule({ title: 'Test module moved', module: 'mod_custom', position: 'test-ordering', ordering: 1 }).then((id) => {
      cy.visit(`/administrator/index.php?option=com_modules&task=module.edit&id=${id}`);
      // The database decides which module is listed first, so select the last one of the other modules
      cy.get('joomla-field-module-order option').not(':contains("Test module moved")').last()
        .then((option) => cy.get('joomla-field-module-order select').select(option.index()));
      cy.clickToolbarButton('Save & Close');

      cy.checkForSystemMessage('Module saved');
      cy.task('queryDB', `SELECT title FROM #__modules WHERE id = ${id} AND ordering > 1`).should('have.length', 1);
    });
  });
});
