<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.autosave
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\System\Autosave\Extension;

use Joomla\Application\ApplicationEvents;
use Joomla\Application\Event\ApplicationEvent;
use Joomla\CMS\Autosave\AutosaveServiceInterface;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Application\AfterDispatchEvent;
use Joomla\CMS\Event\Model\AfterDeleteEvent as ModelAfterDeleteEvent;
use Joomla\CMS\Event\Model\AfterSaveEvent;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Event\User\AfterDeleteEvent;
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Toolbar\ToolbarButton;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\System\Autosave\DraftService;
use Joomla\Plugin\System\Autosave\DraftStore;
use Joomla\Plugin\System\Autosave\DraftView;
use Joomla\Plugin\System\Autosave\Exception\AutosaveException;
use Joomla\Plugin\System\Autosave\Response\JsonResponse;
use Joomla\Utilities\ArrayHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Adds autosave to administrator edit forms, and answers the draft requests of their script.
 *
 * @since  __DEPLOY_VERSION__
 */
final class Autosave extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /**
     * The draft operations of the com_ajax endpoint, by task.
     *
     * @var    string[]
     * @since  __DEPLOY_VERSION__
     */
    private const TASKS = [
        'draft.preserve' => 'preserve',
        'draft.detect'   => 'detect',
        'draft.read'     => 'read',
        'draft.discard'  => 'discard',
        'draft.close'    => 'close',
        'draft.release'  => 'release',
    ];

    /**
     * The HTTP status of the draft errors that are not about invalid values.
     *
     * @var    integer[]
     * @since  __DEPLOY_VERSION__
     */
    private const STATUS = [
        'authentication_required' => 401,
        'invalid_token'           => 403,
        'forbidden'               => 403,
        'draft_not_found'         => 404,
        'target_not_found'        => 404,
        'base_revision_conflict'  => 409,
        'checkout_conflict'       => 409,
        'draft_changed'           => 409,
        'draft_retired'           => 409,
        'revision_conflict'       => 409,
        'scope_conflict'          => 409,
        'draft_expired'           => 410,
        'payload_too_large'       => 413,
    ];

    /**
     * The draft service, created when a request needs it.
     *
     * @var    DraftService|null
     * @since  __DEPLOY_VERSION__
     */
    private ?DraftService $drafts = null;

    /**
     * The edit form of this request, with its context and data.
     *
     * @var    array{0: string, 1: Form, 2: mixed}|null
     * @since  __DEPLOY_VERSION__
     */
    private ?array $edit = null;

    /**
     * The submitted form whose item the model saved in this request, closed once the save succeeded.
     *
     * @var    array{context: string, target: string|null, state: string}|null
     * @since  __DEPLOY_VERSION__
     */
    private ?array $saved = null;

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
            'onAfterDispatch'        => 'onAfterDispatch',
            'onAjaxAutosave'         => 'onAjaxAutosave',
            'onContentAfterDelete'   => 'onContentAfterDelete',
            'onContentAfterSave'     => 'onContentAfterSave',
            'onContentPrepareForm'   => 'onContentPrepareForm',
            'onExtensionAfterDelete' => 'onExtensionAfterDelete',
            'onExtensionAfterSave'   => 'onExtensionAfterSave',
            'onUserAfterDeleteGroup' => 'onUserAfterDeleteGroup',
            'onUserAfterSaveGroup'   => 'onUserAfterSaveGroup',
            'onUserAfterDelete'      => 'onUserAfterDelete',
            // A controller ends a save with a redirect, which responds with this application event of the framework.
            ApplicationEvents::BEFORE_RESPOND => 'onApplicationBeforeRespond',
        ];
    }

    /**
     * Keep the edit form that the edit layout of this request displays.
     *
     * @param   PrepareFormEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onContentPrepareForm(PrepareFormEvent $event): void
    {
        $app = $this->getApplication();

        if ($this->edit !== null || !$app->isClient('administrator')) {
            return;
        }

        // FormController redirects to the edit layout of its view, e.g. option=com_content&view=article&layout=edit.
        $input  = $app->getInput();
        $option = $input->getCmd('option', '');

        if ($option === '' || $input->getCmd('task', '') !== '' || !\in_array($input->getCmd('layout', ''), ['edit', 'modal'], true)) {
            return;
        }

        try {
            $component = $app->bootComponent($option);
        } catch (\Throwable) {
            return;
        }

        $context  = $option . '.' . $input->getCmd('view', '');
        $contexts = $component instanceof AutosaveServiceInterface ? $component->getAutosaveContexts() : [];
        $form     = $event->getForm();

        // The model names the form after its context, e.g. com_content.article, or com_fields.field.com_content.article.
        $name = $form->getName();

        if (!\is_array($contexts[$context] ?? null) || ($name !== $context && !str_starts_with($name, $context . '.'))) {
            return;
        }

        $this->edit = [$context, $form, $event->getData()];
    }

    /**
     * Add the draft controls before the edit form that the component displayed.
     *
     * @param   AfterDispatchEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onAfterDispatch(AfterDispatchEvent $event): void
    {
        if ($this->edit === null) {
            return;
        }

        [$context, $form, $data] = $this->edit;
        $this->edit              = null;
        $app                     = $this->getApplication();
        $document                = $app->getDocument();

        if (!$document instanceof HtmlDocument) {
            return;
        }

        try {
            $this->loadLanguage();

            $data = \is_object($data) ? $data : (object) (array) $data;
            (new DraftView($this->drafts()))
                ->configure($app, $document, $app->getIdentity(), $context, $form, $data, (int) $this->params->get('interval', 30));

            // The status goes to the page toolbar, which stays in sight and is rendered after dispatch.
            // A page without the toolbar module, e.g. a modal edit layout, shows the status with the controls.
            $toolbar      = $app->getInput()->getCmd('tmpl') === 'component' ? null : $document->getToolbar('toolbar', false);
            $controls     = $this->render('default', $toolbar === null);

            if ($toolbar !== null) {
                $status = $toolbar->customButton('autosave-status')->html($this->render('status'));
                $items  = array_values(array_filter($toolbar->getItems(), static fn ($item): bool => $item !== $status));
                $help   = null;

                // The toolbar script aligns Inline Help, Help or Options to the right. The status ends the
                // action buttons before them, next to the Save buttons it reports on.
                foreach ($items as $index => $item) {
                    if ($item instanceof ToolbarButton && \in_array($item->getName(), ['inlinehelp', 'help', 'options'], true)) {
                        $help = $index;
                        break;
                    }
                }

                array_splice($items, $help ?? \count($items), 0, [$status]);
                $toolbar->setItems($items);
            }
        } catch (\Throwable $exception) {
            $app->getLogger()->warning('Optional draft controls could not be prepared.', ['exception_class' => $exception::class]);

            return;
        }

        // Adjust the component buffer, as the highlight plugin does.
        $document->setBuffer($controls . $document->getBuffer('component'), 'component');
    }

    /**
     * Remember the submitted draft of a content item that the model saved.
     *
     * @param   AfterSaveEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onContentAfterSave(AfterSaveEvent $event): void
    {
        $this->reconcileSave($event);
    }

    /**
     * Remember the submitted draft of an extension item, e.g. a module, that the model saved.
     *
     * @param   AfterSaveEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onExtensionAfterSave(AfterSaveEvent $event): void
    {
        $this->reconcileSave($event);
    }

    /**
     * Remember the submitted draft of a user group that the model saved.
     *
     * @param   AfterSaveEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onUserAfterSaveGroup(AfterSaveEvent $event): void
    {
        $this->reconcileSave($event);
    }

    /**
     * Close the draft of the submitted form once the save of its item succeeded, before the redirect is sent.
     *
     * The model saves the item before the save completes, e.g. ArticleModel still changes the featured state, and the
     * save can still fail. FormController then keeps the submitted values in the session and redirects to the form,
     * and the draft keeps its values. After a save that succeeded, FormController removes them from the session. A
     * save that ends with an error, e.g. an exception, responds with an error page instead of a redirect, so its draft
     * also keeps its values.
     *
     * @param   ApplicationEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onApplicationBeforeRespond(ApplicationEvent $event): void
    {
        $saved       = $this->saved;
        $this->saved = null;

        if ($saved === null || !empty($this->getApplication()->getUserState($saved['state']))) {
            return;
        }

        try {
            $this->drafts()->reconcileSave($saved['context'], $saved['target'], new Date('now', 'UTC'));
        } catch (\Throwable $exception) {
            $this->getApplication()->getLogger()->warning('Optional draft reconciliation failed.', ['exception_class' => $exception::class]);
        }
    }

    /**
     * Delete the drafts of a content item that the model deleted.
     *
     * @param   ModelAfterDeleteEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onContentAfterDelete(ModelAfterDeleteEvent $event): void
    {
        $this->deleteItemDrafts($event);
    }

    /**
     * Delete the drafts of an extension item, e.g. a module, that the model deleted.
     *
     * @param   ModelAfterDeleteEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onExtensionAfterDelete(ModelAfterDeleteEvent $event): void
    {
        $this->deleteItemDrafts($event);
    }

    /**
     * Delete the drafts of a user group that the model deleted.
     *
     * @param   ModelAfterDeleteEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onUserAfterDeleteGroup(ModelAfterDeleteEvent $event): void
    {
        $this->deleteItemDrafts($event);
    }

    /**
     * Delete the drafts of a deleted user.
     *
     * @param   AfterDeleteEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onUserAfterDelete(AfterDeleteEvent $event): void
    {
        $userId = ArrayHelper::getValue($event->getUser(), 'id', 0, 'int');

        if (!$event->getDeletingResult() || $userId <= 0) {
            return;
        }

        // A failure never changes the deletion of the user. The drafts of the user then expire.
        try {
            $this->drafts()->deleteOwner($userId);
        } catch (\Throwable $exception) {
            $this->getApplication()->getLogger()->warning('Optional draft deletion failed.', ['exception_class' => $exception::class]);
        }
    }

    /**
     * Execute one draft operation of the com_ajax endpoint.
     *
     * In the administrator, com_ajax refuses a user who is not logged in before this event, e.g. after the session
     * expired. The plugin also checks the client and the user, as com_ajax of the site does not.
     *
     * @param   AjaxEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onAjaxAutosave(AjaxEvent $event): void
    {
        $app   = $this->getApplication();
        $input = $app->getInput();
        $user  = $app->getIdentity();
        $app->setHeader('Cache-Control', 'no-store', true);

        try {
            if (!$app->isClient('administrator') || $user === null || $user->guest) {
                throw new AutosaveException('authentication_required', 'Authentication is required.');
            }

            if (!$user->authorise('core.login.admin')) {
                throw new AutosaveException('forbidden', 'Backend access is denied.');
            }

            // The script sends the token in the X-CSRF-Token header, which Session::checkToken() reads first.
            // A guest never gets here, so the check cannot redirect an expired session to the login page.
            if ($input->getMethod() !== 'POST' || !$app->checkToken()) {
                throw new AutosaveException('invalid_token', 'The security token is invalid.');
            }

            $operation = self::TASKS[$input->getCmd('task', '')] ?? null;
            $request   = json_decode($input->json->getRaw(), true, 32, JSON_THROW_ON_ERROR);

            if ($operation === null || !\is_array($request)) {
                throw new \InvalidArgumentException('The Autosave request is invalid.');
            }

            // The request changes nothing in the session. It releases the session without writing it, as com_installer
            // does for its update check, so it cannot write an older session over the request of a page that is saved
            // or left meanwhile.
            $app->getSession()->abort();

            $result = $this->drafts()->execute($operation, $request, $user, new Date('now', 'UTC'));
            $event->updateEventResult(new JsonResponse($this->formatResult($result), null, false, true));
        } catch (\InvalidArgumentException | \JsonException) {
            $this->failure($event, 'invalid_request', 'The Autosave request is invalid.', 400);
        } catch (AutosaveException $exception) {
            $this->failure($event, $exception->getErrorCode(), $exception->getMessage(), self::STATUS[$exception->getErrorCode()] ?? 422);
        } catch (\Throwable $exception) {
            // No payload, request, stack trace or exception text belongs in the response or in normal logs.
            $app->getLogger()->error('An unexpected Autosave request failure occurred.', ['exception_class' => $exception::class]);
            $this->failure($event, 'internal_error', 'The Autosave request could not be completed.', 500);
        }
    }

    /**
     * Remember the draft of the form that the model saved, which is closed once the save succeeded. A failure never
     * changes the save.
     *
     * The user's other drafts of the item stay, e.g. of another tab: they are offered as made before the last save.
     *
     * @param   AfterSaveEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function reconcileSave(AfterSaveEvent $event): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('administrator')) {
            return;
        }

        $input   = $app->getInput();
        $context = $event->getContext();
        $table   = $event->getItem();

        // ComponentDispatcher splits a task such as article.apply into the controller and its task before the save.
        $controller = $input->getCmd('controller', '');
        $task       = $input->getCmd('task', '');

        if (str_contains($task, '.')) {
            [$controller, $task] = explode('.', $task, 2);
        }

        // FormController is named after its item and AdminModel names its context after the model, e.g.
        // article.apply saves com_content.article. Other items saved by the same request keep their drafts.
        if (
            $input->getCmd('option', '') . '.' . $controller !== $context
            || !\in_array($task, DraftStore::SAVE_TASKS, true)
            || !$table instanceof Table
        ) {
            return;
        }

        try {
            // FormController reads the ID of the edited item from the request, also when Save as Copy stores a new row.
            $edited = (int) $input->getInt($table->getKeyName());
            $saved  = (int) $table->getId();

            // The saved row is the item of the submitted form, a new item, or a copy of the edited item. Any other
            // row that the same request saves leaves the draft open.
            $submitted = $event->getIsNew() ? $edited === 0 || $task === 'save2copy' : $edited === $saved;

            if ($saved <= 0 || !$submitted) {
                return;
            }

            // FormController keeps the values of a form whose save failed in the session, e.g. com_content.edit.article.data.
            $this->saved = [
                'context' => $context,
                'target'  => $edited ? (string) $edited : null,
                'state'   => $input->getCmd('option', '') . '.edit.' . $controller . '.data',
            ];
        } catch (\Throwable $exception) {
            $app->getLogger()->warning('Optional draft reconciliation failed.', ['exception_class' => $exception::class]);
        }
    }

    /**
     * Delete the drafts of all users of an item that the model deleted, as Versions deletes the versions of the item.
     *
     * AdminModel names the context after the model, e.g. com_content.article, as the drafts of its form are named. The
     * deleted table still holds the ID of the item. An item can be deleted outside the administrator too, e.g. through
     * the API, so every client deletes its drafts. A failure never changes the deletion.
     *
     * @param   ModelAfterDeleteEvent  $event  The event instance.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function deleteItemDrafts(ModelAfterDeleteEvent $event): void
    {
        $table = $event->getItem();

        if (!$table instanceof Table || (string) $table->getId() === '') {
            return;
        }

        try {
            $this->drafts()->deleteItem($event->getContext(), (string) $table->getId());
        } catch (\Throwable $exception) {
            $this->getApplication()->getLogger()->warning('Optional draft deletion failed.', ['exception_class' => $exception::class]);
        }
    }

    /**
     * Get the draft service, which only requests that need it create.
     *
     * @return  DraftService
     *
     * @since   __DEPLOY_VERSION__
     */
    private function drafts(): DraftService
    {
        return $this->drafts ??= new DraftService($this->getApplication(), new DraftStore($this->getDatabase()));
    }

    /**
     * Render a layout of the plugin.
     *
     * @param   string   $layout        The layout, default for the draft controls or status for the autosave status.
     * @param   boolean  $statusInline  Whether the draft controls show the status, on a page without the toolbar.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function render(string $layout, bool $statusInline = false): string
    {
        ob_start();

        // A layout that fails must not leave its output buffer open on the page.
        try {
            include PluginHelper::getLayoutPath('system', 'autosave', $layout);
        } finally {
            $html = ob_get_clean();
        }

        return $html;
    }

    /**
     * Answer the endpoint request with an error.
     *
     * @param   AjaxEvent  $event    The event instance.
     * @param   string     $code     The error code, e.g. draft_not_found.
     * @param   string     $message  The error message.
     * @param   integer    $status   The HTTP status.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function failure(AjaxEvent $event, string $code, string $message, int $status): void
    {
        $this->getApplication()->setHeader('status', $status, true);
        $event->updateEventResult(new JsonResponse(['code' => $code], $message, true, true));
    }

    /**
     * Format the dates of an endpoint result as UTC ISO 8601, and the dates of listed drafts for display.
     *
     * @param   array  $result  The result of the draft operation.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    private function formatResult(array $result): array
    {
        if (isset($result['modified'])) {
            $result['modified'] = (new Date($result['modified'], 'UTC'))->format('Y-m-d\\TH:i:s\\Z');
        }

        // The listed drafts show their dates as Versions shows the dates of versions, in the user's time zone.
        foreach ($result['candidates'] ?? [] as $index => $draft) {
            $result['candidates'][$index] = [
                'modified_label' => HTMLHelper::_('date', $draft['modified'], Text::_('DATE_FORMAT_LC6')),
                'expires_label'  => HTMLHelper::_('date', $draft['expires'], Text::_('DATE_FORMAT_LC6')),
                'modified'       => (new Date($draft['modified'], 'UTC'))->format('Y-m-d\\TH:i:s\\Z'),
                'expires'        => (new Date($draft['expires'], 'UTC'))->format('Y-m-d\\TH:i:s\\Z'),
            ] + $draft;
        }

        return $result;
    }
}
