describe('Test in backend that the Installer', () => {
  beforeEach(() => {
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php?option=com_installer&view=languages');
  });

  it('has a title', () => {
    cy.get('h1.page-title').should('contain.text', 'Extensions: Languages');
  });

  it('has any Language installable', () => {
    cy.get('body').then((body) => {
      if (body.find('#installer-languages table').length === 0) {
        cy.get('#installer-languages .alert.alert-info').should('contain.text', 'No Matching Results');
        cy.checkForSystemMessage('Can\'t connect to https://update.joomla.org/language/translationlist');
      } else {
        cy.get('#installer-languages table').within(() => {
          cy.get('input[type="button"]').should('have.value', 'Install');
          cy.get('a[target="_blank"]').invoke('attr', 'href').should('match', /^https:\/\/update\.joomla\.org\/language\/details/);
          cy.get('input[type="button"]').each(($button) => {
            expect($button).not.to.have.attr('onclick');
            expect($button).to.have.attr('data-install-url', $button.closest('tr').find('a[target="_blank"]').attr('href'));
          });
        });
      }
    });
  });

  it('submits the selected language URL and shows the loader without inline JavaScript', () => {
    const url = 'https://example.invalid/language?name=Français&value="quoted"\'&entity=&amp;&encoded=%2B+';

    cy.window().then((win) => {
      cy.stub(win.Joomla, 'submitbutton').as('submitLanguageInstall');
    });

    // Exercise the language form even when the external language list is unavailable.
    cy.get('#installer-languages #adminForm').then(($form) => {
      const button = $form[0].ownerDocument.createElement('input');
      button.type = 'button';
      button.id = 'language-installer-test';
      button.value = 'Install';
      button.dataset.installUrl = url;
      $form[0].appendChild(button);

      const unrelatedButton = $form[0].ownerDocument.createElement('input');
      unrelatedButton.type = 'button';
      unrelatedButton.id = 'language-installer-unrelated-test';
      unrelatedButton.value = 'Unrelated';
      $form[0].appendChild(unrelatedButton);
    });

    cy.get('#language-installer-unrelated-test').click();
    cy.get('@submitLanguageInstall').should('not.have.been.called');
    cy.get('body').then(($body) => cy.wrap($body.find('joomla-core-loader').length).as('loaderCount'));
    cy.get('#language-installer-test').click();
    cy.get('#install_url').should('have.value', url);
    cy.get('@submitLanguageInstall').should('have.been.calledOnceWithExactly', 'install.install');
    cy.get('@loaderCount').then((count) => cy.get('joomla-core-loader').should('have.length', count + 1));
  });
});
