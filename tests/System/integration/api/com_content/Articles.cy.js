describe('Test that content API endpoint', () => {
  afterEach(() => cy.task('queryDB', 'DELETE FROM #__content'));

  it('can deliver a list of articles', () => {
    cy.db_createArticle({ title: 'automated test article' })
      .then(() => cy.api_get('/content/articles'))
      .then((response) => cy.wrap(response).its('body').its('data.0').its('attributes')
        .its('title')
        .should('include', 'automated test article'));
  });

  it('can deliver a list of articles filtered by the modified start and end filter', () => {
    cy.db_createArticle({ title: 'automated test article before', modified: '2025-03-15 10:00:00' })
      .then(() => cy.db_createArticle({ title: 'automated test article within', modified: '2025-03-15 15:00:00' }))
      .then(() => cy.db_createArticle({ title: 'automated test article after', modified: '2025-03-15 20:00:00' }))
      .then(() => cy.api_get('/content/articles?filter[modified_start]=2025-03-15 14:00:00&filter[modified_end]=2025-03-15 16:00:00'))
      .then((response) => cy.wrap(response).its('body').its('data.0').its('attributes')
        .its('title')
        .should('include', 'automated test article within')
        .should('not.include', 'automated test article before')
        .should('not.include', 'automated test article after'));
  });

  it('can deliver a list of unpublished articles', () => {
    cy.db_createArticle({ title: 'automated test article', state: 0 })
      .then(() => cy.api_get('/content/articles?filter[state]=0'))
      .then((response) => cy.wrap(response).its('body').its('data.0').its('attributes')
        .its('title')
        .should('include', 'automated test article'));
  });

  it('can deliver a list of published articles', () => {
    cy.db_createArticle({ title: 'automated test article', state: 1 })
      .then(() => cy.api_get('/content/articles?filter[state]=1'))
      .then((response) => cy.wrap(response).its('body').its('data.0').its('attributes')
        .its('title')
        .should('include', 'automated test article'));
  });

  it('can deliver a single article', () => {
    cy.db_createArticle({ title: 'automated test article' })
      .then((article) => cy.api_get(`/content/articles/${article.id}`))
      .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
        .its('title')
        .should('include', 'automated test article'));
  });

  it('can deliver a single article with separate fields intro and full text ', () => {
    cy.db_createArticle({ title: 'automated test article', introtext: 'This is the intro text.', fulltext: 'This is the full text.' })
      .then((article) => cy.api_get(`/content/articles/${article.id}`))
      .then((response) =>
        cy.wrap(response.body.data.attributes).should((attrs) => {
          expect(attrs.introtext).to.include('This is the intro text.');
          expect(attrs.fulltext).to.include('This is the full text.');
        }),
      );
  });

  it('can create an article', () => {
    cy.db_createCategory({ extension: 'com_content' })
      .then((categoryId) => cy.api_post('/content/articles', {
        title: 'automated test article',
        alias: 'test-article',
        catid: categoryId,
        introtext: '',
        fulltext: '',
        state: 1,
        access: 1,
        language: '*',
        created: '2023-01-01 20:00:00',
        modified: '2023-01-01 20:00:00',
        images: '',
        urls: '',
        attribs: '',
        metadesc: '',
        metadata: '',
      }))
      .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
        .its('title')
        .should('include', 'automated test article'));
  });

  it('can update an article', () => {
    cy.db_createArticle({ title: 'automated test article' })
      .then((article) => cy.api_patch(`/content/articles/${article.id}`, { title: 'updated automated test article' }))
      .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
        .its('title')
        .should('include', 'updated automated test article'));
  });

  it('can delete an article', () => {
    cy.db_createArticle({ title: 'automated test article', state: -2 })
      .then((article) => cy.api_delete(`/content/articles/${article.id}`));
  });

  it('creates unique alias when duplicate article is created', () => {
    cy.db_createCategory({ extension: 'com_content' })
      .then((categoryId) => {
        // Create first article
        return cy.api_post('/content/articles', {
          title: 'test article',
          alias: 'test-article',
          catid: categoryId,
          introtext: '',
          fulltext: '',
          state: 1,
          access: 1,
          language: '*',
          created: '2023-01-01 20:00:00',
          modified: '2023-01-01 20:00:00',
          images: '',
          urls: '',
          attribs: '',
          metadesc: '',
          metadata: '',
        }).then(() => {
          // Create second article with same title and alias
          return cy.api_post('/content/articles', {
            title: 'test article',
            alias: 'test-article',
            catid: categoryId,
            introtext: '',
            fulltext: '',
            state: 1,
            access: 1,
            language: '*',
            created: '2023-01-01 20:00:00',
            modified: '2023-01-01 20:00:00',
            images: '',
            urls: '',
            attribs: '',
            metadesc: '',
            metadata: '',
          });
        });
      })
      .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
        .its('alias')
        .should('equal', 'test-article-2'));
  });

  it('generates a clean alias when creating an article with an em dash via API', () => {
    const title = 'We Need Moratorium on Gun Sales — ‘Time to Repeal the 2nd Amendment’';
    const expectedAlias = 'we-need-moratorium-on-gun-sales-time-to-repeal-the-2nd-amendment';
    const articlePayload = (catid) => ({
      title,
      catid,
      introtext: '',
      fulltext: '',
      state: 1,
      access: 1,
      language: '*',
      created: '2023-01-01 20:00:00',
      modified: '2023-01-01 20:00:00',
      images: '',
      urls: '',
      attribs: '',
      metadesc: '',
      metadata: '',
    });

    cy.db_createCategory({ extension: 'com_content' })
      .then((categoryId) => cy.api_post('/content/articles', articlePayload(categoryId))
        .then((response) => {
          cy.wrap(response).its('body').its('data').its('attributes')
            .its('alias')
            .should('equal', expectedAlias);

          return cy.api_post('/content/articles', articlePayload(categoryId));
        }))
      .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
        .its('alias')
        .should('equal', `${expectedAlias}-2`));
  });
});
