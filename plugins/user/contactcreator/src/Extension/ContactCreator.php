<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  User.contactcreator
 *
 * @copyright   (C) 2010 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\User\ContactCreator\Extension;

use Joomla\CMS\Event\Model\BatchPrepareFormEvent;
use Joomla\CMS\Event\Model\BatchProcessEvent;
use Joomla\CMS\Event\User\AfterSaveEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\User\UserFactoryAwareTrait;
use Joomla\CMS\User\UserHelper;
use Joomla\Component\Contact\Administrator\Table\ContactTable;
use Joomla\Event\SubscriberInterface;
use Joomla\String\StringHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Class for Contact Creator
 *
 * A tool to automatically create and synchronise contacts with a user
 *
 * @since  1.6
 */
final class ContactCreator extends CMSPlugin implements SubscriberInterface
{
    use UserFactoryAwareTrait;

    /**
     * Returns an array of events this subscriber will listen to.
     *
     * @return array
     *
     * @since   5.3.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onUserAfterSave'    => 'onUserAfterSave',
            'onBatchPrepareForm' => 'onBatchPrepareForm',
            'onBatchProcess'     => 'onBatchProcess',
        ];
    }

    /**
     * Utility method to act on a user after it has been saved.
     *
     * This method creates a contact for the saved user
     *
     * @param   AfterSaveEvent $event  The event instance.
     *
     * @return  void
     *
     * @since   1.6
     */
    public function onUserAfterSave(AfterSaveEvent $event): void
    {
        $user    = $event->getUser();
        $isnew   = $event->getIsNew();
        $success = $event->getSavingResult();

        // If the user wasn't stored we don't resync
        if (!$success) {
            return;
        }

        // If the user isn't new we don't sync
        if (!$isnew) {
            return;
        }

        // Ensure the user id is really an int
        $user_id = (int) $user['id'];

        // If the user id appears invalid then bail out just in case
        if (empty($user_id)) {
            return;
        }

        // Load plugin language files
        $this->loadLanguage();

        $categoryId = $this->params->get('category', 0);

        if (empty($categoryId)) {
            $this->getApplication()->enqueueMessage($this->getApplication()->getLanguage()->_('PLG_CONTACTCREATOR_ERR_NO_CATEGORY'), 'error');

            return;
        }

        if ($this->createContact($user, $categoryId, (int) $this->params->get('autopublish', 0))) {
            return;
        }

        $this->getApplication()->enqueueMessage($this->getApplication()->getLanguage()->_('PLG_CONTACTCREATOR_ERR_FAILED_CREATING_CONTACT'), 'error');
    }

    /**
     * Adds the option to create contacts to the batch form of the user list.
     *
     * @param   BatchPrepareFormEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onBatchPrepareForm(BatchPrepareFormEvent $event): void
    {
        if ($event->getContext() !== 'com_users.user' || !$this->canCreateContacts()) {
            return;
        }

        $this->loadLanguage();

        $event->getForm()->loadFile(JPATH_PLUGINS . '/' . $this->_type . '/' . $this->_name . '/forms/batch.xml');
    }

    /**
     * Creates contacts for the selected users who have no linked contact yet.
     *
     * @param   BatchProcessEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     * @throws  \RuntimeException
     */
    public function onBatchProcess(BatchProcessEvent $event): void
    {
        if ($event->getContext() !== 'com_users.user' || empty($event->getCommands()['contactcreator']['create'])) {
            return;
        }

        $this->loadLanguage();

        $categoryId = (int) $this->params->get('category', 0);

        if (!$categoryId) {
            throw new \RuntimeException(Text::_('PLG_CONTACTCREATOR_ERR_NO_CATEGORY'));
        }

        if (!$this->canCreateContacts()) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_CREATE_RECORD_NOT_PERMITTED'));
        }

        // Like the other batch options of the user list
        if (!$this->getApplication()->getIdentity()->authorise('core.admin') && UserHelper::checkSuperUserInUsers($event->getPks())) {
            throw new \RuntimeException(Text::_('COM_USERS_ERROR_CANNOT_BATCH_SUPERUSER'));
        }

        // The option to publish the contacts only applies when the current user may publish contacts in the category
        $canPublish = $this->getApplication()->getIdentity()->authorise('core.edit.state', 'com_contact.category.' . $categoryId);
        $published  = $canPublish ? (int) $this->params->get('autopublish', 0) : 0;
        $created    = 0;

