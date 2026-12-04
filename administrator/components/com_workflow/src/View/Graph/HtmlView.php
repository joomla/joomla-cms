<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_workflow
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Workflow\Administrator\View\Graph;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\MVC\View\GenericDataException;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Component\Workflow\Administrator\Model\GraphModel;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * View class to display the entire workflow graph
 *
 * @since  6.1.0
 */
class HtmlView extends BaseHtmlView
{
    /**
     * The model state
     *
     * @var    object
     * @since  6.1.0
     */
    protected $state;

    /**
     * Items array
     *
     * @var    object
     * @since  6.1.0
     */
    protected $item;

    /**
     * The name of current extension
     *
     * @var    string
     * @since  6.1.0
     */
    protected $extension;

    /**
     * The ID of current workflow
     *
     * @var    integer
     * @since  6.1.0
     */
    protected $workflow;

    /**
     * The section of the current extension
     *
     * @var    string
     * @since  6.1.0
     */
    protected $section;

    /**
     * Display the view
     *
     * @param   string  $tpl  The name of the template file to parse; automatically searches through the template paths.
     *
     * @return  void
     *
     * @since  6.1.0
     */
    public function display($tpl = null)
    {
        /** @var GraphModel $model */
        $model = $this->getModel();

        // Get the data
        try {
            $this->state = $model->getState();
            $this->item  = $model->getItem();
        } catch (\Exception $e) {
            throw new GenericDataException(Text::_('COM_WORKFLOW_GRAPH_ERROR_FETCHING_MODEL') . $e->getMessage(), 500, $e);
        }

        $extension = $this->state->get('filter.extension');

        $parts = explode('.', $extension);

        $this->extension = array_shift($parts);

        if (!empty($parts)) {
            $this->section = array_shift($parts);
        }

        // How many stages side by side "Arrange Stages" uses, unless the user chose otherwise
        $stagesPerRow = (int) ComponentHelper::getParams($this->extension)->get('workflow_graph_stages_per_row', 3);

        // Prepare workflow data for frontend
        $options = [
            'apiBaseUrl'   => Route::_('index.php?option=com_workflow'),
            'extension'    => $this->escape($this->extension),
            'workflowId'   => $this->item->id,
            'stagesPerRow' => min(6, max(1, $stagesPerRow)),
        ];

        // The Web Worker that arranges the stages off the page's main thread
        $workerUrl = HTMLHelper::_('script', 'com_workflow/workflow-layout-worker.min.js', ['pathOnly' => true, 'relative' => true]);

        if (\is_string($workerUrl) && $workerUrl !== '') {
            $mediaVersion               = $this->getDocument()->getMediaVersion();
            $options['layoutWorkerUrl'] = $workerUrl . ($mediaVersion ? '?' . $mediaVersion : '');
        }


        // Set the toolbar
        $this->addToolbar();

        // Inject workflow data as JS options for frontend
        $this->getDocument()->addScriptOptions('com_workflow', $options);

        // Display the template
        parent::display($tpl);
    }

    /**
     * Add the page title and toolbar.
     *
     * @return  void
     *
     * @since  6.1.0
     */
    protected function addToolbar()
    {
        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $user     = $this->getCurrentUser();
        $userId   = $user->id;
        $toolbar  = $this->getDocument()->getToolbar();

        $canDo     = ContentHelper::getActions($this->extension, 'workflow', $this->item->id);

        ToolbarHelper::title(Text::_('COM_WORKFLOW_GRAPH_WORKFLOWS_EDIT'), 'file-alt contact');

        // Since it's an existing record, check the edit permission, or fall back to edit own if the owner.
        $itemEditable = $canDo->get('core.edit') || ($canDo->get('core.edit.own') && $this->item->created_by == $userId);

        $toolbar->link(
            'JTOOLBAR_CLOSE',
            Route::_('index.php?option=com_workflow&view=workflows&extension=' . $this->escape($this->item->extension))
        )
            ->icon('icon-cancel')->buttonClass('btn btn-danger');

        if ($itemEditable) {
            $toolbar->help('Workflow');
            $shortcutsLayout = new FileLayout('toolbar.shortcuts', JPATH_ADMINISTRATOR . '/components/com_workflow/layouts');
            $toolbar->customButton('Shortcuts')
                ->html($shortcutsLayout->render([]));
        }
    }
}
