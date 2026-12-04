<?php

/**
 * @package     Joomla.Site
 * @subpackage  com_contact
 *
 * @copyright   (C) 2017 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Contact\Site\Dispatcher;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Dispatcher\ComponentDispatcher;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * ComponentDispatcher class for com_contact
 *
 * @since  4.0.0
 */
class Dispatcher extends ComponentDispatcher
{
    /**
     * Dispatch a controller task. Redirecting the user if appropriate.
     *
     * @return  void
     *
     * @since   4.0.0
     */
    public function dispatch()
    {
        if ($this->input->get('view') === 'contacts' && $this->input->get('layout') === 'modal') {
            if (!$this->app->getIdentity()->authorise('core.create', 'com_contact')) {
                $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'warning');

                return;
            }

            $this->app->getLanguage()->load('com_contact', JPATH_ADMINISTRATOR);
        }

        parent::dispatch();
    }

    /**
     * Method to check component access permission, sends guests without permission from the contact form to the login.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function checkAccess()
    {
        parent::checkAccess();

        $user = $this->app->getIdentity();

        if (!$user->guest || $this->input->get('view') !== 'form' || $this->input->getCmd('task', 'display') !== 'display') {
            return;
        }

        // Let the view decide when guests have a permission for the form, guests have no own contact
        $action = $this->input->getInt('id') ? 'core.edit' : 'core.create';

        if (
            $this->input->get('layout') !== 'linkedcontact'
            && ($user->authorise($action, 'com_contact') || \count($user->getAuthorisedCategories('com_contact', $action)))
        ) {
            return;
        }

        // No redirect for JSON and other non-HTML requests
        if ($this->input->getCmd('format', 'html') !== 'html') {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->app->enqueueMessage(Text::_('JGLOBAL_YOU_MUST_LOGIN_FIRST'), 'notice');
        $this->app->redirect(
            Route::_('index.php?option=com_users&view=login&return=' . base64_encode(Uri::getInstance()->toString()), false)
        );
    }
}
