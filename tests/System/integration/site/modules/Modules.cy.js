/**
 * One test per site module. Each case creates its data in `setup` (which must return a chainable),
 * then the page `url` (default '/') is visited and `expect` runs the assertions.
 */
const cases = [
  {
    module: 'mod_articles',
    title: 'can display the title of the article',
    setup: () => cy.db_createCategory({ extension: 'com_content' })
      .then(async (categoryId) => {
        await cy.db_createArticle({ title: 'automated test article', catid: categoryId });
        await cy.db_createModule({
          module: 'mod_articles',
          params: JSON.stringify({
            catid: categoryId,
            item_title: 1,
            show_introtext: 0,
          }),
        });
      }),
    expect: () => cy.contains('li', 'automated test article'),
  },
  {
    module: 'mod_articles_archive',
    title: 'can display a list of months with archived articles',
    setup: () => cy.db_createArticle({ state: 2, created: '2022-09-09 20:00:00', modified: '2022-09-09 20:00:00' })
      .then(() => cy.db_createModule({ module: 'mod_articles_archive' })),
    expect: () => cy.contains('li', 'September, 2022'),
  },
  {
    module: 'mod_articles_categories',
    title: 'can display the title of the categories',
    setup: () => cy.db_createCategory({ title: 'automated test category' })
      .then(() => cy.db_createModule({ module: 'mod_articles_categories' })),
    expect: () => cy.contains('li', 'automated test category'),
  },
  {
    module: 'mod_articles_category',
    title: 'can display the title of the articles',
    setup: () => cy.db_createCategory({ extension: 'com_content' })
      .then(async (categoryId) => {
        await cy.db_createArticle({ title: 'automated test article', catid: categoryId });
        await cy.db_createModule({ module: 'mod_articles_category', params: JSON.stringify({ catid: categoryId }) });
      }),
    expect: () => cy.contains('li', 'automated test article'),
  },
  {
    module: 'mod_articles_latest',
    title: 'can load without ordering parameter',
    setup: () => cy.db_createArticle({ title: 'automated test article' })
      .then(() => cy.db_createModule({ module: 'mod_articles_latest' })),
    expect: () => cy.contains('li', 'automated test article'),
  },
  {
    module: 'mod_articles_news',
    title: 'can display the title of the articles',
    setup: () => cy.db_createArticle({ title: 'automated test article' })
      .then(() => cy.db_createModule({ module: 'mod_articles_news', params: JSON.stringify({ item_title: 1, item_heading: 'h3' }) })),
    expect: () => cy.contains('h3', 'automated test article'),
  },
  {
    module: 'mod_articles_popular',
    title: 'can display the title of the test article',
    setup: () => cy.db_createCategory({ extension: 'com_content' })
      .then(async (categoryId) => {
        await cy.db_createArticle({ title: 'automated test article', catid: categoryId });
        await cy.db_createModule({ module: 'mod_articles_popular', params: JSON.stringify({ catid: categoryId }) });
      }),
    expect: () => cy.contains('li', 'automated test article'),
  },
  {
    module: 'mod_banners',
    title: 'can display banners',
    setup: () => cy.db_createBanner({ custombannercode: 'automated test banner 1' })
      .then(() => cy.db_createBanner({ custombannercode: 'automated test banner 2' }))
      .then(() => cy.db_createBanner({ custombannercode: 'automated test banner 3' }))
      .then(() => cy.db_createBanner({ custombannercode: 'automated test banner 4' }))
      .then(() => cy.db_createModule({ title: 'automated test', module: 'mod_banners', params: '{"count":5 }' })),
    expect: () => {
      cy.contains('automated test banner 1');
      cy.contains('automated test banner 2');
      cy.contains('automated test banner 3');
      cy.contains('automated test banner 4');
    },
  },
  {
    module: 'mod_breadcrumbs',
    title: 'can display the breadcrumb items',
    setup: () => cy.db_createModule({ module: 'mod_breadcrumbs' }),
    expect: () => cy.contains('li', 'You are here:'),
  },
  {
    module: 'mod_custom',
    title: 'can display the custom text',
    setup: () => cy.db_createModule({ module: 'mod_custom', content: '<p>Automated test text</p>' }),
    expect: () => cy.contains('Automated test text'),
  },
  {
    module: 'mod_feed',
    title: 'can display feed',
    setup: () => cy.db_createModule({
      title: 'automated test feed',
      module: 'mod_feed',
      params: `{"rssurl": "${Cypress.config('baseUrl').replace('https://', 'http://')}/tests/System/data/com_newsfeeds/joomla.org.xml" }`,
    }),
    expect: () => {
      cy.contains('automated test feed');
      cy.get('ul.newsfeed').should('exist');
      cy.get('ul.newsfeed').children().should('have.length', 3);
    },
  },
  {
    module: 'mod_footer',
    title: 'can display the copyright message from Joomla',
    setup: () => cy.db_createModule({ module: 'mod_footer' }),
    expect: () => cy.contains('All Rights Reserved'),
  },
  {
    module: 'mod_languages',
    title: 'can display languages',
    setup: () => cy.db_createModule({ title: 'Languages', module: 'mod_languages' }),
    expect: () => {
      cy.contains('Languages');
      cy.get('.mod-languages').should('contain.text', 'Select your language');
      cy.get('.mod-languages ul.mod-languages__list').should('exist');
    },
  },
  {
    // Uses the login module of the sample data (module id 16)
    module: 'mod_login',
    title: 'can log in with a test user',
    setup: () => cy.db_createUser({
      name: 'automated test user',
      username: 'test',
      email: 'test@example.com',
      password: '098f6bcd4621d373cade4e832627b4f6',
    }),
    expect: () => {
      cy.get('#modlgn-username-16').type('test');
      cy.get('#modlgn-passwd-16').type('test');
      cy.get('input[name="remember"]').check();
      cy.get('button[name="Submit"]').click();

      cy.get('.mod-login-logout').should('contain.text', 'Hi automated test user');
    },
  },
  {
    module: 'mod_related_items',
    title: 'can display a list of related articles based on the metakey field',
    setup: () => cy.db_createArticle({ title: 'Main Article', metakey: 'joomla', featured: 1 })
      .then(() => cy.db_createArticle({ title: 'article with joomla keyword', metakey: 'joomla' }))
      .then(() => cy.db_createModule({ module: 'mod_related_items' })),
    expect: () => {
      cy.contains('a', 'Main Article').click();

      cy.contains('li', 'article with joomla keyword');
    },
  },
  {
    module: 'mod_users_latest',
    title: 'can display the latest registered users',
    setup: () => cy.db_createUser({ username: 'automatedtestuser' })
      .then(() => cy.db_createModule({ module: 'mod_users_latest' })),
    expect: () => cy.contains('automatedtestuser'),
  },
  {
    module: 'mod_whosonline',
    title: 'can display who is online',
    setup: () => cy.db_createModule({ title: 'Who is Online', module: 'mod_whosonline' }),
    expect: () => {
      cy.contains('Who is Online');
      cy.get('.mod-whosonline p').invoke('text').should('match', /We have .+\sguests? and .+\smembers? online/);
    },
  },
];

describe('Test in frontend that the site module', () => {
  cases.forEach((c) => {
    it(`${c.module} ${c.title}`, () => {
      c.setup().then(() => {
        cy.visit(c.url ?? '/');

        c.expect();
      });
    });
  });
});
