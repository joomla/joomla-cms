<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Task.autosave
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Task\Autosave\Extension;

use Joomla\CMS\Date\Date;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Deletes expired autosave drafts, as the Delete Action Logs task deletes old action logs.
 *
 * @since  __DEPLOY_VERSION__
 */
final class Autosave extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;
    use TaskPluginTrait;

    /**
     * Supported task routines.
     *
     * @var    array
     * @since  __DEPLOY_VERSION__
     */
    private const TASKS_MAP = [
        'autosave.cleanup' => [
            'langConstPrefix' => 'PLG_TASK_AUTOSAVE_CLEANUP',
            'method'          => 'cleanup',
        ],
    ];

    /**
     * Load the plugin language automatically.
     *
     * @var    boolean
     * @since  __DEPLOY_VERSION__
     */
    protected $autoloadLanguage = true;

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
            'onTaskOptionsList' => 'advertiseRoutines',
            'onExecuteTask'     => 'standardRoutineHandler',
        ];
    }

    /**
     * Delete the expired drafts.
     *
     * @param   ExecuteTaskEvent  $event  The task event.
     *
     * @return  integer  The exit code.
     *
     * @since   __DEPLOY_VERSION__
     */
    private function cleanup(ExecuteTaskEvent $event): int
    {
        $db    = $this->getDatabase();
        $now   = (new Date('now', 'UTC'))->toSql();
        $query = $db->createQuery()
            ->delete($db->quoteName('#__autosave_drafts'))
            ->where($db->quoteName('expires') . ' <= :now')
            ->bind(':now', $now);

        try {
            $db->setQuery($query)->execute();
        } catch (\RuntimeException) {
            return Status::KNOCKOUT;
        }

        $this->logTask(Text::plural('PLG_TASK_AUTOSAVE_N_DRAFTS_DELETED', $db->getAffectedRows()));

        return Status::OK;
    }
}
