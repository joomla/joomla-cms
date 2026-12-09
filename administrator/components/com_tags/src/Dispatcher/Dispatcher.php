<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_tags
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Tags\Administrator\Dispatcher;

use Joomla\CMS\Dispatcher\ComponentDispatcher;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * ComponentDispatcher class for com_tags
 *
 * @since  __DEPLOY_VERSION__
 */
class Dispatcher extends ComponentDispatcher
{
    /**
     * Method to check component access permission
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function checkAccess()
    {
        /**
         * The tag search is used by the tag field in any backend form (e.g. articles, contacts).
         * Users editing those items do not necessarily have access to com_tags, the results
         * are filtered by the user's view levels in the controller.
         */
        if ($this->input->getCmd('task') === 'tags.searchAjax') {
            return;
        }

        parent::checkAccess();
    }
}
