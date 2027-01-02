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
use Joomla\CMS\Date\Date;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\User\User;
use Joomla\Plugin\System\Autosave\Exception\AutosaveException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Draft controls for administrator edit forms.
 *
 * @since  __DEPLOY_VERSION__
 */
final class DraftView
{
    /**
     * The name of the edit form. Every core edit layout names its form adminForm.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const FORM_NAME = 'adminForm';

    /**
     * The ID of the draft controls.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    public const CONTROLS_ID = 'plg-system-autosave';

    /**
     * The language strings that the draft controls show from JavaScript.
     *
     * JYES and JNO label the buttons of JoomlaDialog.confirm(), as the toolbar layouts load them.
     *
     * @var    string[]
     * @since  __DEPLOY_VERSION__
     */
    private const SCRIPT_STRINGS = [
        'JCLOSE',
        'JNO',
        'JSELECT',
        'JYES',
        'PLG_SYSTEM_AUTOSAVE_COMPARE_ADDED',
        'PLG_SYSTEM_AUTOSAVE_COMPARE_CHANGES',
        'PLG_SYSTEM_AUTOSAVE_COMPARE_CURRENT',
        'PLG_SYSTEM_AUTOSAVE_COMPARE_DRAFT',
        'PLG_SYSTEM_AUTOSAVE_COMPARE_FIELD',
        'PLG_SYSTEM_AUTOSAVE_COMPARE_FROM',
        'PLG_SYSTEM_AUTOSAVE_COMPARE_NONE',
        'PLG_SYSTEM_AUTOSAVE_COMPARE_NONE_DRAFTS',
        'PLG_SYSTEM_AUTOSAVE_COMPARE_REMOVED',
        'PLG_SYSTEM_AUTOSAVE_COMPARE_TITLE',
        'PLG_SYSTEM_AUTOSAVE_COMPARE_TITLE_DRAFTS',
        'PLG_SYSTEM_AUTOSAVE_DIALOG_SELECT_ONE',
        'PLG_SYSTEM_AUTOSAVE_DIALOG_SELECT_TWO',
        'PLG_SYSTEM_AUTOSAVE_DIALOG_TITLE',
        'PLG_SYSTEM_AUTOSAVE_DIALOG_UNAVAILABLE',
        'PLG_SYSTEM_AUTOSAVE_DISCARD_CONFIRM_ALL',
        'PLG_SYSTEM_AUTOSAVE_DISCARD_CONFIRM_SELECTED',
        'PLG_SYSTEM_AUTOSAVE_DISCARD_CONFIRM_TITLE',
        'PLG_SYSTEM_AUTOSAVE_DISCARDED',
        'PLG_SYSTEM_AUTOSAVE_DRAFT_ERROR_ACCESS',
        'PLG_SYSTEM_AUTOSAVE_DRAFT_ERROR_AUTH',
        'PLG_SYSTEM_AUTOSAVE_DRAFT_ERROR_BASE',
        'PLG_SYSTEM_AUTOSAVE_DRAFT_ERROR_CHANGED',
        'PLG_SYSTEM_AUTOSAVE_DRAFT_ERROR_CHECKOUT',
        'PLG_SYSTEM_AUTOSAVE_DRAFT_ERROR_EXPIRED',
        'PLG_SYSTEM_AUTOSAVE_DRAFT_ERROR_INPUT',
        'PLG_SYSTEM_AUTOSAVE_DRAFT_ERROR_OFFLINE',
        'PLG_SYSTEM_AUTOSAVE_DRAFT_ERROR_SIZE',
        'PLG_SYSTEM_AUTOSAVE_DRAFT_ERROR_TRANSPORT',
        'PLG_SYSTEM_AUTOSAVE_DRAFT_ERROR_UNAVAILABLE',
        'PLG_SYSTEM_AUTOSAVE_RESTORE_CONFIRM',
        'PLG_SYSTEM_AUTOSAVE_RESTORE_CONFIRM_CONFLICT',
        'PLG_SYSTEM_AUTOSAVE_RESTORE_CONFIRM_TITLE',
        'PLG_SYSTEM_AUTOSAVE_RESTORED',
    ];

