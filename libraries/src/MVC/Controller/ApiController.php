<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2019 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\MVC\Controller;

use Doctrine\Inflector\InflectorFactory;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\CMS\MVC\Model\State;
use Joomla\CMS\MVC\View\JsonApiView;
use Joomla\CMS\Response\JsonResponse;
use Joomla\Component\Fields\Administrator\Helper\FieldsHelper;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Tobscure\JsonApi\Exception\InvalidParameterException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Base class for a Joomla API Controller
 *
 * Controller (controllers are where you put all the actual code) Provides basic
 * functionality, such as rendering views (aka displaying templates).
 *
 * @since  4.0.0
 */
class ApiController extends BaseController
{
    /**
     * The Application. Redeclared to show this class requires a web application.
     *
     * @var    CMSWebApplicationInterface
     * @since  5.0.0
     */
    protected $app;

    /**
     * The content type of the item.
     *
     * @var    string
     * @since  4.0.0
     */
    protected $contentType;

    /**
     * The URL option for the component.
     *
     * @var    string
     * @since  4.0.0
     */
    protected $option;

    /**
     * The prefix to use with controller messages.
     *
     * @var    string
     * @since  4.0.0
     */
    protected $text_prefix;

    /**
     * The context for storing internal data, e.g. record.
     *
     * @var    string
     * @since  4.0.0
     */
    protected $context;

    /**
     * Items on a page
     *
     * @var  integer
     */
    protected $itemsPerPage = 20;

    /**
     * The model state to inject
     *
     * @var  State|\Joomla\Registry\Registry
     *
     * @todo   Remove the State type hint in Joomla 7.0 since it will be removed see State class
     */
    protected $modelState;