        foreach ($event->getPks() as $userId) {
            $user = $this->getUserFactory()->loadUserById((int) $userId);

            if (!$user->id || $this->getContactTable()->load(['user_id' => (int) $user->id])) {
                continue;
            }

            $data = ['id' => $user->id, 'name' => $user->name, 'username' => $user->username, 'email' => $user->email];

            if (!$this->createContact($data, $categoryId, $published)) {
                throw new \RuntimeException(Text::_('PLG_CONTACTCREATOR_ERR_FAILED_CREATING_CONTACT'));
            }

            $created++;
        }

        if ($created) {
            $this->getApplication()->enqueueMessage(Text::plural('PLG_CONTACTCREATOR_BATCH_N_CONTACTS_CREATED', $created));
        } else {
            $this->getApplication()->enqueueMessage(Text::_('PLG_CONTACTCREATOR_BATCH_NO_CONTACTS_CREATED'), 'notice');
        }

        $event->addResult(true);
    }

    /**
     * Checks if the current user may create contacts, first in the component, then in the category of the plugin.
     *
     * @return  boolean
     *
     * @since   __DEPLOY_VERSION__
     */
    private function canCreateContacts(): bool
    {
        $user       = $this->getApplication()->getIdentity();
        $categoryId = (int) $this->params->get('category', 0);

        if (!$user->authorise('core.create', 'com_contact')) {
            return false;
        }

        return !$categoryId || $user->authorise('core.create', 'com_contact.category.' . $categoryId);
    }

    /**
     * Creates the contact of a user or updates it when it already exists.
     *
     * @param   array    $user        The user data with the keys id, name, username and email.
     * @param   integer  $categoryId  The category of the contact.
     * @param   integer  $published   The published state of a new contact.
     *
     * @return  boolean  True on success.
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createContact(array $user, $categoryId, int $published): bool
    {
        $user_id = (int) $user['id'];

        if ($contact = $this->getContactTable()) {
            /**
             * Try to pre-load a contact for this user. Apparently only possible if other plugin creates it
             * Note: $user_id is cleaned above
             */
            if (!$contact->load(['user_id' => (int) $user_id])) {
                $contact->published = $published;
            }

            $contact->name     = $user['name'];
            $contact->user_id  = $user_id;
            $contact->email_to = $user['email'];
            $contact->catid    = $categoryId;
            $contact->access   = (int) $this->getApplication()->get('access');
            $contact->language = '*';
            $contact->generateAlias();

            // Check if the contact already exists to generate new name & alias if required
            if ($contact->id == 0) {
                [$name, $alias] = $this->generateAliasAndName($contact->alias, $contact->name, $categoryId);

                $contact->name  = $name;
                $contact->alias = $alias;
            }

            $autowebpage = $this->params->get('autowebpage', '');

            if (!empty($autowebpage)) {
                // Search terms
                $search_array = ['[name]', '[username]', '[userid]', '[email]'];

                // Replacement terms, urlencoded
                $replace_array = array_map('urlencode', [$user['name'], $user['username'], $user['id'], $user['email']]);

                // Now replace it in together
                $contact->webpage = str_replace($search_array, $replace_array, $autowebpage);
            }

            return $contact->check() && $contact->store();
        }

        return false;
    }

    /**
     * Method to change the name & alias if alias is already in use
     *
     * @param   string   $alias       The alias.
     * @param   string   $name        The name.
     * @param   integer  $categoryId  Category identifier
     *
     * @return  array  Contains the modified title and alias.
     *
     * @since   3.2.3
     */
    private function generateAliasAndName($alias, $name, $categoryId)
    {
        $table = $this->getContactTable();

        while ($table->load(['alias' => $alias, 'catid' => $categoryId])) {
            if ($name === $table->name) {
                $name = StringHelper::increment($name);
            }

            $alias = StringHelper::increment($alias, 'dash');
        }

        return [$name, $alias];
    }

    /**
     * Get an instance of the contact table
     *
     * @return  ContactTable|null
     *
     * @since   3.2.3
     */
    private function getContactTable()
    {
        return $this->getApplication()->bootComponent('com_contact')->getMVCFactory()->createTable('Contact', 'Administrator');
    }
}
