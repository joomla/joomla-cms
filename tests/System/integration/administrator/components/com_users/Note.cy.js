describe('Test in backend that the user note form', () => {
  beforeEach(() => cy.doAdministratorLogin());
  afterEach(() => cy.task('queryDB', "DELETE FROM #__user_notes WHERE subject = 'Test note fractional category'"));

  it('does not save a note with a fractional category id', () => {
    cy.visit('/administrator/index.php?option=com_users&task=note.add');
    cy.get('#jform_subject').type('Test note fractional category');

    // Submit a crafted request, as the category field only offers integer ids
    cy.get('#jform_catid_id').invoke('val', '1.6');
    cy.window().then((win) => {
      win.Joomla.submitform('note.save', win.document.getElementById('note-form'));
    });

    cy.checkForSystemMessage('Save not permitted.');
    cy.task('queryDB', "SELECT id FROM #__user_notes WHERE subject = 'Test note fractional category'").should('have.length', 0);
  });
});
