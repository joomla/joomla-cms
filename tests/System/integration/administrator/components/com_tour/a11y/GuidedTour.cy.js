['light', 'dark'].forEach((theme) => {
  describe(`Test that guided tour has no detectable a11y violations - ${theme} mode`, () => {
    beforeEach(() => {
      cy.doAdministratorLogin();
      cy.setCookie('userColorScheme', theme);
      cy.visit('/administrator/index.php');
      cy.contains('Take a Tour').should('be.visible').click();
      cy.contains('Welcome to Joomla!').should('be.visible').click();
    });

    it('when tour starts', () => {
      cy.get('[data-shepherd-step-id="tourinfo"]').should('be.visible');
      cy.runAccessibilityScan(theme, '[data-shepherd-step-id="tourinfo"]');
    });
  });
});

describe('Test with keyboard navigation', () => {
  beforeEach(() => {
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php');
    cy.contains('Take a Tour').should('be.visible').click();
  });

  it('in How to create menus tour', () => {
    cy.contains('How to create articles').should('be.visible').click();

    // Step 1
    cy.focused().should('have.attr', 'data-shepherd-step-id', 'tourinfo');
    cy.press('Tab');
    cy.focused().should('have.attr', 'aria-label', 'Cancel');
    cy.press('Tab');
    cy.focused().should('have.class', 'shepherd-button').and('contain', 'Start').type('{enter}');

    // Step 2
    cy.focused().should('have.attr', 'data-shepherd-step-id', '1');
    cy.press('Tab');
    cy.focused().should('have.attr', 'aria-label', 'Cancel');
    cy.press('Tab');
    cy.get('#toolbar-new').should('be.visible');
    cy.focused().should('contain', 'New').type('{enter}');

    // Step 3
    cy.focused().should('have.attr', 'data-shepherd-step-id', '2');
    cy.press('Tab');
    cy.press('Tab');
    cy.focused().should('have.id', 'jform_title').type('My Menu Title');
    cy.press('Tab');
    cy.get('.step-next-button-2').should('be.visible');
    cy.focused().should('have.class', 'step-next-button-2').type('{enter}');

    // Step 4
    cy.focused().should('have.attr', 'data-shepherd-step-id', '3');
    cy.press('Tab');
    cy.press('Tab');
    cy.focused().should('have.id', 'jform_menutype').type('My Menu Name');
    cy.press('Tab');
    cy.get('.step-next-button-3').should('be.visible');
    cy.focused().should('have.class', 'step-next-button-3').type('{enter}');

    // Step 5
    cy.focused().should('have.attr', 'data-shepherd-step-id', '4');
    cy.press('Tab');
    cy.press('Tab');
    cy.focused().should('have.id', 'jform_menudescription').type('My Description');
    cy.press('Tab');
    cy.get('.step-next-button-4').should('be.visible');
    cy.focused().should('have.class', 'step-next-button-4').type('{enter}');

    // Step 6
    cy.focused().should('have.attr', 'data-shepherd-step-id', '5');
    cy.press('Tab');
    cy.press('Tab');
    cy.focused().should('contain', 'Save & Close').type('{enter}');

    // Step 6
    cy.focused().should('have.attr', 'data-shepherd-step-id', '6');
    cy.press('Tab');
    cy.press('Tab');
    cy.focused().should('contain', 'Complete').type('{enter');
    cy.get('[role="dialog"]').should('not.exist');
  });

  it('in Welcome to Joomla! tour', () => {
    cy.contains('Welcome to Joomla!').should('be.visible').click();

    // Step 1
    cy.focused().should('have.attr', 'data-shepherd-step-id', 'tourinfo');
    cy.press('Tab');
    cy.focused().should('have.attr', 'aria-label', 'Cancel');
    cy.press('Tab');
    cy.focused().should('have.class', 'shepherd-button').and('contain', 'Start').type('{enter}');

    // Step 2 - 5
    for (let i = 0; i < 4; i++) {
      cy.focused().should('have.attr', 'data-shepherd-step-id', i + 1);
      cy.press('Tab');
      cy.focused().should('have.attr', 'aria-label', 'Cancel');
      cy.press('Tab');
      cy.focused().should('have.class', 'shepherd-button').and('contain', 'Back');
      cy.press('Tab');
      cy.focused().should('have.class', `step-next-button-${i + 1}`).type('{enter}');
    };

    // Step 6/Complete
    cy.focused().should('have.attr', 'data-shepherd-step-id', '5');
    cy.press('Tab');
    cy.focused().should('have.attr', 'aria-label', 'Cancel');
    cy.press('Tab');
    cy.focused().should('contain', 'Back');
    cy.press('Tab');
    cy.focused().should('have.class', 'shepherd-button').and('contain', 'Complete').type('{enter}');
    cy.get('[role="dialog"]').should('not.exist');
  });

  it('that tour can be dismissed with Cancel button', () => {
    cy.contains('Welcome to Joomla!').should('be.visible').click();
    cy.focused().should('have.attr', 'data-shepherd-step-id', 'tourinfo');
    cy.press('Tab');
    cy.focused().should('have.attr', 'aria-label', 'Cancel').type('{enter}');
    cy.get('[role="dialog"]').should('not.exist');
  });

  it('that tour can be dismissed with ESC key', () => {
    cy.contains('Welcome to Joomla!').should('be.visible').click();
    cy.focused().should('have.attr', 'data-shepherd-step-id', 'tourinfo').type('{esc}');
    cy.get('[role="dialog"]').should('not.exist');
  });

  it('that back navigation works', () => {
    cy.contains('Welcome to Joomla!').should('be.visible').click();
    cy.focused().should('have.attr', 'data-shepherd-step-id', 'tourinfo');
    cy.press('Tab');
    cy.focused().should('have.attr', 'aria-label', 'Cancel');
    cy.press('Tab');
    cy.focused().should('have.class', 'shepherd-button').and('contain', 'Start').type('{enter}');
    cy.focused().should('have.attr', 'data-shepherd-step-id', '1');
    cy.press('Tab');
    cy.focused().should('have.attr', 'aria-label', 'Cancel');
    cy.press('Tab');
    cy.focused().should('have.class', 'shepherd-button').and('contain', 'Back').type('{enter}');
    cy.focused().should('have.attr', 'data-shepherd-step-id', 'tourinfo');
  });
});

