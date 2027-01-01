describe('Test that languages API endpoint', () => {
  it('can deliver a list of languages', () => {
    cy.api_get('/languages').then((response) => {
      if (response?.body?.data.length === 0) {
        cy.wrap(response).its('body.data').should('have.length', 0);
        cy.wrap(response).its('body.links.self').should('include', '/api/index.php/v1/languages');
      } else {
        cy.wrap(response).its('body.data.0.type').should('include', 'languages');
      }
    });
  });

  it('prioritizes route parameters over query parameters when creating a language override', () => {
    const overrideKey = `COM_LANGUAGES_TEST_OVERRIDE_${Date.now()}`;
    const overrideValue = 'Automated test override value';

    cy.api_post('/languages/overrides/site/en-GB?app=administrator&lang_code=de-DE', {
      key: overrideKey,
      override: overrideValue,
    }).then((response) => {
      expect(response.status).to.eq(200);
      cy.wrap(response).its('body.data.id').should('eq', overrideKey);
      cy.wrap(response).its('body.data.attributes.value').should('eq', overrideValue);
      cy.wrap(response).its('body.links.self').should('include', '/api/index.php/v1/languages/overrides/site/en-GB');
      cy.wrap(response).its('body.links.self').should('not.include', 'administrator');
      cy.wrap(response).its('body.links.self').should('not.include', 'de-DE');
    }).then(() => cy.api_get(`/languages/overrides/site/en-GB/${overrideKey}`))
      .then((response) => {
        expect(response.status).to.eq(200);
        cy.wrap(response).its('body.data.id').should('eq', overrideKey);
        cy.wrap(response).its('body.data.attributes.value').should('eq', overrideValue);
      })
      .then(() => cy.api_delete(`/languages/overrides/site/en-GB/${overrideKey}`))
      .then((response) => {
        expect(response.status).to.eq(204);
      });
  });
});
