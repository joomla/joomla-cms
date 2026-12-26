<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_plugins
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Plugins\Administrator\Extension;

use Joomla\CMS\Autosave\AutosaveServiceInterface;
use Joomla\CMS\Extension\MVCComponent;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Component class for com_plugins
 *
 * @since  __DEPLOY_VERSION__
 */
class PluginsComponent extends MVCComponent implements AutosaveServiceInterface
{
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
            'com_plugins.plugin' => [],
        ];
    }
}
