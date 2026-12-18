describe('Test the default site menu module', () => {
  it('does not hide the links of a submenu from assistive technology when the template shows it', () => {
    const menutype = 'test-submenu-focus';
    const link = 'index.php?option=com_content&view=featured';

    cy.db_createMenuType({ menutype })
      .then(() => cy.db_createMenuItem({
        menutype, link, title: 'Parent menu item', alias: 'parent-item', path: 'parent-item',
      }))
      .then((parentId) => cy.db_createMenuItem({
        menutype, link, title: 'Child menu item', alias: 'child-item', path: 'parent-item/child-item', parent_id: parentId, level: 2,
      }))
      .then(() => cy.db_createModule({
        module: 'mod_menu',
        params: JSON.stringify({ menutype, layout: '_:default', showAllChildren: 1, tag_id: 'test-submenu-focus' }),
      }));

    cy.visit('/');
    cy.get('#test-submenu-focus .mod-menu__toggle-sub').as('toggle').should('have.attr', 'aria-expanded', 'false');
    cy.get('#test-submenu-focus .mod-menu__sub').as('submenu').should('not.be.visible');

    cy.get('@toggle').click().should('have.attr', 'aria-expanded', 'true');
    cy.get('@submenu').should('be.visible');

    cy.get('@toggle').click().should('have.attr', 'aria-expanded', 'false');
    cy.get('@submenu').should('not.be.visible');

    // A template can show the closed submenu, e.g. on hover
    cy.get('@submenu').invoke('attr', 'style', 'display: block !important');
    cy.get('@submenu').should('be.visible').and('not.have.attr', 'aria-hidden', 'true');
    cy.get('@submenu').find('a').focus().should('be.focused');
  });
});
