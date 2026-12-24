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

  it('keeps the ordering when a module is saved', () => {
    cy.db_createModule({ title: 'Test module first', module: 'mod_custom', position: 'test-ordering', ordering: 2 });
    cy.db_createModule({ title: 'Test module second', module: 'mod_custom', position: 'test-ordering', ordering: 3 });
    cy.db_createModule({ title: 'Test module third', module: 'mod_custom', position: 'test-ordering', ordering: 4 }).then((id) => {
      cy.visit(`/administrator/index.php?option=com_modules&task=module.edit&id=${id}`);
      // The list is loaded with an AJAX request
      cy.get('joomla-field-module-order select').should('exist');
      cy.get('#jform_title').clear().type('Test module third edited');
      cy.clickToolbarButton('Save & Close');

      cy.checkForSystemMessage('Module saved');
      cy.task('queryDB', `SELECT title FROM #__modules WHERE id = ${id} AND ordering = 4`).should('have.length', 1);
    });
  });

  it('can move the last module to the first place', () => {
    cy.db_createModule({ title: 'Test module first', module: 'mod_custom', position: 'test-ordering', ordering: 2 });
    cy.db_createModule({ title: 'Test module second', module: 'mod_custom', position: 'test-ordering', ordering: 3 });
    cy.db_createModule({ title: 'Test module third', module: 'mod_custom', position: 'test-ordering', ordering: 4 }).then((id) => {
      cy.visit(`/administrator/index.php?option=com_modules&task=module.edit&id=${id}`);
      cy.get('joomla-field-module-order select').select(0);
      cy.clickToolbarButton('Save & Close');

      cy.checkForSystemMessage('Module saved');
      cy.task('queryDB', `SELECT title FROM #__modules WHERE id = ${id} AND ordering < 2`).should('have.length', 1);
    });
  });

  it('can move the first module to the second place', () => {
    cy.db_createModule({ title: 'Test module second', module: 'mod_custom', position: 'test-ordering', ordering: 3 });
    cy.db_createModule({ title: 'Test module third', module: 'mod_custom', position: 'test-ordering', ordering: 4 });
    cy.db_createModule({ title: 'Test module first', module: 'mod_custom', position: 'test-ordering', ordering: 2 }).then((id) => {
      cy.visit(`/administrator/index.php?option=com_modules&task=module.edit&id=${id}`);
      cy.get('joomla-field-module-order select').select(1);
      cy.clickToolbarButton('Save & Close');

      cy.checkForSystemMessage('Module saved');
      cy.task('queryDB', `SELECT title FROM #__modules WHERE id = ${id} AND ordering > 3`).should('have.length', 1);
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

  it('can move a module behind other modules with the same ordering', () => {
    cy.db_createModule({ title: 'Test module second', module: 'mod_custom', position: 'test-ordering', ordering: 2 });
    cy.db_createModule({ title: 'Test module third', module: 'mod_custom', position: 'test-ordering', ordering: 2 });
    cy.db_createModule({ title: 'Test module first', module: 'mod_custom', position: 'test-ordering', ordering: 1 }).then((id) => {
      cy.visit(`/administrator/index.php?option=com_modules&task=module.edit&id=${id}`);
      cy.get('joomla-field-module-order select').select(2);
      cy.clickToolbarButton('Save & Close');

      cy.checkForSystemMessage('Module saved');
      cy.task('queryDB', `SELECT title FROM #__modules WHERE id = ${id} AND ordering > 2`).should('have.length', 1);
    });
  });
});
