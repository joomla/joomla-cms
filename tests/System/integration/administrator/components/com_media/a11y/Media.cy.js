describe('Test that focus is reset when modals are closed', () => {
  beforeEach(() => {
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php?option=com_media&path=local-images:/');
  });

  it('when Create New Folder modal is closed', () => {
    cy.get('joomla-toolbar-button').contains('Create New Folder').type('{enter}');
    cy.focused().should('match', '#folder').type('{esc}');
    cy.focused().should('contain', 'Create New Folder');
  });

  it('when Delete modal is closed', () => {
    cy.get('[aria-label="Toggle select all"]').should('be.visible').click();
    cy.get('#mediaDelete').click();
    cy.focused().should('contain', 'Cancel').type('{esc}');
    cy.focused().should('have.id', 'mediaDelete');
  });

  it('when Info drawer is closed', () => {
    cy.get('[aria-label="Toggle item info"]').should('be.visible').click();
    cy.get('#mediaDelete').click();
    cy.focused().should('contain', 'Cancel').type('{esc}');
    cy.focused().should('have.id', 'mediaDelete');
  });
});

['light', 'dark'].forEach((theme) => {
  describe(`Test that the Media manager has no detectable a11y violations - ${theme} mode`, () => {
    beforeEach(() => {
      cy.doAdministratorLogin();
      cy.setCookie('userColorScheme', theme);
      cy.visit('/administrator/index.php?option=com_media&path=local-images:/');
    });

    it('in Media initial view', () => {
      cy.get('[aria-label="Change Ordering"]').should('be.visible').click();
      cy.runAccessibilityScan(theme, '#content');
    });

    it('when Create new folder is clicked', () => {
      cy.get('joomla-toolbar-button').contains('Create New Folder').should('be.visible').click();
      cy.runAccessibilityScan(theme, '.modal-content');
    });

    it('when Select all is checked on default view', () => {
      cy.get('body').then(($body) => {
        if ($body.find('.media-browser-grid').length > 0) {
          cy.get('.media-browser-grid').should('be.visible');
        } else {
          cy.get('.media-browser-table').should('be.visible');
        }
      });
      cy.get('[aria-label="Toggle select all"]').should('be.visible').click();
      cy.runAccessibilityScan(theme, '#content');
    });

    it('when Select all is checked after view is changed', () => {
      cy.get('[aria-label="Toggle between grid and table views"]').should('be.visible').click();
      cy.get('[aria-label="Toggle select all"]').should('be.visible').click();
      cy.runAccessibilityScan(theme, '#content');
    });

    it('when Info drawer is opened', () => {
      cy.get('[aria-label="Toggle item info"]').should('be.visible').click();
      cy.get('.media-infobar').should('be.visible');
      cy.runAccessibilityScan(theme, '.media-infobar');
    });

    it('when Manage Item menu is opened', () => {
      cy.get('body').then(($body) => {
        if (!$body.find('.media-browser-grid').length > 0) {
          cy.get('[aria-label="Toggle between grid and table views"]').should('be.visible').click();
        }
      });
      cy.get('[aria-label="Manage item: banners"]').click();
      cy.runAccessibilityScan(theme, '.media-browser-actions-list');
    });
  });
});
