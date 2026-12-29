[
  { client: 'site', template: 'cassiopeia' },
  { client: 'administrator', template: 'atum' },
].forEach(({ client, template }) => {
  describe(`Test that templates ${client} styles API endpoint`, () => {
    it(`can deliver a list of ${client} template styles`, () => {
      cy.api_get(`/templates/styles/${client}`)
        .then((response) => cy.wrap(response).its('body').its('data.0').its('attributes')
          .its('template')
          .should('include', template));
    });

    it(`can deliver a single ${client} template style`, () => {
      cy.api_get(`/templates/styles/${client}`)
        .then((response) => cy.wrap(response).its('body').its('data.0').its('attributes')
          .its('id'))
        .then((id) => {
          cy.api_get(`/templates/styles/${client}/${id}`)
            .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
              .its('template')
              .should('include', template));
        });
    });

    it(`can modify a single ${client} template style`, () => {
      cy.api_get(`/templates/styles/${client}`)
        .then((response) => cy.wrap(response).its('body').its('data.0').its('attributes')
          .its('id'))
        .then((id) => {
          const updatedStyle = {
            title: `automated test template ${client} style`,
          };
          cy.api_patch(`/templates/styles/${client}/${id}`, updatedStyle)
            .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
              .its('title')
              .should('equal', `automated test template ${client} style`));
        });
    });
  });
});
