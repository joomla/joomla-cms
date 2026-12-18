describe('Test in backend that the articles list', () => {
  beforeEach(() => {
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php?option=com_content&view=articles&filter=');
  });

  it('has a title', () => {
    cy.get('h1.page-title').should('contain.text', 'Articles');
  });

  it('can display a list of articles', () => {
    cy.db_createArticle({ title: 'Test article' }).then(() => {
      cy.reload();

      cy.contains('Test article');
    });
  });

  it('can open the article form', () => {
    cy.clickToolbarButton('New');

    cy.contains('Articles: New');
  });

  it('applies the selected sort order only after an explicit action', () => {
    cy.db_createArticle({ title: '48428 Sort A' })
      .then(() => cy.db_createArticle({ title: '48428 Sort B' }))
      .then(() => {
        cy.reload();
        cy.searchForItem('48428 Sort');

        ['ASC', 'DESC'].forEach((direction) => {
          cy.window().then((win) => {
            win.sortTestMarker = true;
          });
          cy.get('#list_fullordering').focus().select(`a.title ${direction}`);
          cy.get('#list_fullordering').should('have.focus');
          cy.window().its('sortTestMarker').should('eq', true);

          cy.contains('button', 'Apply sort order').click();
          cy.get('#list_fullordering').should('have.value', `a.title ${direction}`).and('have.focus');
          cy.get('tbody th a[href*="task=article.edit"]').then(($links) => {
            expect([...$links].map((link) => link.textContent.trim())).to.deep.equal(
              direction === 'ASC' ? ['48428 Sort A', '48428 Sort B'] : ['48428 Sort B', '48428 Sort A'],
            );
          });
        });

        // The sort order is kept in the session: restore the default for the following tests.
        cy.visit('/administrator/index.php?option=com_content&view=articles&list[fullordering]=a.id DESC');
        cy.get('#list_fullordering').should('have.value', 'a.id DESC');
      });
  });

  it('returns focus to the column header after sorting by it', () => {
    cy.db_createArticle({ title: 'Test article' }).then(() => {
      cy.reload();
      cy.get('.js-stools-column-order[data-order="a.title"]').click();

      // The direction depends on the order the list had before, which is kept in the session.
      cy.get('#list_fullordering').invoke('val').should('match', /^a\.title (ASC|DESC)$/);
      cy.get('.js-stools-column-order[data-order="a.title"]').should('have.focus');

      cy.visit('/administrator/index.php?option=com_content&view=articles&list[fullordering]=a.id DESC');
      cy.get('#list_fullordering').should('have.value', 'a.id DESC');
    });
  });

  it('can publish the test article', () => {
    cy.db_createArticle({ title: 'Test article', state: 0 }).then(() => {
      cy.reload();
      cy.searchForItem('Test article');
      cy.checkAllResults();
      cy.clickToolbarButton('Action');
      cy.contains('Publish').click();

      cy.checkForSystemMessage('Article published.');
    });
  });

  it('can unpublish the test article', () => {
    cy.db_createArticle({ title: 'Test article', state: 1 }).then(() => {
      cy.reload();
      cy.searchForItem('Test article');
      cy.checkAllResults();
      cy.clickToolbarButton('Action');
      cy.contains('Unpublish').click();

      cy.checkForSystemMessage('Article unpublished.');
    });
  });

  it('can feature the test article', () => {
    cy.db_createArticle({ title: 'Test article', featured: 0 }).then(() => {
      cy.reload();
      cy.searchForItem('Test article');
      cy.checkAllResults();
      cy.clickToolbarButton('Action');
      cy.contains('.button-featured', 'Feature').click();

      cy.checkForSystemMessage('Article featured.');
    });
  });

  it('can unfeature the test article', () => {
    cy.db_createArticle({ title: 'Test article', featured: 1 }).then(() => {
      cy.reload();
      cy.searchForItem('Test article');
      cy.checkAllResults();
      cy.clickToolbarButton('Action');
      cy.contains('Unfeature').click();

      cy.checkForSystemMessage('Article unfeatured.');
    });
  });

  it('can trash the test article', () => {
    cy.db_createArticle({ title: 'Test article' }).then(() => {
      cy.reload();
      cy.searchForItem('Test article');
      cy.checkAllResults();
      cy.clickToolbarButton('Action');
      cy.contains('Trash').click();

      cy.checkForSystemMessage('Article trashed.');
    });
  });

  it('can delete the test article', () => {
    cy.db_createArticle({ title: 'Test article', state: -2 }).then(() => {
      cy.reload();
      cy.setFilter('published', 'Trashed');
      cy.searchForItem('Test article');
      cy.checkAllResults();
      cy.clickToolbarButton('empty trash');
      cy.clickDialogConfirm(true);

      cy.checkForSystemMessage('Article deleted.');
    });
  });

  it('can select articles with multiselect', () => {
    cy.db_createArticle({ title: 'Test article 1' })
      .then(() => cy.db_createArticle({ title: 'Test article 2' }))
      .then(() => cy.db_createArticle({ title: 'Test article 3' }))
      .then(() => cy.db_createArticle({ title: 'Test article 4' }))
      .then(() => cy.db_createArticle({ title: 'Test article 5' }))
      .then(() => {
        cy.reload();
        cy.searchForItem('Test article');
        cy.get('#cb2').click();
        cy.get('body').type('{shift}', { release: false });
        cy.get('#cb4').click();

        cy.clickToolbarButton('Action');
        cy.clickToolbarButton('Unpublish');

        cy.checkForSystemMessage('3 articles unpublished.');

        cy.get('thead input[name=\'checkall-toggle\']').should('not.be.checked');
        cy.get('#cb0').click();
        cy.get('body').type('{shift}', { release: false });
        cy.get('#cb4').click();
        cy.get('thead input[name=\'checkall-toggle\']').should('be.checked');

        cy.clickToolbarButton('Action');
        cy.clickToolbarButton('Unpublish');

        cy.checkForSystemMessage('2 articles unpublished.');

        cy.checkAllResults();
        cy.get('#cb2').click();
        cy.get('body').type('{shift}', { release: false });
        cy.get('#cb0').click();
        cy.get('body').type('{shift}');
        cy.get('#cb4').click();

        cy.clickToolbarButton('Action');
        cy.clickToolbarButton('Publish');

        cy.checkForSystemMessage('Article published.');
      });
  });
});
