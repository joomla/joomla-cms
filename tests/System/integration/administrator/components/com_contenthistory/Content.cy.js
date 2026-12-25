describe('Test in backend that the content history list', () => {
  beforeEach(() => {
    cy.task('queryDB', "DELETE FROM #__content WHERE title = 'Test article versions'");
    cy.doAdministratorLogin();
  });

  afterEach(() => {
    cy.task('queryDB', "DELETE FROM #__content WHERE title = 'Test article versions'");
    cy.db_deleteCategory({ title: 'Test deleted category' });
    cy.db_deleteCategory({ title: 'Test current category' });
  });

  it('has a title', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.get('#jform_title').clear().type('Test article versions');
    cy.clickToolbarButton('Save');
    cy.clickToolbarButton('Versions');
    cy.get('.joomla-dialog-header').should('contain.text', 'Versions');
  });

  it('can display a list of content history', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.get('#jform_title').clear().type('Test article versions');
    cy.clickToolbarButton('Save');
    cy.clickToolbarButton('Versions');

    const currentDate = new Date();
    const formattedDate = `${currentDate.getFullYear()}-${(currentDate.getMonth() + 1).toString().padStart(2, '0')}-${currentDate.getDate().toString().padStart(2, '0')}`;
    cy.get('joomla-dialog[type="iframe"]').as('dialogContent');
    cy.get('@dialogContent').should('be.visible');
    cy.get('@dialogContent').within(() => {
      cy.get('header.joomla-dialog-header').should('contain', 'Versions');
      cy.get('section.joomla-dialog-body iframe').iframe().within(() => {
        cy.get('a').should('contain.text', formattedDate);
      });
      cy.get('header.joomla-dialog-header button.button-close.btn-close').click();
    });
    cy.get('@dialogContent').should('not.exist');
  });

  it('can open the history content item modal', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.get('#jform_title').clear().type('Test article versions');
    cy.clickToolbarButton('Save');
    cy.clickToolbarButton('Versions');

    cy.get('joomla-dialog[type="iframe"]').as('dialogContent');
    cy.get('@dialogContent').should('be.visible');
    cy.get('@dialogContent').within(() => {
      cy.get('header.joomla-dialog-header').should('contain', 'Versions');
      cy.get('section.joomla-dialog-body iframe').iframe().within(() => {
        cy.location('href').then((location) => {
          cy.get('a').invoke('attr', 'data-url').then((url) => {
            cy.visit(new URL(url, location).href);
          });
        });
      });
    });

    cy.get('h1').should('contain.text', 'Preview of version');
    cy.contains('Test article versions').should('be.visible');
  });

  it('cannot compare one history content item only', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.get('#jform_title').clear().type('Test article versions');
    cy.clickToolbarButton('Save');
    cy.clickToolbarButton('Versions');

    cy.get('joomla-dialog[type="iframe"]').as('dialogContent');
    cy.get('@dialogContent').should('be.visible');
    cy.get('@dialogContent').within(() => {
      cy.get('header.joomla-dialog-header').should('contain', 'Versions');
      cy.get('section.joomla-dialog-body iframe').iframe().within(() => {
        cy.checkAllResults();
        cy.get('button.button-compare').should('contain.text', 'Compare').click();
        cy.checkForSystemMessage('Please select two versions.');
      });
    });
  });

  it('can delete a history content item', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.get('#jform_title').clear().type('Test article versions');
    cy.clickToolbarButton('Save');
    cy.clickToolbarButton('Versions');

    cy.get('joomla-dialog[type="iframe"]').as('dialogContent');
    cy.get('@dialogContent').should('be.visible');
    cy.get('@dialogContent').within(() => {
      cy.get('header.joomla-dialog-header').should('contain', 'Versions');
      cy.get('section.joomla-dialog-body iframe').iframe().within(() => {
        cy.checkAllResults();
        cy.get('button.button-delete').should('contain.text', 'Delete').click();
      });
      cy.get('section.joomla-dialog-body iframe').then((iframe) => {
        return new Cypress.Promise((resolve) => {
          iframe.on('load', () => resolve());
        });
      });
      cy.get('section.joomla-dialog-body iframe').iframe().within(() => {
        cy.checkForSystemMessage('History version deleted.');
      });
    });
  });

  it('can keep on a history content item', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.get('#jform_title').clear().type('Test article versions');
    cy.clickToolbarButton('Save');
    cy.clickToolbarButton('Versions');

    cy.get('joomla-dialog[type="iframe"]').as('dialogContent');
    cy.get('@dialogContent').should('be.visible');
    cy.get('@dialogContent').within(() => {
      cy.get('header.joomla-dialog-header').should('contain', 'Versions');
      cy.get('section.joomla-dialog-body iframe').iframe().within(() => {
        cy.checkAllResults();
        cy.get('button.button-keep').should('contain.text', 'Keep On/Off').click();
      });
      cy.get('section.joomla-dialog-body iframe').then((iframe) => {
        return new Cypress.Promise((resolve) => {
          iframe.on('load', () => resolve());
        });
      });
      cy.get('section.joomla-dialog-body iframe').iframe().within(() => {
        cy.checkForSystemMessage('Changed the keep forever value for a history version.');
      });
    });
  });

  it('can restore a history content item', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.get('#jform_title').clear().type('Test article versions');
    cy.clickToolbarButton('Save');
    cy.clickToolbarButton('Versions');

    cy.get('joomla-dialog[type="iframe"]').as('dialogContent');
    cy.get('@dialogContent').should('be.visible');
    cy.get('@dialogContent').within(() => {
      cy.get('header.joomla-dialog-header').should('contain', 'Versions');
      cy.get('section.joomla-dialog-body iframe').iframe().within(() => {
        cy.checkAllResults();
        cy.get('button.button-load').should('contain.text', 'Restore').click();
      });
      cy.get('section.joomla-dialog-body iframe').then((iframe) => {
        return new Cypress.Promise((resolve) => {
          iframe.on('load', () => resolve());
        });
      });
      cy.get('section.joomla-dialog-body iframe').iframe().within(() => {
        cy.checkForSystemMessage('Prior version restored.');
      });
    });
  });

  it('keeps the current category when the category of the restored version is deleted', () => {
    cy.db_createCategory({ title: 'Test deleted category', alias: 'test-deleted-category', path: 'test-deleted-category' }).as('deletedId');
    cy.db_createCategory({ title: 'Test current category', alias: 'test-current-category', path: 'test-current-category' }).as('currentId');
    cy.get('@deletedId').then((deletedId) => cy.db_createArticle({ title: 'Test article versions', alias: 'test-article-versions', catid: deletedId }).as('article'));

    // Save the article to create a version in the first category
    cy.get('@article').then((article) => cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${article.id}`));
    cy.clickToolbarButton('Save');
    cy.checkForSystemMessage('Article saved.');

    // Move the article to the second category and delete the first one
    cy.get('@currentId').then((currentId) => cy.task('queryDB', `UPDATE #__content SET catid = ${currentId} WHERE title = 'Test article versions'`));
    // Delete by id, because db_deleteCategory also deletes the second category on PostgreSQL
    cy.get('@deletedId').then((deletedId) => cy.task('queryDB', `DELETE FROM #__categories WHERE id = ${deletedId}`));

    cy.get('@article').then((article) => {
      cy.task('queryDB', `SELECT version_id FROM #__history WHERE item_id = 'com_content.article.${article.id}'`).then((versions) => {
        cy.visit(`/administrator/index.php?option=com_content&task=article.loadhistory&version_id=${versions[0].version_id}`);
      });
    });
    cy.checkForSystemMessage('Prior version restored.');
    cy.checkForSystemMessage('The category of this version no longer exists. The item was kept in its current category.');

    cy.get('@currentId').then((currentId) => {
      cy.task('queryDB', `SELECT id FROM #__content WHERE title = 'Test article versions' AND catid = ${currentId}`).should('have.length', 1);
    });
    // No category with the id of the deleted category as title is created
    cy.get('@deletedId').then((deletedId) => {
      cy.task('queryDB', `SELECT id FROM #__categories WHERE title = '${deletedId}'`).should('be.empty');
    });
  });

  it('restores the category of the version without a warning when it still exists', () => {
    cy.db_createCategory({ title: 'Test current category', alias: 'test-current-category', path: 'test-current-category' }).as('currentId');
    cy.db_createArticle({ title: 'Test article versions', alias: 'test-article-versions' }).as('article');

    // Save the article to create a version in the default category
    cy.get('@article').then((article) => cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${article.id}`));
    cy.clickToolbarButton('Save');
    cy.checkForSystemMessage('Article saved.');

    // Move the article to another category
    cy.get('@currentId').then((currentId) => cy.task('queryDB', `UPDATE #__content SET catid = ${currentId} WHERE title = 'Test article versions'`));

    cy.get('@article').then((article) => {
      cy.task('queryDB', `SELECT version_id FROM #__history WHERE item_id = 'com_content.article.${article.id}'`).then((versions) => {
        cy.visit(`/administrator/index.php?option=com_content&task=article.loadhistory&version_id=${versions[0].version_id}`);
      });
    });
    cy.checkForSystemMessage('Prior version restored.');
    cy.get('#system-message-container joomla-alert[type="warning"]').should('not.exist');

    cy.get('@article').then((article) => {
      cy.task('queryDB', `SELECT id FROM #__content WHERE title = 'Test article versions' AND catid = ${article.catid}`).should('have.length', 1);
    });
  });
});
