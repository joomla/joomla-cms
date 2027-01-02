/**
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

describe('Test that the autosave system plugin', () => {
  let draftIds;
  // A page autosaves its last changes when it is left, which can be after its test ended. Those requests are
  // not waited for by the next test, and the drafts of the earlier tests are deleted again after each test.
  const allDraftIds = [];
  // Queries that put back what a test changed, e.g. extension settings, or that delete what it created.
  let restoreQueries;

  // Each page of an edit form has its own draft, which the tests delete.
  const rememberDraft = () => cy.window().then((win) => {
    const configuration = win.Joomla.getOptions('plg_system_autosave');
    expect(configuration.available).to.equal(true);
    expect(configuration.draftId).to.match(/^[a-f0-9]{32}$/);
    draftIds.push(configuration.draftId);
    allDraftIds.push(configuration.draftId);
  });

  beforeEach(() => {
    draftIds = [];
    restoreQueries = [];
    cy.doAdministratorLogin();
    cy.intercept('POST', '**/administrator/index.php*', (request) => {
      const draftId = request.body?.draft_id;
      if (allDraftIds.includes(draftId) && !draftIds.includes(draftId)) return;
      const task = new URL(request.url).searchParams.get('task');
      if (task === 'draft.detect') request.alias = 'detectDraft';
      if (task === 'draft.preserve') request.alias = 'preserveDraft';
      if (task === 'draft.discard') request.alias = 'discardDraft';
    });
  });

  afterEach(() => {
    restoreQueries.forEach((query) => cy.task('queryDB', query));
    cy.task('queryDB', `DELETE FROM #__autosave_drafts WHERE draft_id IN ('${allDraftIds.join("','")}')`);
    cy.task('queryDB', "DELETE FROM #__content WHERE title IN ('Autosave fixture', 'Recovered autosave title')");
  });

  it('restores the changed fields of an article, and Save deletes the drafts', () => {
    cy.db_createArticle({ title: 'Autosave fixture', introtext: '<p>Saved body</p>' }).then((article) => {
      const edit = `/administrator/index.php?option=com_content&task=article.edit&id=${article.id}`;
      // The article is created without a version. A new installation keeps versions of articles.
      const versions = () => cy.task('queryDB', `SELECT COUNT(*) AS total FROM #__history WHERE item_id = 'com_content.article.${article.id}'`)
        .then((rows) => Number(rows[0].total));
      cy.visit(edit);
      rememberDraft();
      cy.wait('@detectDraft');
      // The meta description is on the Publishing tab, which is not shown. A draft keeps only the changed field.
      cy.get('#jform_metadesc').clear({ force: true }).type('Unsaved meta description', { force: true });
      cy.wait('@preserveDraft').then(({ request, response }) => {
        expect(response.body.success).to.equal(true);
        expect(request.body.changed).to.deep.equal(['jform[metadesc]']);
        expect(request.body.payload).to.deep.equal([['jform[metadesc]', 'Unsaved meta description']]);
      });
      // Typing in the editor sends no event to the form; autosave reads the editor content through the editor API
      // on its next timed check. TinyMCE shows the content of its field once it has loaded.
      cy.get('#jform_articletext_ifr').its('0.contentDocument.body').should('contain.text', 'Saved body')
        .then((body) => cy.wrap(body).clear().type('Unsaved editor body'));
      cy.wait('@preserveDraft').its('request.body.changed').should('include', 'jform[articletext]');
      cy.reload();
      rememberDraft();
      cy.wait('@detectDraft').its('response.body.data.candidates').should('have.length', 1);
      // The unsaved changes are offered in the system message area, above the unchanged form.
      cy.get('#system-message-container [data-draft-alert]').should('be.visible');
      cy.get('#jform_metadesc').should('have.value', '');
      cy.get('[data-draft-alert] [data-draft-action="review"]').click();
      // Compare requires two visible entries, even when there is only one draft.
      cy.get('joomla-dialog [data-draft-select]').should('not.be.checked').check();
      cy.get('joomla-dialog [data-draft-list-toolbar] [data-draft-action="compare"]').click();
      cy.get('joomla-dialog [data-draft-dialog-messages]').should('contain.text', 'Please select two entries.');
      cy.get('joomla-dialog [data-draft-list] tbody tr').last().find('input[name="current[]"]').check();
      cy.get('joomla-dialog [data-draft-list-toolbar] [data-draft-action="compare"]').click();
      cy.get('joomla-dialog [data-draft-detail] table').should('contain.text', 'Unsaved meta description')
        .and('not.contain.text', 'Autosave fixture');
      cy.get('joomla-dialog [data-draft-detail-toolbar] [data-draft-action="restore"]').should('be.visible').click();
      // The reload task of the form shows the draft; nothing is saved until Save.
      cy.get('#jform_metadesc').should('have.value', 'Unsaved meta description');
      cy.get('#jform_articletext_ifr').its('0.contentDocument.body').should('contain.text', 'Unsaved editor body');
      cy.get('#jform_title').should('have.value', 'Autosave fixture');
      cy.task('queryDB', `SELECT metadesc FROM #__content WHERE id = ${article.id}`).its('0.metadesc').should('equal', '');
      rememberDraft();
      // The restored form continues the work in its own draft. The restored draft keeps its values until the form is
      // saved, so that a Cancel would offer it again.
      cy.wait('@detectDraft');
      cy.then(() => cy.task('queryDB', `SELECT COUNT(*) AS total FROM #__autosave_drafts WHERE draft_id = '${draftIds[0]}' AND payload IS NOT NULL`))
        .then((rows) => expect(Number(rows[0].total)).to.equal(1));
      // Autosave and restore never saved the article, so they created no version. Save creates one, as usual.
      versions().should('equal', 0);
      cy.clickToolbarButton('Save & Close');
      cy.checkForSystemMessage('Article saved.');
      versions().should('equal', 1);
      cy.task('queryDB', `SELECT metadesc FROM #__content WHERE id = ${article.id}`).its('0.metadesc').should('equal', 'Unsaved meta description');
      // Save deletes the draft of the saved form and the draft that it restored, so no draft of the article keeps values.
      cy.then(() => cy.task('queryDB', `SELECT COUNT(*) AS total FROM #__autosave_drafts WHERE draft_id IN ('${draftIds[0]}', '${draftIds[2]}')`))
        .then((rows) => expect(Number(rows[0].total)).to.equal(0));
      cy.then(() => cy.task('queryDB', `SELECT COUNT(*) AS total FROM #__autosave_drafts WHERE target_id = '${article.id}' AND payload IS NOT NULL`))
        .then((rows) => expect(Number(rows[0].total)).to.equal(0));
      // A late autosave of the saved form, e.g. sent as its page was left, cannot store the deleted draft again.
      cy.window().then((win) => win.fetch('index.php?option=com_ajax&plugin=autosave&group=system&format=json&task=draft.preserve', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': win.Joomla.getOptions('csrf.token') },
        body: JSON.stringify({
          draft_id: draftIds[2], client_revision: 99, payload: [['jform[metadesc]', 'Late autosave']], changed: ['jform[metadesc]'],
        }),
      }).then((response) => response.json())).should((body) => {
        expect(body.success).to.equal(false);
        expect(body.data.code).to.equal('draft_not_found');
      });
      cy.then(() => cy.task('queryDB', `SELECT COUNT(*) AS total FROM #__autosave_drafts WHERE draft_id = '${draftIds[2]}'`))
        .then((rows) => expect(Number(rows[0].total)).to.equal(0));
      cy.visit(edit);
      rememberDraft();
      cy.wait('@detectDraft').its('response.body.data.candidates').should('have.length', 0);
      cy.get('[data-draft-alert]').should('not.exist');
    });
  });

  it('restores only the changed fields, so it keeps what another tab saved since', () => {
    cy.db_createArticle({ title: 'Autosave fixture' }).then((article) => {
      const edit = `/administrator/index.php?option=com_content&task=article.edit&id=${article.id}`;
      // The first tab changes the meta description and is left without saving.
      cy.visit(edit);
      rememberDraft();
      cy.wait('@detectDraft');
      cy.get('#jform_metadesc').clear({ force: true }).type('Meta description of another tab', { force: true });
      cy.wait('@preserveDraft').its('request.body.changed').should('deep.equal', ['jform[metadesc]']);
      // The second tab changes the title and saves the article, without restoring the first tab's changes.
      cy.visit(edit);
      rememberDraft();
      cy.wait('@detectDraft').its('response.body.data.candidates').should('have.length', 1);
      cy.get('#jform_title').clear().type('Recovered autosave title');
      cy.wait('@preserveDraft').its('response.body.success').should('equal', true);
      cy.clickToolbarButton('Save & Close');
      cy.checkForSystemMessage('Article saved.');
      cy.task('queryDB', `SELECT title, metadesc FROM #__content WHERE id = ${article.id}`)
        .then((rows) => expect(rows[0]).to.include({ title: 'Recovered autosave title', metadesc: '' }));
      // The changes of the first tab are still offered, as made before the save.
      cy.visit(edit);
      rememberDraft();
      cy.wait('@detectDraft').its('response.body.data.candidates').should('have.length', 1);
      cy.get('[data-draft-alert]').should('have.attr', 'type', 'warning')
        .find('[data-draft-alert-message="conflict"]').should('be.visible');
      cy.get('[data-draft-alert] [data-draft-action="review"]').click();
      cy.get('joomla-dialog [data-draft-list] input[name="checkall-toggle"]').check();
      cy.get('joomla-dialog [data-draft-list-toolbar] [data-draft-action="compare"]').click();
      cy.get('joomla-dialog [data-draft-detail] table').should('contain.text', 'Meta description of another tab')
        .and('not.contain.text', 'Recovered autosave title');
      cy.get('joomla-dialog [data-draft-detail-toolbar] [data-draft-action="restore"]').should('be.visible').click();
      // The confirmation names the fields that the restore puts back.
      cy.get('.joomla-dialog-confirm').should('contain.text', 'Meta Description');
      cy.clickDialogConfirm(true);
      // The restore puts back the meta description and keeps the title that the second tab saved.
      cy.get('#jform_metadesc').should('have.value', 'Meta description of another tab');
      cy.get('#jform_title').should('have.value', 'Recovered autosave title');
      rememberDraft();
    });
  });

  it('offers the unsaved draft of a new article in a new form', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    rememberDraft();
    cy.wait('@detectDraft');
    cy.get('#jform_metadesc').clear({ force: true }).type('Unsaved new article', { force: true });
    cy.wait('@preserveDraft').its('response.body.success').should('equal', true);
    // A new form opened from a fresh browser tab, e.g. after the browser stopped, offers that work first.
    cy.window().then((win) => win.sessionStorage.clear());
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    rememberDraft();
    cy.wait('@detectDraft').its('response.body.data.candidates.0.draft_id').then((id) => expect(id).to.equal(draftIds[0]));
    cy.get('[data-draft-alert] [data-draft-action="review"]').click();
    cy.get('joomla-dialog [data-draft-select]').first().check();
    cy.get('joomla-dialog [data-draft-list-toolbar] [data-draft-action="restore"]').click();
    cy.get('#jform_metadesc').should('have.value', 'Unsaved new article');
    rememberDraft();
    cy.wait('@preserveDraft').its('response.body.success').should('equal', true);
    // The restored form detects the drafts once it keeps its values. Its detection is waited for here, so that the wait
    // for the detection of the next form cannot receive it instead when it is sent just before the Cancel.
    cy.wait('@detectDraft');
    // Cancel throws away only the work of the form that is cancelled, so the restored draft is offered again.
    cy.clickToolbarButton('Cancel');
    cy.window().then((win) => win.sessionStorage.clear());
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    rememberDraft();
    cy.wait('@detectDraft').its('response.body.data.candidates')
      .then((candidates) => expect(candidates.map((candidate) => candidate.draft_id)).to.include(draftIds[0]));
  });

  it('deletes the draft on Cancel of a new item, and keeps it on Close of a saved item', () => {
    const add = '/administrator/index.php?option=com_content&task=article.add';
    cy.visit(add);
    rememberDraft();
    cy.wait('@detectDraft');
    cy.get('#jform_metadesc').clear({ force: true }).type('Closed new article', { force: true });
    cy.wait('@preserveDraft').its('response.body.success').should('equal', true);
    // Cancel on a new item throws the work away, so the page deletes its draft as it is left. Cypress does not see
    // that request in every browser, so the draft is read until it is gone.
    const deleted = (until) => cy.task('queryDB', `SELECT draft_id FROM #__autosave_drafts WHERE draft_id = '${draftIds[0]}'`)
      .then((rows) => {
        if (rows.length === 0) return;
        expect(Date.now(), 'the draft is deleted within 10 seconds').to.be.below(until);
        deleted(until);
      });
    cy.clickToolbarButton('Cancel');
    cy.then(() => deleted(Date.now() + 10000));
    cy.window().then((win) => win.sessionStorage.clear());
    cy.visit(add);
    rememberDraft();
    cy.wait('@detectDraft').its('response.body.data.candidates')
      .then((candidates) => expect(candidates.map((candidate) => candidate.draft_id)).not.to.include(draftIds[0]));
    // Close leaves a saved item, and checks it in, without throwing its unsaved changes away.
    cy.db_createArticle({ title: 'Autosave fixture' }).then((article) => {
      const edit = `/administrator/index.php?option=com_content&task=article.edit&id=${article.id}`;
      cy.visit(edit);
      rememberDraft();
      cy.wait('@detectDraft');
      cy.get('#jform_metadesc').clear({ force: true }).type('Closed for now', { force: true });
      cy.wait('@preserveDraft').its('response.body.success').should('equal', true);
      cy.clickToolbarButton('Close');
      cy.visit(edit);
      rememberDraft();
      cy.wait('@detectDraft').its('response.body.data.candidates.0.draft_id').then((id) => expect(id).to.equal(draftIds[2]));
    });
  });

  it('autosaves only the fields that the user changes', () => {
    cy.db_createArticle({ title: 'Autosave fixture', introtext: '<p>Saved body</p>' }).then((article) => {
      // A controlled clock runs the timed checks of the form at once; editors still start with their own timers.
      cy.clock(Date.now(), ['setInterval']);
      cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${article.id}`);
      rememberDraft();
      cy.wait('@detectDraft');
      // Ten timed checks: the editor rewriting its content as it starts is no change of the user, so the first
      // autosave holds only the field that the user changes. A change detected by mistake would be in it too.
      cy.tick(10000);
      // An unchecked checkbox submits no value, so checking it adds a value: that field is the only change.
      cy.get('#jform_images_image_intro_alt_empty').check({ force: true });
      cy.wait('@preserveDraft').then(({ request, response }) => {
        expect(response.body.success).to.equal(true);
        expect(request.body.changed).to.deep.equal(['jform[images][image_intro_alt_empty]']);
        expect(request.body.payload).to.deep.equal([['jform[images][image_intro_alt_empty]', '1']]);
      });
      // Undoing the change leaves no changed field, so the draft keeps no values.
      cy.get('#jform_images_image_intro_alt_empty').uncheck({ force: true });
      cy.wait('@preserveDraft').then(({ request, response }) => {
        expect(response.body.success).to.equal(true);
        expect(request.body.payload).to.equal(null);
        expect(request.body.changed).to.equal(null);
      });
    });
    cy.db_createModule({ title: 'Autosave fixture', module: 'mod_custom' }).then((id) => {
      restoreQueries.push(`DELETE FROM #__modules WHERE id = ${id}`, `DELETE FROM #__modules_menu WHERE moduleid = ${id}`);
      cy.visit(`/administrator/index.php?option=com_modules&task=module.edit&id=${id}`);
      rememberDraft();
      cy.wait('@detectDraft');
      // The ordering of a module is loaded from the server after the page loaded, which adds its field to the form.
      // That is no change of the user, so the first autosave holds only the title that the user changes.
      cy.get('joomla-field-module-order select option').should('exist');
      cy.tick(10000);
      cy.get('#jform_title').type(' changed');
      cy.wait('@preserveDraft').then(({ request, response }) => {
        expect(response.body.success).to.equal(true);
        expect(request.body.changed).to.deep.equal(['jform[title]']);
      });
    });
  });

  it('never stores a password or a field marked autosave="false"', () => {
    cy.task('queryDB', "SELECT extension_id, params FROM #__extensions WHERE name = 'plg_authentication_ldap'").then(([ldap]) => {
      restoreQueries.push(`UPDATE #__extensions SET params = '${ldap.params.replaceAll("'", "''")}' WHERE extension_id = ${ldap.extension_id}`);
      // The LDAP plugin keeps the password of its directory account, which its form shows as it was saved.
      cy.db_updateExtensionParameter('host', 'ldap.example.org', 'plg_authentication_ldap');
      cy.db_updateExtensionParameter('base_dn', 'dc=example,dc=org', 'plg_authentication_ldap');
      cy.db_updateExtensionParameter('search_string', 'uid=[search]', 'plg_authentication_ldap');
      cy.db_updateExtensionParameter('password', 'saved-ldap-fixture', 'plg_authentication_ldap');
      cy.visit(`/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=${ldap.extension_id}`);
      rememberDraft();
      cy.wait('@detectDraft');
      cy.get('#jform_params_password').should('have.value', 'saved-ldap-fixture').clear().type('typed-ldap-fixture');
      cy.get('#jform_params_host').clear().type('directory.example.org');
      cy.wait('@preserveDraft').then(({ request, response }) => {
        expect(response.body.success).to.equal(true);
        expect(Object.fromEntries(request.body.payload)).to.deep.equal({ 'jform[params][host]': 'directory.example.org' });
        expect(request.body.changed).to.deep.equal(['jform[params][host]']);
      });
      cy.then(() => cy.task('queryDB', `SELECT payload FROM #__autosave_drafts WHERE draft_id = '${draftIds[0]}'`)).then((rows) => {
        expect(rows[0].payload).to.contain('directory.example.org').and.not.contain('ldap-fixture');
      });
      cy.reload();
      rememberDraft();
      cy.wait('@detectDraft').its('response.body.data.candidates').should('have.length', 1);
      cy.get('[data-draft-alert] [data-draft-action="review"]').click();
      cy.get('joomla-dialog [data-draft-select]').check();
      cy.get('joomla-dialog [data-draft-list-toolbar] [data-draft-action="restore"]').click();
      cy.get('#jform_params_host').should('have.value', 'directory.example.org');
      // A draft has no passwords, so the restored form keeps the password that the form showed, and Save keeps it.
      cy.get('#jform_params_password').should('have.value', 'saved-ldap-fixture');
      rememberDraft();
      // The restored form keeps the restored changes in its own draft at once, still without the password.
      cy.wait('@preserveDraft').then(({ request }) => {
        expect(request.body.changed).to.deep.equal(['jform[params][host]']);
        expect(JSON.stringify(request.body.payload)).not.to.contain('ldap-fixture');
      });
      cy.clickToolbarButton('Save & Close');
      cy.checkForSystemMessage('Plugin saved.');
      cy.task('queryDB', `SELECT params FROM #__extensions WHERE extension_id = ${ldap.extension_id}`).then((rows) => {
        const params = JSON.parse(rows[0].params);
        expect(params.host).to.equal('directory.example.org');
        expect(params.password).to.equal('saved-ldap-fixture');
      });
    });
    cy.db_createSchedulerTask({
      title: 'Autosave fixture',
      type: 'plg_task_requests_task_get',
      execution_rules: { 'rule-type': 'manual' },
      cron_rules: { type: 'manual', exp: '' },
      params: {
        url: 'https://example.com', timeout: 120, auth: 1, authType: 'Bearer', authKey: 'autosave-test-key',
      },
    }).then((task) => {
      restoreQueries.push(`DELETE FROM #__scheduler_tasks WHERE id = ${task.id}`);
      cy.visit(`/administrator/index.php?option=com_scheduler&task=task.edit&id=${task.id}`);
      rememberDraft();
      cy.wait('@detectDraft');
      // The key of a request task is a secret in a text field with autosave="false", so a change of it is not stored.
      cy.get('#jform_params_authKey').clear({ force: true }).type('typed-test-key', { force: true });
      cy.get('#jform_title').clear().type('Recovered autosave title');
      cy.wait('@preserveDraft').then(({ request }) => {
        expect(request.body.changed).to.deep.equal(['jform[title]']);
        expect(request.body.payload.map(([name]) => name)).to.deep.equal(['jform[title]']);
      });
    });
  });

  it('keeps saving available when autosave fails', () => {
    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    rememberDraft();
    cy.intercept('POST', '**/administrator/index.php*', (request) => {
      if (new URL(request.url).searchParams.get('task') === 'draft.preserve') {
        request.alias = 'unavailableDraft';
        request.reply({ statusCode: 503, body: { success: false, data: { code: 'service_unavailable' } } });
      }
    });
    cy.get('#jform_title').clear().type('Autosave fixture');
    cy.wait('@unavailableDraft');
    // Autosave shows nothing while it works. A failure is a warning in the message area, which screen readers announce.
    cy.get('#system-message-container joomla-alert[type="warning"]').should('be.visible')
      .and('have.attr', 'role', 'alert').and('contain.text', 'Autosave cannot reach the server');
    cy.clickToolbarButton('Save & Close');
    cy.checkForSystemMessage('Article saved.');
    cy.task('queryDB', "SELECT COUNT(*) AS total FROM #__content WHERE title = 'Autosave fixture'")
      .then((rows) => expect(Number(rows[0].total)).to.equal(1));
  });
});
