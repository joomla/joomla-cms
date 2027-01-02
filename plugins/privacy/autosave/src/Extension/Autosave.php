<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Privacy.autosave
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Privacy\Autosave\Extension;

use Joomla\CMS\Event\Privacy\ExportRequestEvent;
use Joomla\CMS\Event\Privacy\RemoveDataEvent;
use Joomla\Component\Privacy\Administrator\Plugin\PrivacyPlugin;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Privacy plugin managing the autosaved drafts of a user
 *
 * @since  __DEPLOY_VERSION__
 */
final class Autosave extends PrivacyPlugin implements SubscriberInterface
{
    /**
     * Returns an array of events this subscriber will listen to.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onPrivacyExportRequest' => 'onPrivacyExportRequest',
            'onPrivacyRemoveData'    => 'onPrivacyRemoveData',
        ];
    }

    /**
     * Processes an export request for the autosaved drafts of a user.
     *
     * @param   ExportRequestEvent  $event  The request event
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onPrivacyExportRequest(ExportRequestEvent $event): void
    {
        $user = $event->getUser();

        if (!$user) {
            return;
        }

        $domain = $this->createDomain('autosave_drafts', 'joomla_autosave_drafts_data');
        $db     = $this->getDatabase();

        // Only drafts with values hold data of the user. A form that is open, but unchanged, has a draft without values.
        $query = $db->createQuery()
            ->select($db->quoteName(['draft_id', 'context', 'target_id', 'payload', 'created', 'modified', 'expires']))
            ->from($db->quoteName('#__autosave_drafts'))
            ->where($db->quoteName('owner_id') . ' = :id')
            ->where($db->quoteName('payload') . ' IS NOT NULL')
            ->order($db->quoteName('modified') . ' ASC')
            ->bind(':id', $user->id, ParameterType::INTEGER);

        $items = $db->setQuery($query)->loadAssocList();

        foreach ($items as $item) {
            $domain->addItem($this->createItemFromArray($item));
        }

        $event->addResult([$domain]);
    }

    /**
     * Removes the autosaved drafts of a user.
     *
     * @param   RemoveDataEvent  $event  The request event
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onPrivacyRemoveData(RemoveDataEvent $event): void
    {
        $user = $event->getUser();

        if (!$user) {
            return;
        }

        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->delete($db->quoteName('#__autosave_drafts'))
            ->where($db->quoteName('owner_id') . ' = :id')
            ->bind(':id', $user->id, ParameterType::INTEGER);

        $db->setQuery($query)->execute();
    }
}
