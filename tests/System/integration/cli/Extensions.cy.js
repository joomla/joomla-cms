describe('Test that console command extension', () => {
  // The tests depend on their order: the extension is disabled first and enabled again afterwards
  it('can disable an extension', () => {
    cy.task('executeCli', { args: ['extension:disable', '1'] })
      .its('stdout')
      .should('contain', '[OK] Component with ID of 1 com_wrapper disabled');
  });

  it('cannot disable a non existent extension', () => {
    cy.task('executeCli', { args: ['extension:disable', '2025'], failOnNonZeroExit: false })
      .its('stdout')
      .should('contain', '[ERROR] Extension with ID of 2025 not found');
  });

  it('can enable an extension', () => {
    cy.task('executeCli', { args: ['extension:enable', '1'] })
      .its('stdout')
      .should('contain', '[OK] Component with ID of 1 com_wrapper enabled');
  });

  it('cannot enable a non existent extension', () => {
    cy.task('executeCli', { args: ['extension:enable', '2025'], failOnNonZeroExit: false })
      .its('stdout')
      .should('contain', '[ERROR] Extension with ID of 2025 not found');
  });
});
