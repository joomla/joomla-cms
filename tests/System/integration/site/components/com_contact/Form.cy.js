describe('Test in frontend that the contact form view', () => {
  let contactRules = null;
  let fieldId = null;

  afterEach(() => {
    cy.task('queryDB', 'DELETE FROM #__contact_details');
    cy.task('queryDB', "DELETE FROM #__contentitem_tag_map WHERE type_alias = 'com_contact.contact'");
    cy.task('queryDB', "DELETE FROM #__ucm_content WHERE core_type_alias = 'com_contact.contact'");
    cy.db_updateExtensionParameter('edit_apply_to', '0', 'com_contact');
    cy.db_updateExtensionParameter('edit_name', '1', 'com_contact');
    cy.db_updateExtensionParameter('edit_telephone', '1', 'com_contact');
    cy.db_updateExtensionParameter('edit_tags', '1', 'com_contact');
    cy.db_updateExtensionParameter('edit_simple_form', '0', 'com_contact');
    cy.db_updateExtensionParameter('edit_address_fields', '1', 'com_contact');
    cy.db_updateExtensionParameter('edit_contenthistory', '1', 'com_contact');
    cy.db_updateExtensionParameter('edit_publishing_options', '1', 'com_contact');
    cy.db_updateExtensionParameter('edit_metadata_options', '1', 'com_contact');
    cy.db_updateExtensionParameter('edit_misc', '1', 'com_contact');

    if (fieldId !== null) {
      cy.task('queryDB', `DELETE FROM #__fields_categories WHERE field_id = ${fieldId}`);
      cy.task('queryDB', `DELETE FROM #__fields_values WHERE field_id = ${fieldId}`);
      fieldId = null;
    }

    if (contactRules !== null) {
      cy.task('queryDB', `UPDATE #__assets SET rules = '${contactRules}' WHERE name = 'com_contact'`);
      contactRules = null;
    }
  });

  it('can create a contact through a form', () => {
    cy.doFrontendLogin();
    cy.visit('/index.php?option=com_contact&view=form&layout=edit');
    cy.get('#jform_name').type('test contact 1');
    cy.get('.mb-2 > .btn-primary').click();

    cy.task('queryDB', 'SELECT catid FROM #__contact_details WHERE name = \'test contact 1\'').then((id) => {
      cy.visit(`/index.php?option=com_contact&view=category&id=${id[0].catid}`);

      cy.contains('test contact 1').should('exist');
    });
  });

  it('can send an email on contact form submission ', () => {
    cy.task('clearEmails');
    cy.db_getUserId().then((id) => cy.db_createContact({ name: 'test contact', user_id: id }))
      .then((contact) => {
        cy.visit(`/index.php?option=com_contact&view=contact&id=${contact.id}`);
        cy.get('#jform_contact_name').type('Test User');
        cy.get('#jform_contact_email').type('testuser@example.com');
        cy.get('#jform_contact_emailmsg').type('Test Subject');
        cy.get('#jform_contact_message').type('Test message content');
        cy.get('button.btn.btn-primary.validate[type="submit"]').click();

        cy.task('getMails').then((mails) => {
          expect(mails.length).to.be.greaterThan(0);
          cy.wrap(mails[0].body).should('contain', 'Test message content');
        });
      });
  });

  it('can hide a field for users who may only edit their own contact', () => {
    cy.db_updateExtensionParameter('edit_telephone', '0', 'com_contact');
    cy.api_setAssetRules('com_contact', { 'core.edit.own': { 2: 1 } }).then((previous) => {
      contactRules = previous;
    });
    cy.db_createUser({ username: 'test' })
      .then((id) => cy.db_createContact({ name: 'test contact', telephone: '123', created_by: id }))
      .then((contact) => {
        cy.doFrontendLogin('test', 'test', false);
        cy.visit(`/index.php?option=com_contact&task=contact.edit&id=${contact.id}`);

        cy.get('#jform_name').should('exist');
        cy.get('#jform_telephone').should('not.exist');
      });
  });

  it('can make a field read only for users who may only edit their own contact', () => {
    cy.db_updateExtensionParameter('edit_telephone', '2', 'com_contact');
    cy.api_setAssetRules('com_contact', { 'core.edit.own': { 2: 1 } }).then((previous) => {
      contactRules = previous;
    });
    cy.db_createUser({ username: 'test' })
      .then((id) => cy.db_createContact({ name: 'test contact', telephone: '123', created_by: id }))
      .then((contact) => {
        cy.doFrontendLogin('test', 'test', false);
        cy.visit(`/index.php?option=com_contact&task=contact.edit&id=${contact.id}`);
        cy.get('#jform_telephone').should('be.disabled').and('have.value', '123');
        cy.get('#jform_name').clear().type('test contact changed');
        cy.get('.mb-2 > .btn-primary').click();

        cy.task('queryDB', `SELECT name, telephone FROM #__contact_details WHERE id = ${contact.id}`).then((contacts) => {
          expect(contacts[0].name).to.equal('test contact changed');
          expect(contacts[0].telephone).to.equal('123');
        });
      });
  });

  it('can keep the tags when the tags are hidden', () => {
    let tagId;
    let contactId;

    cy.db_updateExtensionParameter('edit_tags', '0', 'com_contact');
    cy.api_setAssetRules('com_contact', { 'core.edit.own': { 2: 1 } }).then((previous) => {
      contactRules = previous;
    });
    cy.db_createTag({ title: 'test tag' })
      .then((id) => {
        tagId = id;

        return cy.db_createUser({ username: 'test' });
      })
      .then((id) => cy.db_createContact({ name: 'test contact', created_by: id }))
      .then((contact) => {
        contactId = contact.id;

        return cy.task('queryDB', `INSERT INTO #__contentitem_tag_map (type_alias, core_content_id, content_item_id, tag_id, tag_date, type_id)
          SELECT 'com_contact.contact', 0, ${contactId}, ${tagId}, '2026-01-01 00:00:00', type_id FROM #__content_types WHERE type_alias = 'com_contact.contact'`);
      })
      .then(() => {
        cy.doFrontendLogin('test', 'test', false);
        cy.visit(`/index.php?option=com_contact&task=contact.edit&id=${contactId}`);
        cy.get('#jform_tags').should('not.exist');
        cy.get('.mb-2 > .btn-primary').click();

        cy.task('queryDB', `SELECT tag_id FROM #__contentitem_tag_map WHERE type_alias = 'com_contact.contact' AND content_item_id = ${contactId}`)
          .then((tags) => expect(Number(tags[0].tag_id)).to.equal(Number(tagId)));
      });
  });

  it('can show a simple form to users who may only edit their own contact', () => {
    cy.db_updateExtensionParameter('edit_simple_form', '1', 'com_contact');
    cy.api_setAssetRules('com_contact', { 'core.edit.own': { 2: 1 } }).then((previous) => {
      contactRules = previous;
    });
    cy.db_createUser({ username: 'test' })
      .then((id) => cy.db_createContact({ name: 'test contact', access: 1, created_by: id }))
      .then((contact) => {
        cy.doFrontendLogin('test', 'test', false);
        cy.visit(`/index.php?option=com_contact&task=contact.edit&id=${contact.id}`);
        cy.get('#jform_name').should('exist');
        cy.get('#jform_tags').should('exist');
        cy.get('#jform_alias').should('not.exist');
        cy.get('#jform_catid').should('not.exist');
        cy.get('#jform_access').should('not.exist');
        cy.get('#jform_metadesc').should('not.exist');
        cy.get('#adminForm joomla-tab').should('not.exist');
        cy.get('#jform_name').clear().type('test contact changed');
        cy.get('.mb-2 > .btn-primary').click();

        cy.task('queryDB', `SELECT name, alias, catid, access FROM #__contact_details WHERE id = ${contact.id}`).then((contacts) => {
          expect(contacts[0].name).to.equal('test contact changed');
          expect(contacts[0].alias).to.equal(contact.alias);
          expect(Number(contacts[0].catid)).to.equal(Number(contact.catid));
          expect(Number(contacts[0].access)).to.equal(1);
        });
      });
  });

  it('can hide the tabs for users who may only edit their own contact', () => {
    cy.db_updateExtensionParameter('edit_publishing_options', '0', 'com_contact');
    cy.db_updateExtensionParameter('edit_metadata_options', '0', 'com_contact');
    cy.db_updateExtensionParameter('edit_misc', '0', 'com_contact');
    cy.api_setAssetRules('com_contact', { 'core.edit.own': { 2: 1 } }).then((previous) => {
      contactRules = previous;
    });
    cy.db_createUser({ username: 'test' })
      .then((id) => cy.db_createContact({ name: 'test contact', access: 1, created_by: id }))
      .then((contact) => {
        cy.doFrontendLogin('test', 'test', false);
        cy.visit(`/index.php?option=com_contact&task=contact.edit&id=${contact.id}`);

        cy.get('#adminForm joomla-tab').should('exist');
        cy.get('#jform_tags').should('exist');
        ['catid', 'access', 'metadesc', 'misc'].forEach((field) => cy.get(`#jform_${field}`).should('not.exist'));
        ['misc', 'attrib-publishing', 'attrib-metadata'].forEach((tab) => cy.get(`#adminForm joomla-tab-element#${tab}`).should('not.exist'));
        cy.get('#jform_name').clear().type('test contact changed');
        cy.get('.mb-2 > .btn-primary').click();

        cy.task('queryDB', `SELECT name, catid, access FROM #__contact_details WHERE id = ${contact.id}`).then((contacts) => {
          expect(contacts[0].name).to.equal('test contact changed');
          expect(Number(contacts[0].catid)).to.equal(Number(contact.catid));
          expect(Number(contacts[0].access)).to.equal(1);
        });
      });
  });

  it('can hide the address fields for users who may only edit their own contact', () => {
    cy.db_updateExtensionParameter('edit_address_fields', '0', 'com_contact');
    cy.api_setAssetRules('com_contact', { 'core.edit.own': { 2: 1 } }).then((previous) => {
      contactRules = previous;
    });
    cy.db_createUser({ username: 'test' })
      .then((id) => cy.db_createContact({ name: 'test contact', address: 'test street', created_by: id }))
      .then((contact) => {
        cy.doFrontendLogin('test', 'test', false);
        cy.visit(`/index.php?option=com_contact&task=contact.edit&id=${contact.id}`);

        cy.get('#jform_telephone').should('exist');
        ['address', 'suburb', 'state', 'postcode', 'country'].forEach((field) => cy.get(`#jform_${field}`).should('not.exist'));
      });
  });

  it('can hide the versions for users who may only edit their own contact', () => {
    cy.db_updateExtensionParameter('edit_contenthistory', '0', 'com_contact');
    cy.api_setAssetRules('com_contact', { 'core.edit.own': { 2: 1 } }).then((previous) => {
      contactRules = previous;
    });
    cy.db_createUser({ username: 'test' })
      .then((id) => cy.db_createContact({ name: 'test contact', created_by: id }))
      .then((contact) => {
        cy.doFrontendLogin('test', 'test', false);
        cy.visit(`/index.php?option=com_contact&task=contact.edit&id=${contact.id}`);

        cy.get('#jform_name').should('exist');
        cy.get('#jform_version_note').should('not.exist');
        cy.get('#adminForm .icon-code-branch').should('not.exist');
      });
  });

  it('can show all fields to users with the edit permission', () => {
    cy.db_updateExtensionParameter('edit_telephone', '0', 'com_contact');
    cy.db_createContact({ name: 'test contact', telephone: '123' }).then((contact) => {
      cy.doFrontendLogin();
      cy.visit(`/index.php?option=com_contact&task=contact.edit&id=${contact.id}`);

      cy.get('#jform_telephone').should('have.value', '123');
    });
  });

  it('can apply the options to users with the edit permission', () => {
    cy.db_updateExtensionParameter('edit_apply_to', '1', 'com_contact');
    cy.db_updateExtensionParameter('edit_telephone', '0', 'com_contact');
    cy.db_createContact({ name: 'test contact', telephone: '123' }).then((contact) => {
      cy.doFrontendLogin();
      cy.visit(`/index.php?option=com_contact&task=contact.edit&id=${contact.id}`);

      cy.get('#jform_name').should('exist');
      cy.get('#jform_telephone').should('not.exist');
    });
  });

  it('can apply the options to a new contact', () => {
    cy.db_updateExtensionParameter('edit_apply_to', '1', 'com_contact');
    cy.db_updateExtensionParameter('edit_simple_form', '1', 'com_contact');
    cy.db_updateExtensionParameter('edit_name', '0', 'com_contact');
    cy.db_updateExtensionParameter('edit_telephone', '2', 'com_contact');
    cy.doFrontendLogin();
    cy.visit('/index.php?option=com_contact&view=form&layout=edit');

    cy.get('#jform_catid').should('exist');
    cy.get('#jform_telephone').should('not.exist');
    cy.get('#adminForm joomla-tab').should('not.exist');
    cy.get('#jform_name').type('test contact new');
    cy.get('.mb-2 > .btn-primary').click();

    cy.task('queryDB', 'SELECT catid, published, language FROM #__contact_details WHERE name = \'test contact new\'').then((contacts) => {
      expect(Number(contacts[0].catid)).to.be.greaterThan(0);
      expect(Number(contacts[0].published)).to.equal(1);
      expect(contacts[0].language).to.equal('*');
    });
  });

  it('can apply the options to a new contact of a user without the edit permission', () => {
    cy.db_updateExtensionParameter('edit_publishing_options', '0', 'com_contact');
    cy.db_updateExtensionParameter('edit_telephone', '0', 'com_contact');
    cy.api_setAssetRules('com_contact', { 'core.create': { 2: 1 } }).then((previous) => {
      contactRules = previous;
    });
    cy.db_createUser({ username: 'test' }).then(() => {
      cy.doFrontendLogin('test', 'test', false);
      cy.visit('/index.php?option=com_contact&view=form&layout=edit');

      cy.get('#jform_catid').should('exist');
      cy.get('#jform_telephone').should('not.exist');
      cy.get('#jform_name').type('test contact new');
      cy.get('.mb-2 > .btn-primary').click();

      // Without the edit state permission the contact stays unpublished
      cy.task('queryDB', 'SELECT catid, published FROM #__contact_details WHERE name = \'test contact new\'').then((contacts) => {
        expect(Number(contacts[0].catid)).to.be.greaterThan(0);
        expect(Number(contacts[0].published)).to.equal(0);
      });
    });
  });

  it('can refuse a posted value of a read only field', () => {
    cy.db_updateExtensionParameter('edit_telephone', '2', 'com_contact');
    cy.api_setAssetRules('com_contact', { 'core.edit.own': { 2: 1 } }).then((previous) => {
      contactRules = previous;
    });
    cy.db_createUser({ username: 'test' })
      .then((id) => cy.db_createContact({ name: 'test contact', telephone: '123', created_by: id }))
      .then((contact) => {
        cy.doFrontendLogin('test', 'test', false);
        cy.visit(`/index.php?option=com_contact&task=contact.edit&id=${contact.id}`);
        cy.get('#jform_telephone').invoke('removeAttr', 'disabled').invoke('removeAttr', 'readonly');
        cy.get('#jform_telephone').clear().type('999');
        cy.get('#jform_name').clear().type('test contact changed');
        cy.get('.mb-2 > .btn-primary').click();

        // The form validation refuses values of disabled fields
        cy.contains('Invalid field: Telephone').should('exist');
        cy.task('queryDB', `SELECT name, telephone FROM #__contact_details WHERE id = ${contact.id}`).then((contacts) => {
          expect(contacts[0].name).to.equal('test contact');
          expect(contacts[0].telephone).to.equal('123');
        });
      });
  });

  it('can edit a custom field of the category without the category field', () => {
    let contact;

    cy.db_updateExtensionParameter('edit_simple_form', '1', 'com_contact');
    cy.api_setAssetRules('com_contact', { 'core.edit.own': { 2: 1 }, 'core.edit.value': { 2: 1 } }).then((previous) => {
      contactRules = previous;
    });
    cy.db_createUser({ username: 'test' })
      .then((id) => cy.db_createContact({ name: 'test contact', created_by: id }))
      .then((created) => {
        contact = created;

        return cy.db_createField({ context: 'com_contact.contact', required: 0 });
      })
      .then((id) => {
        fieldId = id;

        // The field is only assigned to the category of the contact
        return cy.task('queryDB', `INSERT INTO #__fields_categories (field_id, category_id) VALUES (${id}, ${contact.catid})`);
      })
      .then(() => {
        cy.doFrontendLogin('test', 'test', false);
        cy.visit(`/index.php?option=com_contact&task=contact.edit&id=${contact.id}`);
        cy.get('#jform_catid').should('not.exist');
        cy.get('#jform_com_fields_test_field').type('test value');
        cy.get('.mb-2 > .btn-primary').click();

        cy.task('queryDB', `SELECT value FROM #__fields_values WHERE field_id = ${fieldId}`)
          .then((values) => expect(values[0].value).to.equal('test value'));

        cy.db_updateExtensionParameter('edit_simple_form', '0', 'com_contact');
        cy.db_updateExtensionParameter('edit_publishing_options', '0', 'com_contact');
        cy.then(() => cy.visit(`/index.php?option=com_contact&task=contact.edit&id=${contact.id}`));
        cy.get('#jform_catid').should('not.exist');
        cy.get('#jform_com_fields_test_field').should('have.value', 'test value');
      });
  });

  it('can use the category of the menu item', () => {
    let categoryId;

    cy.db_createCategory({ title: 'test contact category', alias: 'test-contact-category', extension: 'com_contact' })
      .then((id) => {
        categoryId = id;

        return cy.db_createMenuItem({
          title: 'test create contact',
          alias: 'test-create-contact',
          path: 'test-create-contact',
          link: 'index.php?option=com_contact&view=form&layout=edit',
          params: { enable_category: '1', catid: String(categoryId) },
        });
      })
      .then((menuId) => {
        cy.doFrontendLogin();
        cy.visit(`/index.php?Itemid=${menuId}&option=com_contact&view=form&layout=edit`);
        cy.get('#jform_name').type('test contact menu');
        cy.get('.mb-2 > .btn-primary').click();

        cy.task('queryDB', 'SELECT catid FROM #__contact_details WHERE name = \'test contact menu\'')
          .then((contacts) => expect(Number(contacts[0].catid)).to.equal(Number(categoryId)));
      });
  });
});
