<?php

/**
 * @package     Joomla.Site
 * @subpackage  com_privacy
 *
 * @copyright   (C) 2019 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Privacy\Site\Controller;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Privacy\Site\Model\ConfirmModel;
use Joomla\Component\Privacy\Site\Model\RemindModel;
use Joomla\Component\Privacy\Site\Model\RequestModel;

\defined('_JEXEC') or die;

/**
 * Request action controller class.
 *
 * @since  3.9.0
 */
class RequestController extends BaseController
{
    /**
     * Method to confirm the information request.
     *
     * @return  boolean
     *
     * @since   3.9.0
     */
    public function confirm()
    {
        // Check the request token.
        $this->checkToken('post');

        // Submitting and confirming information requests is restricted to authenticated users
        if ($this->app->getIdentity()->guest) {
            $this->setRedirect(
                Route::_('index.php?option=com_users&view=login&return=' . base64_encode('index.php?option=com_privacy&view=confirm'), false),
                Text::_('JGLOBAL_YOU_MUST_LOGIN_FIRST'),
                'error'
            );

            return false;
        }

        /** @var ConfirmModel $model */
        $model = $this->getModel('Confirm', 'Site');
        $model->setUseExceptions(true);
        $data  = $this->input->post->get('jform', [], 'array');

        try {
            $return = $model->confirmRequest($data);
        } catch (\Exception $e) {
            // Confirm failed.
            // Go back to the confirm form.
            $message = Text::sprintf('COM_PRIVACY_ERROR_CONFIRMING_REQUEST_FAILED', $e->getMessage());
            $this->setRedirect(Route::_('index.php?option=com_privacy&view=confirm', false), $message, 'notice');

            return false;
        }

        // Check for a hard error.
        if ($return instanceof \Exception) {
            // Get the error message to display.
            if ($this->app->get('error_reporting')) {
                $message = $return->getMessage();
            } else {
                $message = Text::_('COM_PRIVACY_ERROR_CONFIRMING_REQUEST');
            }

            // Go back to the confirm form.
            $this->setRedirect(Route::_('index.php?option=com_privacy&view=confirm', false), $message, 'error');

            return false;
        }

        // Confirm succeeded.
        $this->setRedirect(Route::_(Uri::root()), Text::_('COM_PRIVACY_CONFIRM_REQUEST_SUCCEEDED'), 'info');

        return true;
    }

    /**
     * Method to submit an information request.
     *
     * @return  boolean
     *
     * @since   3.9.0
     */
    public function submit()
    {
        // Check the request token.
        $this->checkToken('post');

        // Submitting and confirming information requests is restricted to authenticated users
        if ($this->app->getIdentity()->guest) {
            $this->setRedirect(
                Route::_('index.php?option=com_users&view=login&return=' . base64_encode('index.php?option=com_privacy&view=request'), false),
                Text::_('JGLOBAL_YOU_MUST_LOGIN_FIRST'),
                'error'
            );

            return false;
        }

        /** @var RequestModel $model */
        $model = $this->getModel('Request', 'Site');
        $model->setUseExceptions(true);
        $data  = $this->input->post->get('jform', [], 'array');

        try {
            $return = $model->createRequest($data);
        } catch (\Exception $e) {
            // Confirm failed.
            // Go back to the confirm form.
            $message = Text::sprintf('COM_PRIVACY_ERROR_CREATING_REQUEST_FAILED', $e->getMessage());
            $this->setRedirect(Route::_('index.php?option=com_privacy&view=request', false), $message, 'notice');

            return false;
        }

        // Check for a hard error.
        if ($return instanceof \Exception) {
            // Get the error message to display.
            if ($this->app->get('error_reporting')) {
                $message = $return->getMessage();
            } else {
                $message = Text::_('COM_PRIVACY_ERROR_CREATING_REQUEST');
            }

            // Go back to the confirm form.
            $this->setRedirect(Route::_('index.php?option=com_privacy&view=request', false), $message, 'error');

            return false;
        }

        // Confirm succeeded.
        $this->setRedirect(Route::_(Uri::root()), Text::_('COM_PRIVACY_CREATE_REQUEST_SUCCEEDED'), 'info');

        return true;
    }

    /**
     * Method to extend the privacy consent.
     *
     * @return  boolean
     *
     * @since   3.9.0
     */
    public function remind()
    {
        // Check the request token.
        $this->checkToken('post');

        /** @var RemindModel $model */
        $model = $this->getModel('Remind', 'Site');
        $model->setUseExceptions(true);
        $data  = $this->input->post->get('jform', [], 'array');

        try {
            $return = $model->remindRequest($data);
        } catch (\Exception $e) {
            // Confirm failed.
            // Go back to the confirm form.
            $message = Text::sprintf('COM_PRIVACY_ERROR_CONFIRMING_REMIND_FAILED', $e->getMessage());
            $this->setRedirect(Route::_('index.php?option=com_privacy&view=remind', false), $message, 'notice');

            return false;
        }

        // Check for a hard error.
        if ($return instanceof \Exception) {
            // Get the error message to display.
            if ($this->app->get('error_reporting')) {
                $message = $return->getMessage();
            } else {
                $message = Text::_('COM_PRIVACY_ERROR_REMIND_REQUEST');
            }

            // Go back to the confirm form.
            $this->setRedirect(Route::_('index.php?option=com_privacy&view=remind', false), $message, 'error');

            return false;
        }

        // Confirm succeeded.
        $this->setRedirect(Route::_(Uri::root()), Text::_('COM_PRIVACY_CONFIRM_REMIND_SUCCEEDED'), 'info');

        return true;
    }
}
