/**
 * Builds the POST body to create a field or a field group.
 *
 * @param {string} title   The title
 * @param {string} context The context, e.g. com_content.article
 * @param {string} label   The label
 * @param {string} name    The name
 *
 * @returns {Object}
 */
const createBody = (title, context, label, name) => ({
  title,
  access: 1,
  context,
  default_value: '',
  description: '',
  group_id: 0,
  label,
  language: '*',
  name,
  note: '',
  params: {
    class: '',
    display: '2',
    display_readonly: '2',
    hint: '',
    label_class: '',
    label_render_class: '',
    layout: '',
    prefix: '',
    render_class: '',
    show_on: '',
    showlabel: '1',
    suffix: '',
  },
  required: 0,
  state: 1,
  type: 'text',
});

/**
 * Every context with its endpoint and the strings for fields and field groups.
 * `title` is used for the list, create and (unless `singleTitle` is set) single tests,
 * `updated` is the title the update test patches in, `update` holds extra data for the item
 * created by the update test.
 */
const contexts = [
  {
    context: 'com_users.user',
    endpoint: 'users',
    field: {
      title: 'automated test field',
      singleTitle: 'automated test field user',
      label: 'user field',
      name: 'user-field',
      updated: 'updated automated test field',
    },
    group: {
      title: 'automated test group field users',
      label: 'user group field',
      name: 'user-group_field',
      updated: 'updated automated test group field',
    },
  },
  ...['contact', 'mail', 'categories'].map((context) => ({
    context: `com_contact.${context}`,
    endpoint: `contacts/${context}`,
    field: {
      title: `automated test field contacts ${context}`,
      label: 'contact field',
      name: 'contact-field',
      updated: `updated automated test field ${context}`,
    },
    group: {
      title: `automated test group field contacts ${context}`,
      label: 'contact group field',
      name: 'contact-group_field',
      updated: `updated automated test group field ${context}`,
    },
  })),
  ...['article', 'categories'].map((context) => ({
    context: `com_content.${context}`,
    endpoint: `content/${context === 'article' ? 'articles' : context}`,
    field: {
      title: `automated test field content ${context}`,
      label: 'content field',
      name: `content-field-${context}`,
      updated: `updated automated test field ${context}`,
      update: { access: 1 },
    },
    group: {
      title: `automated test group field content ${context}`,
      label: 'content group field',
      name: 'content-group_field',
      updated: `updated automated test group field ${context}`,
    },
  })),
];

const kinds = [
  {
    key: 'field',
    singular: 'field',
    plural: 'fields',
    path: '/fields',
    table: '#__fields',
    create: (data) => cy.db_createField(data),
    updateTitle: 'automated test field',
    update: {},
  },
  {
    key: 'group',
    singular: 'group field',
    plural: 'group fields',
    path: '/fields/groups',
    table: '#__fields_groups',
    create: (data) => cy.db_createFieldGroup(data),
    updateTitle: 'automated test group field',
    update: { access: 1 },
  },
];

describe('Test that the fields API endpoint', () => {
  contexts.forEach((ctx) => {
    kinds.forEach((kind) => {
      const strings = ctx[kind.key];
      const url = `${kind.path}/${ctx.endpoint}`;

      describe(`for ${kind.plural} of ${ctx.context}`, () => {
        afterEach(() => cy.task('queryDB', `DELETE FROM ${kind.table}`));

        it(`can deliver a list of ${kind.plural}`, () => {
          kind.create({ title: strings.title, context: ctx.context })
            .then(() => cy.api_get(url))
            .then((response) => cy.wrap(response).its('body').its('data.0').its('attributes')
              .its('title')
              .should('include', strings.title));
        });

        it(`can deliver a single ${kind.singular}`, () => {
          const title = strings.singleTitle ?? strings.title;

          kind.create({ title, context: ctx.context })
            .then((id) => cy.api_get(`${url}/${id}`))
            .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
              .its('title')
              .should('include', title));
        });

        it(`can create a ${kind.singular}`, () => {
          cy.api_post(url, createBody(strings.title, ctx.context, strings.label, strings.name))
            .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
              .its('title')
              .should('include', strings.title));
        });

        it(`can update a ${kind.singular}`, () => {
          kind.create({
            title: kind.updateTitle, context: ctx.context, ...kind.update, ...strings.update,
          })
            .then((id) => cy.api_patch(`${url}/${id}`, { title: strings.updated }))
            .then((response) => cy.wrap(response).its('body').its('data').its('attributes')
              .its('title')
              .should('include', strings.updated));
        });

        it(`can delete a ${kind.singular}`, () => {
          kind.create({ title: kind.updateTitle, context: ctx.context, state: -2 })
            .then((id) => cy.api_delete(`${url}/${id}`));
        });
      });
    });
  });
});
