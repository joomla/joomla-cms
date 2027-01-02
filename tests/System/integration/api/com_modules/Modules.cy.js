const clients = [
  {
    client: 'site',
    article: 'a',
    clientId: '0',
    dbData: {},
    listModule: 'mod_breadcrumbs',
    createModule: 'mod_articles_archive',
  },
  {
    client: 'administrator',
    article: 'an',
    clientId: '1',
    dbData: { client_id: 1 },
    listModule: 'mod_sampledata',
    createModule: 'mod_version',
  },
];

clients.forEach(({
  client, article, clientId, dbData, listModule, createModule,
}) => {
  const title = `automated test ${client} module`;

  describe(`Test that modules ${client} API endpoint`, () => {
    afterEach(() => cy.task('queryDB', `DELETE FROM #__modules WHERE title = '${title}'`));

    it(`can deliver a list of ${client} modules`, () => {
      cy.api_get(`/modules/${client}`)
        .then((response) => cy.wrap(response).its('body').its('data.0').its('attributes')
          .its('module')
          .should('include', listModule));
    });

    it(`can deliver a single ${client} module`, () => {
      cy.db_createModule({ title, ...dbData })
        .then((module) => cy.api_get(`/modules/${client}/${module}`))
        .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
          .its('title')
          .should('include', title));
    });

    it(`can create ${article} ${client} module`, () => {
      cy.api_post(`/modules/${client}`, {
        access: '1',
        assigned: [
          '101',
          '105',
        ],
        assignment: '0',
        client_id: clientId,
        language: '0',
        module: createModule,
        note: '',
        ordering: '1',
        params: {
          bootstrap_size: '0',
          cache: '1',
          cache_time: '900',
          cachemode: 'static',
          count: '10',
          header_class: '',
          header_tag: 'h3',
          layout: '_:default',
          module_tag: 'div',
          moduleclass_sfx: '',
          style: '0',
        },
        position: '',
        publish_down: '',
        publish_up: '',
        published: '1',
        showtitle: '1',
        title,
      })
        .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
          .its('title')
          .should('include', title));
    });

    it(`can update ${article} ${client} module`, () => {
      cy.db_createModule({ title, ...dbData })
        .then((id) => {
          const updatedModuleData = {
            published: -2,
          };
          return cy.api_patch(`/modules/${client}/${id}`, updatedModuleData);
        })
        .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
          .its('published')
          .should('equal', -2));
    });

    it(`can delete ${article} ${client} module`, () => {
      cy.db_createModule({ title, published: -2, ...dbData })
        .then((module) => cy.api_delete(`/modules/${client}/${module}`))
        .then((response) => cy.wrap(response).its('status').should('equal', 204));
    });
  });
});
