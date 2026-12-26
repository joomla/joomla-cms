<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.autosave
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\System\Autosave;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Autosave\AutosaveServiceInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Form\Form;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Table\Table;
use Joomla\CMS\User\User;
use Joomla\Plugin\System\Autosave\Exception\AutosaveException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Describes the drafts of an item that an AdminModel saves to a table, e.g. an article.
 *
 * Access follows FormController: the form of an existing item is shown only while the controller holds its ID
 * for editing, which FormController::edit() does after allowEdit() and the checkout succeeded. Like a save, the
 * later requests of the form do not need the ID to be held, so closing the item in another tab does not stop them.
 *
 * @since  __DEPLOY_VERSION__
 */
final class DraftProvider
{
    /**
     * Table columns that change without the item itself being saved.
     *
     * Nested tables rewrite lft, rgt, level and path when other nodes move.
     *
     * @var    string[]
     * @since  __DEPLOY_VERSION__
     */
    private const VOLATILE_COLUMNS = ['checked_out', 'checked_out_time', 'hits', 'lft', 'rgt', 'level', 'path'];

    /**
     * Constructor.
     *
     * @param   string                   $context      The draft context, e.g. com_content.article.
     * @param   string[]                 $scope        The request variables that tell where a new item belongs, e.g. extension.
     * @param   string[]                 $exclude      The fields that the edit layout does not show from the form data,
     *                                                 e.g. params.hideitems.
     * @param   string[]                 $ignore       The table columns that change without the item being saved,
     *                                                 e.g. impmade.
     * @param   MVCFactoryInterface      $factory      The MVC factory of the component.
     * @param   CMSApplicationInterface  $application  The administrator application.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function __construct(
        private readonly string $context,
        private readonly array $scope,
        private readonly array $exclude,
        private readonly array $ignore,
        private readonly MVCFactoryInterface $factory,
        private readonly CMSApplicationInterface $application
    ) {
    }

    /**
     * Get the provider of a context, e.g. com_content.article, that an enabled component declares.
     *
     * @param   CMSApplicationInterface  $application  The current application.
     * @param   string                   $context      The context.
     *
     * @return  self
     *
     * @throws  AutosaveException  When no enabled component declares the context.
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function resolve(CMSApplicationInterface $application, string $context): self
    {
        $option = strstr($context, '.', true);

        try {
            $component = $option && ComponentHelper::isEnabled($option) ? $application->bootComponent($option) : null;
            $contexts  = $component instanceof AutosaveServiceInterface ? $component->getAutosaveContexts() : [];
        } catch (\Throwable) {
            $component = null;
        }

        if (!$component instanceof MVCFactoryServiceInterface || !\is_array($contexts[$context] ?? null)) {
            throw new AutosaveException('unsupported_context', 'The context does not keep drafts.');
        }

        $scope   = array_values(array_filter((array) ($contexts[$context]['scope'] ?? []), 'is_string'));
        $exclude = array_values(array_filter((array) ($contexts[$context]['exclude'] ?? []), 'is_string'));
        $ignore  = array_values(array_filter((array) ($contexts[$context]['ignore'] ?? []), 'is_string'));

        return new self($context, $scope, $exclude, $ignore, $component->getMVCFactory(), $application);
    }

    /**
     * Get the names of the fields whose values a draft never stores: the password and file fields of the form, and
     * the fields that the edit layout of the context does not show from the form data, so a restore could not show
     * them again.
     *
     * @param   Form  $form  The prepared edit form.
     *
     * @return  string[]  The submitted names, e.g. jform[params][hideitems].
     *
     * @since   __DEPLOY_VERSION__
     */
    public function excludedNames(Form $form): array
    {
        $control = $form->getFormControl();
        $names   = DraftPayload::excludedNames($form);

        // A field is named as Form names it, with its group, e.g. params.hideitems.
        foreach ($this->exclude as $field) {
            $parts = explode('.', $field);
            $name  = $control === '' ? array_shift($parts) : $control . '[' . array_shift($parts) . ']';

            foreach ($parts as $part) {
                $name .= '[' . $part . ']';
            }

            $names[] = $name;
        }

        return array_values(array_unique($names));
    }

    /**
     * Describe the saved item of a form that is displayed for editing and check the user's access to it.
     *
     * A draft stores the fields that the user changed, except the fields that excludedNames() returns.
     *
     * @param   Form    $form  The prepared edit form.
     * @param   object  $item  The form data, holding the ID of a saved item.
     * @param   User    $user  The current user.
     *
     * @return  array{context: string, target: ?string, scope: array, revision: ?string}
     *
     * @throws  AutosaveException
     *
     * @since   __DEPLOY_VERSION__
     */
    public function describe(Form $form, object $item, User $user): array
    {
        $model  = $this->model();
        $table  = $model->getTable();
        $key    = $table->getKeyName();
        $target = empty($item->$key) ? null : (string) $item->$key;
        $scope  = [];

        $this->authorise($user, $target);

        // A saved item is identified by its ID; a new item by where it belongs, e.g. the workflow of a transition.
        if ($target === null) {
            $input = $this->application->getInput();

            foreach ($this->scope as $name) {
                $scope[$name] = $input->getCmd($name, InputFilter::getInstance()->clean((string) $form->getValue($name, null, ''), 'cmd'));
            }
        }

        return $this->descriptor($model, $table, $target, $scope, $user);
    }

