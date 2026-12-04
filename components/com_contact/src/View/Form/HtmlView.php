<?php

/**
 * @package     Joomla.Site
 * @subpackage  com_contact
 *
 * @copyright   (C) 2020 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Contact\Site\View\Form;

use Joomla\CMS\Factory;
use Joomla\CMS\Helper\TagsHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\Component\Contact\Administrator\Helper\ContactHelper;
use Joomla\Component\Contact\Site\Helper\RouteHelper;
use Joomla\Component\Contact\Site\Model\FormModel;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * HTML Contact View class for the Contact component
 *
 * @since  4.0.0
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var    \Joomla\CMS\Form\Form
     * @since  4.0.0
     */
    protected $form;

    /**
     * @var    object
     * @since  4.0.0
     */
    protected $item;

    /**
     * @var    string
     * @since  4.0.0
     */
    protected $return_page;

    /**
     * @var    string
     * @since  4.0.0
     */
    protected $pageclass_sfx;

    /**
     * @var    \Joomla\Registry\Registry
     * @since  4.0.0
     */
    protected $state;

    /**
     * @var    \Joomla\Registry\Registry
     * @since  4.0.0
     */
    protected $params;

    /**
     * The contacts linked to the current user, for the layout "linkedcontact"
     *
     * @var    \stdClass[]
     * @since  __DEPLOY_VERSION__
     */
    protected $items = [];

    /**
     * Execute and display a template script.
     *
     * @param   string  $tpl  The name of the template file to parse; automatically searches through the template paths.
     *
     * @return  void|boolean
     *
     * @throws \Exception
     * @since  4.0.0
     */
    public function display($tpl = null)
    {
        if ($this->getLayout() === 'linkedcontact') {
            $this->displayLinkedContacts($tpl);

            return;
        }

        $user = $this->getCurrentUser();
        $app  = Factory::getApplication();

        /** @var FormModel $model */
        $model             = $this->getModel();
        $this->state       = $model->getState();
        $this->item        = $model->getItem();
        $this->form        = $model->getForm();
        $this->return_page = $model->getReturnPage();

        if (empty($this->item->id)) {
            $authorised = $user->authorise('core.create', 'com_contact') || \count($user->getAuthorisedCategories('com_contact', 'core.create'));
        } else {
            // Since we don't track these assets at the item level, use the category id.
            $canDo      = ContactHelper::getActions('com_contact', 'category', $this->item->catid);
            $authorised = $canDo->get('core.edit') || ($canDo->get('core.edit.own') && $this->item->created_by === $user->id);
        }

        if ($authorised !== true) {
            $app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $app->setHeader('status', 403, true);

            return false;
        }

        $this->item->tags = new TagsHelper();

        if (!empty($this->item->id)) {
            $this->item->tags->getItemTags('com_contact.contact', $this->item->id);
        }

        // Check for errors.
        if (\count($errors = $model->getErrors())) {
            $app->enqueueMessage(implode("\n", $errors), 'error');

            return false;
        }

        // Create a shortcut to the parameters.
        $this->params = $this->state->get('params');

        // Escape strings for HTML output
        $this->pageclass_sfx = htmlspecialchars($this->params->get('pageclass_sfx', ''));

        // Override global params with contact specific params
        $this->params->merge($this->item->params);

        // Propose current language as default when creating new contact
        if (empty($this->item->id) && Multilanguage::isEnabled()) {
            $lang = $this->getLanguage()->getTag();
            $this->form->setFieldAttribute('language', 'default', $lang);
        }

        // Add form control fields
        $this->form
            ->addControlField('task')
            ->addControlField('return', $this->return_page);

        $this->_prepareDocument();

        parent::display($tpl);
    }

    /**
     * Lists the contacts linked to the current user, or opens the form when there is one contact to edit.
     *
     * @param   string  $tpl  The name of the template file to parse.
     *
     * @return  void
     *
     * @throws \Exception
     * @since  __DEPLOY_VERSION__
     */
    protected function displayLinkedContacts($tpl = null)
    {
        $user = $this->getCurrentUser();
        $app  = Factory::getApplication();

        /** @var FormModel $model */
        $model               = $this->getModel();
        $this->state         = $model->getState();
        $this->params        = $this->state->get('params');
        $this->pageclass_sfx = htmlspecialchars($this->params->get('pageclass_sfx', ''));
        $this->items         = $model->getUserContacts((int) $user->id);
        $itemId              = (int) $app->getInput()->getInt('Itemid');

        foreach ($this->items as $item) {
            $canDo         = ContactHelper::getActions('com_contact', 'category', $item->catid);
            $item->canEdit = $canDo->get('core.edit') || ($canDo->get('core.edit.own') && (int) $item->created_by === (int) $user->id);
            $item->link    = 'index.php?option=com_contact&task=contact.edit&id=' . (int) $item->id . ($itemId ? '&Itemid=' . $itemId : '');

            // Back to the contact page after saving, if the user can see it
            if ($this->isContactVisible($item)) {
                $item->link .= '&return=' . base64_encode(RouteHelper::getContactRoute($item->id . ':' . $item->alias, $item->catid, $item->language));
            }
        }

        // Open the form directly when the user has only one contact
        if (\count($this->items) === 1 && $this->items[0]->canEdit) {
            $app->redirect(Route::_($this->items[0]->link, false));
        }

        $this->_prepareDocument();

        parent::display($tpl);
    }

    /**
     * Checks if the current user can see the contact page, like the site contact model does.
     *
     * @param   \stdClass  $item  The contact.
     *
     * @return  boolean
     *
     * @since   __DEPLOY_VERSION__
     */
    private function isContactVisible(\stdClass $item): bool
    {
        $user = $this->getCurrentUser();

        if (!\in_array((int) $item->access, $user->getAuthorisedViewLevels())) {
            return false;
        }

        if ($user->authorise('core.edit.state', 'com_contact') || $user->authorise('core.edit', 'com_contact')) {
            return true;
        }

        $now = Factory::getDate()->toSql();

        return \in_array((int) $item->published, [1, 2], true)
            && ($item->publish_up === null || $item->publish_up <= $now)
            && ($item->publish_down === null || $item->publish_down >= $now);
    }

    /**
     * Prepares the document
     *
     * @return  void
     *
     * @throws \Exception
     *
     * @since  4.0.0
     */
    protected function _prepareDocument()
    {
        $app = Factory::getApplication();

        // Because the application sets a default page title,
        // we need to get it from the menu item itself
        $menu = $app->getMenu()->getActive();

        if ($menu) {
            $this->params->def('page_heading', $this->params->get('page_title', $menu->title));
        } else {
            $this->params->def('page_heading', Text::_('COM_CONTACT_FORM_EDIT_CONTACT'));
        }

        $title = $this->params->def('page_title', Text::_('COM_CONTACT_FORM_EDIT_CONTACT'));

        $this->setDocumentTitle($title);

        $pathway = $app->getPathWay();
        $pathway->addItem($title, '');

        if ($this->params->get('menu-meta_description')) {
            $this->getDocument()->setDescription($this->params->get('menu-meta_description'));
        }

        if ($this->params->get('menu-meta_keywords')) {
            $this->getDocument()->setMetaData('keywords', $this->params->get('menu-meta_keywords'));
        }

        if ($this->params->get('robots')) {
            $this->getDocument()->setMetaData('robots', $this->params->get('robots'));
        }
    }
}