    /**
     * Constructor.
     *
     * @param   array                        $config   An optional associative array of configuration settings.
     *                                                 Recognized key values include 'name', 'default_task',
     *                                                 'model_path', and 'view_path' (this list is not meant to be
     *                                                 comprehensive).
     * @param   ?MVCFactoryInterface         $factory  The factory.
     * @param   ?CMSWebApplicationInterface  $app      The Application for the dispatcher
     * @param   ?Input                       $input    Input
     *
     * @throws  \Exception
     * @since   4.0.0
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null, ?CMSWebApplicationInterface $app = null, ?Input $input = null)
    {
        $this->modelState = new Registry();

        parent::__construct($config, $factory, $app, $input);

        // Guess the option as com_NameOfController
        if (empty($this->option)) {
            $this->option = ComponentHelper::getComponentName($this, $this->getName());
        }

        // Guess the \Text message prefix. Defaults to the option.
        if (empty($this->text_prefix)) {
            $this->text_prefix = strtoupper($this->option);
        }

        // Guess the context as the suffix, eg: OptionControllerContent.
        if (empty($this->context)) {
            $r = null;

            if (!preg_match('/(.*)Controller(.*)/i', \get_class($this), $r)) {
                throw new \Exception(Text::sprintf('JLIB_APPLICATION_ERROR_GET_NAME', __METHOD__), 500);
            }

            $this->context = str_replace('\\', '', strtolower($r[2]));
        }
    }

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
        if ($id === null) {
            $id = $this->input->get('id', 0, 'int');
        }

        $viewType   = $this->app->getDocument()->getType();
        $viewName   = $this->input->get('view', $this->default_view);
        $viewLayout = $this->input->get('layout', 'default', 'string');

        try {
            /** @var JsonApiView $view */
            $view = $this->getView(
                $viewName,
                $viewType,
                '',
                ['base_path' => $this->basePath, 'layout' => $viewLayout, 'contentType' => $this->contentType]
            );
        } catch (\Exception $e) {
            throw new \RuntimeException($e->getMessage());
        }

        $inflector = InflectorFactory::create()->build();
        $modelName = $this->input->get('model', $inflector->singularize($this->contentType));

        // Create the model, ignoring request data so we can safely set the state in the request from the controller
        $model = $this->getModel($modelName, '', ['ignore_request' => true, 'state' => $this->modelState]);

        if (!$model) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'));
        }

        try {
            $modelName = $model->getName();
        } catch (\Exception $e) {
            throw new \RuntimeException($e->getMessage());
        }

        $model->setState($modelName . '.id', $id);

        // Push the model into the view (as default)
        $view->setModel($model, true);

        $view->setDocument($this->app->getDocument());
        $view->displayItem();

        return $this;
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
        // Assemble pagination information (using recommended JsonApi pagination notation for offset strategy)
        $paginationInfo = $this->input->get('page', [], 'array');
        $limit          = null;
        $offset         = null;

        if (\array_key_exists('offset', $paginationInfo)) {
            $offset = $paginationInfo['offset'];
            $this->modelState->set($this->context . '.limitstart', (int) $offset);
        }

        if (\array_key_exists('limit', $paginationInfo)) {
            $limit = $paginationInfo['limit'];
            $this->modelState->set($this->context . '.list.limit', (int) $limit);
        }

        $viewType   = $this->app->getDocument()->getType();
        $viewName   = $this->input->get('view', $this->default_view);
        $viewLayout = $this->input->get('layout', 'default', 'string');

        try {
            /** @var JsonApiView $view */
            $view = $this->getView(
                $viewName,
                $viewType,
                '',
                ['base_path' => $this->basePath, 'layout' => $viewLayout, 'contentType' => $this->contentType]
            );
        } catch (\Exception $e) {
            throw new \RuntimeException($e->getMessage());
        }

        $modelName = $this->input->get('model', $this->contentType);

        /** @var ListModel $model */
        $model = $this->getModel($modelName, '', ['ignore_request' => true, 'state' => $this->modelState]);

        if (!$model) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'));
        }

        // Push the model into the view (as default)
        $view->setModel($model, true);

        /**
         * Check the currently set order values in the modelstate against the valid filters
         */
        if (
            $this->modelState->get('list.ordering')
            && !$model->isValidFilterColumn($this->modelState->get('list.ordering'))
        ) {
            $model->setState('list.ordering', null);
        }

        if (
            $this->modelState->get('list.direction')
            && !\in_array(strtolower($this->modelState->get('list.direction')), ['asc', 'desc'], true)
        ) {
            $model->setState('list.direction', 'asc');
        }

        if ($offset) {
            $model->setState('list.start', (int) $offset);
        }

        /**
         * Sanity check we don't have too much data being requested as regularly in html we automatically set it back to
         * the last page of data. If there isn't a limit start then set
         */
        if ($limit) {
            $model->setState('list.limit', (int) $limit);
        } else {
            $model->setState('list.limit', $this->itemsPerPage);
        }

        if (!\is_null($offset) && $offset > $model->getTotal()) {
            throw new Exception\ResourceNotFound();
        }

        $view->setDocument($this->app->getDocument());

        $view->displayList();

        return $this;
    }

    /**
     * Removes an item.
     *
     * @param   integer  $id  The primary key to delete item.
     *
     * @return  void
     *
     * @since   4.0.0
     */
    public function delete($id = null)
    {
        $inflector = InflectorFactory::create()->build();
        $modelName = $this->input->get('model', $inflector->singularize($this->contentType));

        /** @var \Joomla\CMS\MVC\Model\AdminModel $model */
        $model = $this->getModel($modelName, '', ['ignore_request' => true]);

        if (!$model) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'));
        }

        try {
            $table = $model->getTable();
        } catch (\Exception $e) {
            throw new \RuntimeException($e->getMessage());
        }

        if ($id === null) {
            $id = $this->input->getInt('id');
        }

        if (empty($id)) {
            throw new Exception\ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        // Not every key is an integer, e.g. language overrides use the constant as key
        $recordIds = (array) $id;

        $key = $table->getKeyName();

        // Access check.
        foreach ($recordIds as $recordId) {
            if (!$this->allowDelete([$key => $recordId], $key)) {
                throw new NotAllowed('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED', 403);
            }
        }

        // Remove the item.
        if (!$model->delete($recordIds)) {
            if ($model->getError() !== false) {
                throw new \RuntimeException($model->getError(), 500);
            }

            // If the model has set a 409 status code in the session, we return a 409 http status codee
            if ($this->app->getSession()->get('http_status_code_409', false)) {
                $this->app->getSession()->clear('http_status_code_409');
                $this->app->setHeader('status', 409, true);
                $this->app->setHeader('Content-Type', 'application/json');
                $this->app->sendHeaders();
                $body = [
                    'status'  => 'Conflict',
                    'code'    => 409,
                    'message' => 'Resource not in state that can be deleted, must be trashed before it can be deleted',
                ];
                echo new JsonResponse($body);
                $this->app->close();
            }

            // The delete was refused without an error (e.g. vetoed by a plugin), so it must not be reported as success
            $this->app->setHeader('status', 409, true);
            $this->app->setHeader('Content-Type', 'application/json');
            $this->app->sendHeaders();
            $body = [
                'status'  => 'Conflict',
                'code'    => 409,
                'message' => Text::_('JLIB_APPLICATION_ERROR_DELETE'),
            ];
            echo new JsonResponse($body);
            $this->app->close();
        }

        // If the model has set a 404 status code in the session, we return a 404 http status codee
        if ($this->app->getSession()->get('http_status_code_404', false)) {
            $this->app->getSession()->clear('http_status_code_404');
            $this->app->setHeader('status', 404, true);
            $this->app->setHeader('Content-Type', 'application/json');
            $this->app->sendHeaders();
            $body = [
                'status'  => 'not found',
                'code'    => 404,
                'message' => 'Resource not found',
            ];
            echo new JsonResponse($body);
            $this->app->close();
        }

        $this->app->setHeader('status', 204);
    }

    /**
     * Method to add a new record.
     *
     * @return  void
     *
     * @since   4.0.0
     * @throws  NotAllowed
     * @throws  \RuntimeException
     */
    public function add()
    {
        $data = $this->input->get('data', json_decode($this->input->json->getRaw(), true), 'array');

        // Access check.
        if (!$this->allowAdd($data)) {
            throw new NotAllowed('JLIB_APPLICATION_ERROR_CREATE_RECORD_NOT_PERMITTED', 403);
        }

        $recordId = $this->save();

        $this->displayItem($recordId);
    }

    /**
     * Method to edit an existing record.
     *
     * @return  static  A \JControllerLegacy object to support chaining.
     *
     * @since   4.0.0
     */
    public function edit()
    {
        /** @var \Joomla\CMS\MVC\Model\AdminModel $model */
        $inflector = InflectorFactory::create()->build();
        $model     = $this->getModel($inflector->singularize($this->contentType));

        if (!$model) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'));
        }

        try {
            $table = $model->getTable();
        } catch (\Exception $e) {
            throw new \RuntimeException($e->getMessage());
        }

        $recordId = $this->input->getInt('id');

        if (!$recordId) {
            throw new Exception\ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        $key = $table->getKeyName();

        // Access check.
        if (!$this->allowEdit([$key => $recordId], $key)) {
            throw new NotAllowed('JLIB_APPLICATION_ERROR_CREATE_RECORD_NOT_PERMITTED', 403);
        }

        // Attempt to check-out the new record for editing and redirect.
        if ($table->hasField('checked_out') && !$model->checkout($recordId)) {
            // Check-out failed, display a notice but allow the user to see the record.
            throw new Exception\CheckinCheckout(Text::sprintf('JLIB_APPLICATION_ERROR_CHECKOUT_FAILED', $model->getError()));
        }

        $this->save($recordId);
        $this->displayItem($recordId);

        return $this;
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
        /** @var \Joomla\CMS\MVC\Model\AdminModel $model */
        $inflector = InflectorFactory::create()->build();
        $model     = $this->getModel($inflector->singularize($this->contentType));

        if (!$model) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'));
        }

        try {
            $table = $model->getTable();
        } catch (\Exception $e) {
            throw new \RuntimeException($e->getMessage());
        }

        $key        = $table->getKeyName();
        $data       = $this->input->get('data', json_decode($this->input->json->getRaw(), true), 'array');
        $checkin    = property_exists($table, $table->getColumnAlias('checked_out'));
        $data[$key] = $recordKey;

        // Stored values of the fields which are not in the PATCH request
        $storedValues = [];

        if ($this->input->getMethod() === 'PATCH') {
            if ($recordKey && $table->load($recordKey)) {
                $fields = $table->getFields();

                foreach ($fields as $field) {
                    if (\array_key_exists($field->Field, $data)) {
                        continue;
                    }

                    $data[$field->Field]         = $table->{$field->Field};
                    $storedValues[$field->Field] = $table->{$field->Field};
                }
            }
        }

        $data = $this->preprocessSaveData($data);

        // @todo: Not the cleanest thing ever but it works...
        Form::addFormPath(JPATH_ADMINISTRATOR . '/components/' . $this->option . '/forms');

        // Needs to be set because com_fields needs the data in jform to determine the assigned catid
        $this->input->set('jform', $data);

        // Validate the posted data.
        $form = $model->getForm($data, false);

        if (!$form) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_FORM_CREATE'));
        }

        // A partial update keeps the custom fields it does not name, so they are validated with their stored values
        if ($this->input->getMethod() === 'PATCH' && $recordKey) {
            $data = $this->addStoredCustomFieldValues($form, $data);
        }

        // Test whether the data is valid.
        $validData = $model->validate($form, $data);

        // Check for validation errors.
        if ($validData === false) {
            $errors   = $model->getErrors();
            $messages = [];

            // Push up to three validation messages out to the user.
            for ($i = 0, $n = \count($errors); $i < $n && $i < 3; $i++) {
                if ($errors[$i] instanceof \Exception) {
                    $messages[] = "{$errors[$i]->getMessage()}";
                } else {
                    $messages[] = "{$errors[$i]}";
                }
            }

            throw new InvalidParameterException(implode("\n", $messages));
        }

        // Stored values are already in UTC, so don't let the SERVER_UTC / USER_UTC form filter convert them a second time
        foreach ($storedValues as $field => $value) {
            if (!\array_key_exists($field, $validData)) {
                continue;
            }

            if (\in_array(strtoupper($form->getFieldAttribute($field, 'filter', '')), ['SERVER_UTC', 'USER_UTC'], true)) {
                $validData[$field] = $value;
            }
        }

        if (!isset($validData['tags'])) {
            $validData['tags'] = [];
        }

        // Attempt to save the data.
        if (!$model->save($validData)) {
            throw new Exception\Save(Text::sprintf('JLIB_APPLICATION_ERROR_SAVE_FAILED', $model->getError()));
        }

        try {
            $modelName = $model->getName();
        } catch (\Exception $e) {
            throw new \RuntimeException($e->getMessage());
        }

        // Ensure we have the record ID in case we created a new article
        $recordId = $model->getState($modelName . '.id');

        if ($recordId === null) {
            throw new Exception\CheckinCheckout(Text::sprintf('JLIB_APPLICATION_ERROR_CHECKIN_FAILED', $model->getError()));
        }

        // Save succeeded, so check-in the record.
        if ($checkin && $model->checkin($recordId) === false) {
            throw new Exception\CheckinCheckout(Text::sprintf('JLIB_APPLICATION_ERROR_CHECKIN_FAILED', $model->getError()));
        }

        return $recordId;
    }

    /**
     * Adds the stored values of the custom fields a partial update does not name.
     *
     * @param   Form   $form  The form of the record
     * @param   array  $data  The data of the request, with the key of the record
     *
     * @return  array  The data with the values of the custom fields
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function addStoredCustomFieldValues(Form $form, array $data): array
    {
        $formFields = $form->getGroup('com_fields');
        $parts      = FieldsHelper::extract($form->getName());

        if (!$formFields || !$parts) {
            return $data;
        }

        $named = isset($data['com_fields']) && \is_array($data['com_fields']) ? $data['com_fields'] : [];

        foreach (FieldsHelper::getFields($parts[0] . '.' . $parts[1], (object) $data) as $field) {
            if (\array_key_exists($field->name, $named) || !$form->getField($field->name, 'com_fields')) {
                continue;
            }

            $named[$field->name] = $field->rawvalue;
        }

        $data['com_fields'] = $named;

        return $data;
    }

    /**
     * Method to check if you can edit an existing record.
     *
     * Extended classes can override this if necessary.
     *
     * @param   array   $data  An array of input data.
     * @param   string  $key   The name of the key for the primary key; default is id.
     *
     * @return  boolean
     *
     * @since   4.0.0
     */
    protected function allowEdit($data = [], $key = 'id')
    {
        $user     = $this->app->getIdentity();
        $recordId = isset($data[$key]) ? (int) $data[$key] : 0;

        /**
         * @deprecated Remove in Joomla 8.0
         * This check acts as a safety net for third-party extensions that do not extend ApiDispatcher.
         */
        if (!$user->authorise('core.api', $this->option)) {
            return false;
        }

        // No record: fall back to the component permission.
        if (!$recordId) {
            return $user->authorise('core.edit', $this->option);
        }

        $inflector = InflectorFactory::create()->build();
        $asset     = $this->option . '.' . $inflector->singularize($this->contentType) . '.' . $recordId;

        // Check edit on the record asset (explicit or inherited)
        if ($user->authorise('core.edit', $asset)) {
            return true;
        }

        $table = $this->getModel($inflector->singularize($this->contentType))->getTable();

        // Check edit own on the record asset (explicit or inherited)
        if ($table->hasField('created_by') && $user->authorise('core.edit.own', $asset)) {
            // Existing record already has an owner, get it
            $table->load($recordId);

            if (empty($table->getId())) {
                return false;
            }

            // Grant if current user is owner of the record
            return $user->id == $table->created_by;
        }

        return false;
    }

    /**
     * Method to check if you can add a new record.
     *
     * Extended classes can override this if necessary.
     *
     * @param   array  $data  An array of input data.
     *
     * @return  boolean
     *
     * @since   4.0.0
     */
    protected function allowAdd($data = [])
    {
        $user = $this->app->getIdentity();

        /**
         * @deprecated Remove in Joomla 8.0
         * This check acts as a safety net for third-party extensions that do not extend ApiDispatcher.
         */
        if (!$user->authorise('core.api', $this->option)) {
            return false;
        }

        return $user->authorise('core.create', $this->option) || \count($user->getAuthorisedCategories($this->option, 'core.create'));
    }

    /**
     * Method to check if it's allowed to delete a record
     *
     * @param array  $data An array of input data.
     * @param string  $key The name of the key for the primary key; default is id.
     *
     * @return  boolean
     *
     * @note    Parameters will be extended in Joomla 8.0, update definition to allowDelete($data = [], $key = 'id').
     *          Reference CategoriesController::allowDelete() and FieldsController::allowDelete() for examples.
     *
     * @since   5.4.8
     * @since   6.1.3
     */
    protected function allowDelete(): bool
    {
        $user = $this->app->getIdentity();

        /**
         * @deprecated Remove in Joomla 8.0
         * This check acts as a safety net for third-party extensions that do not extend ApiDispatcher.
         */
        if (!$user->authorise('core.api', $this->option)) {
            return false;
        }

        return $user->authorise('core.delete', $this->option);
    }

    /**
     * Method to allow extended classes to manipulate the data to be saved for an extension.
     *
     * @param   array  $data  An array of input data.
     *
     * @return  array
     *
     * @since   4.0.0
     */
    protected function preprocessSaveData(array $data): array
    {
        return $data;
    }
}