    /**
     * Describe the saved item of a draft again, for a later request of its form.
     *
     * @param   array{target_id: ?string, scope: array}  $draft  The draft of an item of this context.
     * @param   User                                     $user   The current user, the owner of the draft.
     *
     * @return  array{context: string, target: ?string, scope: array, revision: ?string}
     *
     * @throws  AutosaveException
     *
     * @since   __DEPLOY_VERSION__
     */
    public function read(array $draft, User $user): array
    {
        $target = $draft['target_id'];

        $this->authorise($user);
        $model = $this->model();

        return $this->descriptor($model, $model->getTable(), $target, $target === null ? $draft['scope'] : [], $user);
    }

    /**
     * Get the model of the item, as FormController::getModel() creates it.
     *
     * @return  AdminModel
     *
     * @throws  AutosaveException  When the context has no AdminModel with a table.
     *
     * @since   __DEPLOY_VERSION__
     */
    private function model(): AdminModel
    {
        $model = $this->factory->createModel(substr($this->context, strpos($this->context, '.') + 1), 'Administrator', ['ignore_request' => true]);

        if (!$model instanceof AdminModel) {
            throw new AutosaveException('unsupported_context', 'The context has no AdminModel.');
        }

        if (!$model->getTable() instanceof Table) {
            throw new AutosaveException('unsupported_context', 'The model has no table.');
        }

        return $model;
    }

    /**
     * Describe the item with the revision of its saved row.
     *
     * The revision changes whenever the row changes, except its volatile columns and the columns that the context
     * ignores, e.g. the impressions of a banner. A save that changes only data stored elsewhere, e.g. tags or
     * custom fields, changes it through the modified column of the table. A table without one, e.g. of a menu item
     * or a module, keeps its row when only the associations of the item change, so the revision also covers the
     * associations, as the model loads them with the item.
     *
     * @param   AdminModel   $model   The model of the item.
     * @param   Table        $table   The table of the item.
     * @param   string|null  $target  The item ID, or null for a new item.
     * @param   array        $scope   Where a new item belongs.
     * @param   User         $user    The current user.
     *
     * @return  array{context: string, target: ?string, scope: array, revision: ?string}
     *
     * @throws  AutosaveException  When the item is missing or checked out by another user.
     *
     * @since   __DEPLOY_VERSION__
     */
    private function descriptor(AdminModel $model, Table $table, ?string $target, array $scope, User $user): array
    {
        $revision = null;

        if ($target !== null) {
            if (!$table->load($target)) {
                throw new AutosaveException('target_not_found', 'The item was not found.');
            }

            $row = [];

            foreach (array_keys($table->getFields()) as $column) {
                if (!\in_array($column, self::VOLATILE_COLUMNS, true) && !\in_array($column, $this->ignore, true)) {
                    $row[$column] = $table->$column;
                }
            }

            ksort($row);

            $parts = [$this->context, $target, $scope, $row];

            if (!$table->hasField($table->getColumnAlias('modified'))) {
                $saved = $model->getItem($target);

                if (\is_object($saved) && isset($saved->associations)) {
                    $associations = (array) $saved->associations;
                    ksort($associations);
                    $parts[] = $associations;
                }
            }

            $revision = hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            // Read the checkout without changing it.
            $checkedOut = $table->getColumnAlias('checked_out');

            if (!empty($table->$checkedOut) && (int) $table->$checkedOut !== (int) $user->id) {
                throw new AutosaveException('checkout_conflict', 'The item is checked out by another user.');
            }
        }

        return [
            'context'  => $this->context,
            'target'   => $target,
            'scope'    => $scope,
            'revision' => $revision,
        ];
    }

    /**
     * Check that the user may keep drafts, and that the item of a displayed form is held for editing, as
     * BaseController::checkEditId() checks it for the edit layout.
     *
     * A draft follows the edit form, not the save:
     * - A new item has no ID to hold. BaseController::checkEditId() lets its edit layout display without
     *   FormController::allowAdd(), e.g. when the edit URL is opened directly, so the form keeps a draft as well.
     * - The later requests of a form check only the owner of the draft and the checkout of the item, as
     *   FormController::save() checks the token and allowSave() but not the held ID.
     *
     * allowAdd(), allowEdit() and the access check of the component dispatcher are not repeated here: many
     * controllers and dispatchers override them, e.g. menu items check the permission of their menu and fields the
     * component of their context, so a copy of the default checks would refuse users that may save. A draft is never
     * shown to another user, and its restore submits it to the reload task of the form, so a save after the restore
     * goes through all checks of the controller.
     *
     * @param   User         $user    The user.
     * @param   string|null  $target  The ID of the item whose form is displayed, or null.
     *
     * @return  void
     *
     * @throws  AutosaveException  When the user may not edit the item.
     *
     * @since   __DEPLOY_VERSION__
     */
    private function authorise(User $user, ?string $target = null): void
    {
        if ((int) $user->id <= 0 || $user->guest) {
            throw new AutosaveException('forbidden', 'Access is denied.');
        }

        if ($target === null) {
            return;
        }

        $held = $this->application instanceof CMSWebApplicationInterface ? $this->application->getUserState($this->editKey()) : [];

        if (!\in_array((int) $target, array_map('intval', (array) $held), true)) {
            throw new AutosaveException('forbidden', 'The item is not open for editing.');
        }
    }

    /**
     * Get the user state key under which FormController holds the edited IDs, e.g. com_content.edit.article.id.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function editKey(): string
    {
        [$option, $name] = explode('.', $this->context, 2);

        return $option . '.edit.' . $name . '.id';
    }
}