    /**
     * Constructor.
     *
     * @param   DraftService  $drafts  The draft service.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function __construct(private readonly DraftService $drafts)
    {
    }

    /**
     * Prepare draft controls without changing the form values.
     *
     * @param   CMSApplicationInterface  $application  The administrator application.
     * @param   HtmlDocument             $document     The document of the edit page.
     * @param   User                     $user         The current user.
     * @param   string                   $context      The context of the form, e.g. com_content.article.
     * @param   Form                     $form         The prepared edit form.
     * @param   object                   $item         The form data, holding the ID of a saved item.
     * @param   integer                  $interval     The longest time between autosaves while a form keeps changing, in seconds.
     *
     * @return  void
     *
     * @since  __DEPLOY_VERSION__
     */
    public function configure(
        CMSApplicationInterface $application,
        HtmlDocument $document,
        User $user,
        string $context,
        Form $form,
        object $item,
        int $interval = 30
    ): void {
        $assets = $document->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('plg_system_autosave');
        $assets->getRegistry()->addExtensionRegistryFile('com_contenthistory');
        $assets->useStyle('com_contenthistory.admin-compare-compare');
        $assets->useScript('plg_system_autosave.draft-form');

        foreach (self::SCRIPT_STRINGS as $key) {
            Text::script($key);
        }

        // FormController names its tasks and session data after the controller, e.g. article.reload.
        [$option, $controller] = explode('.', $context, 2);

        // The range of the plugin option, also for a value stored before the option had one.
        $interval = min(300, max(5, $interval));

        // Session data means the form shows unsaved values, after a failed save or a restore.
        $unsaved       = $application instanceof CMSWebApplicationInterface
            && !empty($application->getUserState($option . '.edit.' . $controller . '.data'));
        $configuration = [
            'available'  => false,
            'formId'     => self::FORM_NAME,
            'controlsId' => self::CONTROLS_ID,
            'saveTasks'  => array_map(static fn (string $task): string => $controller . '.' . $task, DraftStore::SAVE_TASKS),
            'reloadTask' => $controller . '.reload',
            'cancelTask' => $controller . '.cancel',
            'unsaved'    => $unsaved,
            'interval'   => $interval * 1000,
            // PHP drops the fields of a request above this limit, so a restore that submits more is refused.
            'inputLimit' => (int) \ini_get('max_input_vars') ?: 1000,
        ];

        try {
            $provider   = DraftProvider::resolve($application, $context);
            $descriptor = $provider->describe($form, $item, $user);

            // The draft stores the fields that the user changed. It keeps the names of the fields that are never
            // stored, and the form leaves these out too, so a change of them alone is not autosaved and not compared.
            // A subform is changed as a whole, so the form needs its name.
            $descriptor['excluded_fields'] = $provider->excludedNames($form);
            $draft                         = $this->drafts->open($user, $descriptor, new Date('now', 'UTC'));

            $configuration = [
                'available' => true,
                'draftId'   => $draft['draft_id'],
                'context'   => $descriptor['context'],
                'excluded'  => $descriptor['excluded_fields'],
                'editors'   => DraftPayload::editorNames($form),
                'subforms'  => DraftPayload::subformNames($form),
                // Cancel on the form of a new item throws its work away; Close on the form of a saved item keeps it.
                'newItem'  => $descriptor['target'] === null,
                'endpoint' => Route::_('index.php?option=com_ajax&plugin=autosave&group=system&format=json', false),
            ] + $configuration;
        } catch (AutosaveException $exception) {
            $configuration['errorCode'] = $exception->getErrorCode();
        } catch (\Throwable $exception) {
            // The form stays usable, and a message tells that autosave is unavailable.
            $configuration['errorCode'] = 'service_unavailable';
            $application->getLogger()->warning('Optional draft form setup failed.', ['exception_class' => $exception::class]);
        }

        $document->addScriptOptions('plg_system_autosave', $configuration);
    }
}
