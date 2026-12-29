describe('Test in backend that the media picker', () => {
  const testDirectory = 'images/test-media-picker-upload';
  const pickerPath = 'local-images:/test-media-picker-upload';
  const iframeSelector = '.joomla-dialog-media-field iframe';
  const fixturesFolder = Cypress.config('fixturesFolder').replace(/\\/g, '/');
  const projectRoot = Cypress.config('projectRoot').replace(/\\/g, '/');
  const mediaFixturesFolder = `${fixturesFolder.replace(projectRoot, '').replace(/^\//, '')}/com_media`;

  const inputSelector = '#jform_images_image_intro';

  const openPickerInFolderA = () => {
    cy.get(inputSelector).closest('joomla-field-media').then((field) => {
      const url = new URL(field.attr('url'), field[0].ownerDocument.location.href);
      url.searchParams.set('path', `${pickerPath}/folder-a`);
      field.attr('url', url.toString());
    });
    cy.get(inputSelector).closest('joomla-field-media').find('.button-select').click();
    cy.wait('@getMedia');
  };

  const navigateToFolderB = () => {
    cy.get(iframeSelector).iframe().within(() => {
      cy.contains('.media-browser-item', 'logo.jpg').should('exist');
      cy.contains('.media-breadcrumb a', 'test-media-picker-upload').click();
    });
    cy.wait('@getMedia');
    cy.get(iframeSelector).iframe().within(() => {
      cy.contains('.media-browser-item-directory', 'folder-b').dblclick();
    });
    cy.wait('@getMedia');
  };

  beforeEach(() => {
    cy.doAdministratorLogin();
    cy.task('writeRelativeFile', { path: `${testDirectory}/folder-a/dummy.txt`, content: '1' });
    cy.task('writeRelativeFile', { path: `${testDirectory}/folder-b/dummy.txt`, content: '1' });
    cy.task('copyRelativeFile', {
      source: `${mediaFixturesFolder}/test-image-1.jpg`,
      destination: `${testDirectory}/folder-a/logo.jpg`,
    });
    cy.intercept('GET', '*task=api.files*', (request) => {
      request.alias = new URL(request.url).searchParams.has('url') ? 'resolveMedia' : 'getMedia';
    });
    cy.intercept('POST', '*task=api.files*').as('uploadMedia');
  });

  afterEach(() => {
    cy.task('deleteRelativePath', testDirectory);
  });

  it('requires an explicit selection after uploading an image with a duplicate filename', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.contains('[role="tab"]', 'Images and Links').click();

    // Set an existing field value so the no-selection case must preserve it.
    openPickerInFolderA();
    cy.get(iframeSelector).iframe().within(() => {
      cy.contains('.media-browser-item', 'logo.jpg').click();
    });
    cy.contains('.joomla-dialog-media-field button', /^Select$/).click();
    cy.wait('@resolveMedia');
    cy.get('.joomla-dialog-media-field').should('not.exist');
    cy.get(inputSelector).invoke('val').should('include', `${testDirectory}/folder-a/logo.jpg`).as('originalValue', { type: 'static' });

    openPickerInFolderA();
    navigateToFolderB();

    cy.get(iframeSelector).iframe().within(() => {
      cy.get('input[type="file"]').selectFile({
        contents: `${Cypress.config('fixturesFolder')}/com_media/test-image-2.jpg`,
        fileName: 'logo.jpg',
        mimeType: 'image/jpeg',
      }, { force: true });
    });
    cy.wait('@uploadMedia').its('response.statusCode').should('eq', 200);
    cy.get(iframeSelector).iframe().within(() => {
      cy.contains('.media-browser-item', 'logo.jpg').should('exist').and('not.have.class', 'selected');
    });
    cy.window().its('Joomla.selectedMediaFile').should((selection) => {
      expect(selection.type).not.to.eq('file');
    });

    cy.contains('.joomla-dialog-media-field button', /^Select$/).click();
    cy.get('.joomla-dialog-media-field').should('not.exist');
    cy.get('@originalValue').then((value) => {
      cy.get(inputSelector).should('have.value', value);
    });

    // Selecting the newly uploaded file explicitly must resolve its full path,
    // even though the other folder contains a file with the same name.
    openPickerInFolderA();
    navigateToFolderB();
    cy.get(iframeSelector).iframe().within(() => {
      cy.contains('.media-browser-item', 'logo.jpg').click().should('have.class', 'selected');
    });
    cy.window().its('Joomla.selectedMediaFile.path').should('eq', `${pickerPath}/folder-b/logo.jpg`);
    cy.contains('.joomla-dialog-media-field button', /^Select$/).click();
    cy.wait('@resolveMedia');
    cy.get(inputSelector).invoke('val').should('include', `${testDirectory}/folder-b/logo.jpg`);
    cy.clickToolbarButton('Cancel');
  });
});
