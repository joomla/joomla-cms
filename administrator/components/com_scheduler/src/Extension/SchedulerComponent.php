<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_scheduler
 *
 * @copyright   (C) 2021 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Scheduler\Administrator\Extension;

use Joomla\CMS\Autosave\AutosaveServiceInterface;
use Joomla\CMS\Extension\BootableExtensionInterface;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\HTML\HTMLRegistryAwareTrait;
use Psr\Container\ContainerInterface;

\defined('_JEXEC') or die;

/**
 * Component class for com_scheduler.
 *
 * @since  4.1.0
 * @todo   Set up logger(s) here.
 */
class SchedulerComponent extends MVCComponent implements BootableExtensionInterface, AutosaveServiceInterface
{
    use HTMLRegistryAwareTrait;

    /**
     * Returns the contexts whose edit forms keep drafts.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getAutosaveContexts(): array
    {
        return [
            // The scheduler records each run of a task without saving it.
            'com_scheduler.task' => [
                'scope'  => ['type'],
                'ignore' => ['last_exit_code', 'last_execution', 'next_execution', 'times_executed', 'times_failed', 'locked'],
            ],
        ];
    }

    /**
     * Booting the extension. This is the function to set up the environment of the extension like
     * registering new class loaders, etc.
     *
     * If required, some initial set up can be done from services of the container, eg.
     * registering HTML services.
     *
     * @param   ContainerInterface  $container  The container
     *
     * @return void
     *
     * @since  4.1.0
     */
    public function boot(ContainerInterface $container): void
    {
        // Pass
    }
}
