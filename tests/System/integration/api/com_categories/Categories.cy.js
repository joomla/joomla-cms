/**
 * The category API endpoints of the components. `createItem` creates an item in the given category,
 * `listTitle` overrides the category title for the plain list test and `postExtension` is the
 * extension sent when creating a category.
 */
const extensions = [
  {
    name: 'banners',
    endpoint: 'banners',
    extension: 'com_banners',
    postExtension: 'com_banners',
    title: 'automated test banner category',
    createItem: (catid) => cy.db_createBanner({ name: 'automated test banner', catid }),
  },
  {
    name: 'contact',
    endpoint: 'contacts',
    extension: 'com_contact',
    postExtension: 'com_contacts',
    title: 'automated test contact category',
    createItem: (catid) => cy.db_createContact({ name: 'automated test contact', catid }),
  },
  {
    name: 'content',
    endpoint: 'content',
    extension: 'com_content',
    postExtension: 'com_content',
    title: 'automated test content category',
    createItem: (catid) => cy.db_createArticle({ title: 'automated test article', catid }),
  },
  {
    name: 'newsfeed',
    endpoint: 'newsfeeds',
    extension: 'com_newsfeeds',
    postExtension: 'com_newsfeeds',
    title: 'automated test feed category',
    listTitle: 'automated test category',
    createItem: (catid) => cy.db_createNewsFeed({ name: 'automated test feed', catid }),
  },
];

extensions.forEach((ext) => {
  const url = `/${ext.endpoint}/categories`;

  describe(`Test that ${ext.name} categories API endpoint`, () => {
    afterEach(() => cy.db_deleteCategory({ title: ext.title }));

    it('can deliver a list of categories', () => {
      const title = ext.listTitle ?? ext.title;

      cy.db_createCategory({ title, extension: ext.extension })
        .then((id) => ext.createItem(id))
        .then(() => cy.api_get(url))
        .then((response) => cy.api_responseContains(response, 'title', title));
    });

    [{ label: 'published', state: 1 }, { label: 'unpublished', state: 0 }].forEach(({ label, state }) => {
      it(`can deliver a list of ${label} categories`, () => {
        cy.db_createCategory({ title: ext.title, extension: ext.extension, published: state })
          .then((id) => ext.createItem(id))
          .then(() => cy.api_get(`${url}?filter[state]=${state}`))
          .then((response) => cy.api_responseContains(response, 'title', ext.title));
      });
    });

    it('can deliver a single category', () => {
      cy.db_createCategory({ title: ext.title, extension: ext.extension })
        .then((id) => cy.api_get(`${url}/${id}`))
        .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
          .its('title')
          .should('include', ext.title));
    });

    it('can create a category', () => {
      cy.api_post(url, {
        title: ext.title,
        description: `${ext.title} description`,
        parent_id: 1,
        extension: ext.postExtension,
      })
        .then((response) => {
          cy.wrap(response).its('body').its('data').its('attributes')
            .its('title')
            .should('include', ext.title);
          cy.wrap(response).its('body').its('data').its('attributes')
            .its('description')
            .should('include', `${ext.title} description`);
        });
    });

    it('can update a category', () => {
      cy.db_createCategory({ title: ext.title, extension: ext.extension })
        .then((id) => cy.api_patch(`${url}/${id}`, { title: `updated ${ext.title}`, description: `${ext.title} description` }))
        .then((response) => {
          cy.wrap(response).its('body').its('data').its('attributes')
            .its('title')
            .should('include', `updated ${ext.title}`);
          cy.wrap(response).its('body').its('data').its('attributes')
            .its('description')
            .should('include', `${ext.title} description`);
        });
    });

    if (ext.name === 'content') {
      it('cannot delete a trashed category which still has articles', () => {
        cy.api_post('/content/categories', { title: 'automated test content category', parent_id: 1, extension: 'com_content' })
          .then((response) => response.body.data.id)
          .then((id) => cy.api_patch(`/content/categories/${id}`, { published: -2 })
            .then(() => cy.db_createArticle({ title: 'automated test article', catid: Number(id) }))
            .then(() => cy.api_getBearerToken())
            .then((token) => cy.request({
              method: 'DELETE',
              url: `/api/index.php/v1/content/categories/${id}`,
              headers: { Authorization: `Bearer ${token}` },
              failOnStatusCode: false,
            }))
            .then((response) => {
              expect(response.status).to.equal(409);
              expect(response.body.messages.error[0]).to.include('Delete not allowed for category automated test content category');
            })
            .then(() => cy.task('queryDB', `SELECT id FROM #__categories WHERE id = ${id}`))
            .then((rows) => expect(rows).to.have.length(1)));
      });
    }
  });
});
