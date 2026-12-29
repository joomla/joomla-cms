const clients = [
  {
    client: 'site',
    article: 'a',
    clientId: 0,
    dbData: {},
    checkList: (response, title) => cy.api_responseContains(response, 'title', title),
  },
  {
    client: 'administrator',
    article: 'an',
    clientId: 1,
    dbData: { client_id: 1 },
    checkList: (response, title) => {
      const titles = response.body.data.map((menu) => menu.attributes.title);

      // The list holds the menus of the administrator and none of the site
      expect(titles).to.include(title);
      expect(titles).to.not.include('Main Menu');
    },
  },
];

clients.forEach(({
  client, article, clientId, dbData, checkList,
}) => {
  const title = `automated test ${client} menu`;

  describe(`Test that menus ${client} API endpoint`, () => {
    afterEach(() => cy.task('queryDB', `DELETE FROM #__menu_types WHERE title = '${title}' `));

    it(`can deliver a list of ${client} menus`, () => {
      cy.db_createMenuType({ title, ...dbData })
        .then(() => cy.api_get(`/menus/${client}`))
        .then((response) => checkList(response, title));
    });

    it(`can deliver a single ${client} menu`, () => {
      cy.db_createMenuType({ title, ...dbData })
        .then((id) => cy.api_get(`/menus/${client}/${id}`))
        .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
          .its('title')
          .should('include', title));
    });

    it(`can create ${article} ${client} menu`, () => {
      cy.api_post(`/menus/${client}`, {
        client_id: clientId,
        description: `The menu for the ${client}`,
        menutype: 'menu',
        title,
      })
        .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
          .its('title')
          .should('include', title));
    });

    it(`can update ${article} ${client} menu`, () => {
      cy.db_createMenuType({ title, ...dbData })
        .then((id) => cy.api_patch(`/menus/${client}/${id}`, { title: `updated ${title}` }))
        .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
          .its('title')
          .should('include', `updated ${title}`));
    });

    it(`can delete ${article} ${client} menu`, () => {
      cy.db_createMenuType({ title, ...dbData })
        .then((id) => cy.api_delete(`/menus/${client}/${id}`));
    });
  });
});
