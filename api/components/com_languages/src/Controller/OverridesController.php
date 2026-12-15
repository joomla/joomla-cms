<?php

/**
 * @package     Joomla.API
 * @subpackage  com_languages
 *
 * @copyright   (C) 2019 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Languages\Api\Controller;

use Doctrine\Inflector\InflectorFactory;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception;
use Tobscure\JsonApi\Exception\InvalidParameterException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The overrides controller
 *
 * @since  4.0.0
 */
class OverridesController extends ApiController
{
    /**
     * The content type of the item.
     *
     * @var    string
     * @since  4.0.0
     */
    protected $contentType = 'overrides';

    /**
     * The default view for the display method.
     *
     * @var    string
     * @since  3.0
     */
    protected $default_view = 'overrides';

    /**
     * Basic display of an item view
     *
     * @param   integer  $id  The primary key to display. Leave empty if you want to retrieve data from the request
     *
     * @return  static  A \JControllerLegacy object to support chaining.
     *
     * @since   4.0.0
     */
    public function displayItem($id = null)
    {
        $this->modelState->set('filter.language', $this->getLanguageFromInput());
        $this->modelState->set('filter.client', $this->getClientFromInput());

        return parent::displayItem($id);
    }

    /**
     * Basic display of a list view
     *
     * @return  static  A \JControllerLegacy object to support chaining.
     *
     * @since   4.0.0
     */
    public function displayList()
    {
        $this->modelState->set('filter.language', $this->getLanguageFromInput());
        $this->modelState->set('filter.client', $this->getClientFromInput());

        return parent::displayList();
    }

    /**
     * Method to save a record.
     *
     * @param   integer  $recordKey  The primary key of the item (if exists)
     *
     * @return  integer  The record ID on success, false on failure
     *
     * @since   4.0.0
     */
    protected function save($recordKey = null)
    {
        $inflector = InflectorFactory::create()->build();
        $modelName = $inflector->singularize($this->contentType);

        /** @var \Joomla\CMS\MVC\Model\AdminModel $model */
        $model = $this->getModel($modelName);

        if (!$model) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'));
        }

        $model->setState('filter.language', $this->getLanguageFromInput());
        $model->setState('filter.client', $this->getClientFromInput());

        $data = $this->input->get('data', json_decode($this->input->json->getRaw(), true), 'array');

        if ($recordKey !== null) {
            $item = $model->getItem($recordKey);

            if ($item->key === '') {
                throw new Exception\ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
            }

            // The request names the override in its path and changes what its body names
            $data['id'] = $recordKey;
            $data['key']      ??= $item->key;
            $data['override'] ??= $item->override;
        }

        // @todo: Not the cleanest thing ever but it works...
        Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_languages/forms');

        // Validate the posted data.
        $form = $model->getForm($data, false);

        if (!$form) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_FORM_CREATE'));
        }

        // Test whether the data is valid.
        $validData = $model->validate($form, $data);

        // Check for validation errors.
        if ($validData === false) {
            $errors   = $model->getErrors();
            $messages = [];

            for ($i = 0, $n = \count($errors); $i < $n && $i < 3; $i++) {
                if ($errors[$i] instanceof \Exception) {
                    $messages[] = "{$errors[$i]->getMessage()}";
                } else {
                    $messages[] = "{$errors[$i]}";
                }
            }

            throw new InvalidParameterException(implode("\n", $messages));
        }

        if (!isset($validData['tags'])) {
            $validData['tags'] = [];
        }

        if (!$model->save($validData)) {
            throw new Exception\Save(Text::sprintf('JLIB_APPLICATION_ERROR_SAVE_FAILED', $model->getError()));
        }

        return $validData['key'];
    }

    /**
     * Method to edit an existing record.
     *
     * An override is a line in a file and not a row of a table, so the generic method of the API controller cannot
     * be used here.
     *
     * @return  static  A \JControllerLegacy object to support chaining.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function edit()
    {
        $recordId = $this->input->get('id', '', 'string');

        if ($recordId === '') {
            throw new Exception\ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        if (!$this->allowEdit()) {
            throw new NotAllowed('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED', 403);
        }

        $this->displayItem($this->save($recordId));

        return $this;
    }

    /**
     * Removes an item.
     *
     * An override is a line in a file and not a row of a table, so the generic method of the API controller cannot
     * be used here.
     *
     * @param   integer  $id  The primary key to delete item.
     *
     * @return  void
     *
     * @since   4.0.0
     */
    public function delete($id = null)
    {
        $id = $this->input->get('id', '', 'string');

        if ($id === '') {
            throw new Exception\ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        if (!$this->allowDelete()) {
            throw new NotAllowed('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED', 403);
        }

        $this->modelState->set('filter.language', $this->getLanguageFromInput());
        $this->modelState->set('filter.client', $this->getClientFromInput());

        $model = $this->getModel($this->contentType, '', ['ignore_request' => true, 'state' => $this->modelState]);

        if (!$model) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'));
        }

        $item = $this->getModel('override', '', ['ignore_request' => true, 'state' => $this->modelState])->getItem($id);

        if ($item->key === '') {
            throw new Exception\ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        if ($model->delete([$id]) === false) {
            throw new \RuntimeException($model->getError() ?: Text::_('JLIB_APPLICATION_ERROR_DELETE'), 500);
        }

        $this->app->setHeader('status', 204);
    }

    /**
     * Get client code from input
     *
     * @return string
     *
     * @since 4.0.0
     */
    private function getClientFromInput()
    {
        return $this->input->exists('app') ? $this->input->get('app') : $this->input->post->get('app');
    }

    /**
     * Get language code from input
     *
     * @return string
     *
     * @since 4.0.0
     */
    private function getLanguageFromInput()
    {
        return $this->input->exists('lang_code') ?
            $this->input->get('lang_code') : $this->input->post->get('lang_code');
    }
}
