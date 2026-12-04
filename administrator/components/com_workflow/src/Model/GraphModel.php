<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_workflow
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @since       6.1.0
 */

namespace Joomla\Component\Workflow\Administrator\Model;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Database\ParameterType;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Model class for Graphical View of the workflow
 *
 * @since  6.1.0
 */
class GraphModel extends AdminModel
{
    /**
     * Auto-populate the model state.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     * @return  void
     *
     * @since  6.1.0
     */
    public function populateState()
    {
        parent::populateState();

        $app       = Factory::getApplication();
        $context   = $this->option . '.' . $this->name;
        $extension = $app->getUserStateFromRequest($context . '.filter.extension', 'extension', null, 'cmd');

        $this->setState('filter.extension', $extension);
    }

    /**
     * Method to get the name of the model.
     *
     * @return  string  The name of the model.
     *
     * @since   6.1.0
     */
    public function getName()
    {
        return 'workflow'; // TODO: change it to to handle dynamically
    }

    /**
     * Method to get the form.
     *
     * @param   array  $data       An optional array of data for the form to interrogate.
     * @param   bool   $loadData   True if the form is to load its own data (default case), false if not.
     *
     * @return  mixed  A \Joomla\CMS\Form\Form object on success, false on failure.
     *
     * @since   6.1.0
     */
    public function getForm($data = [], $loadData = true)
    {
        return false;
    }

    /**
     * Returns the stage positions that "Arrange Stages" found earlier for exactly this job,
     * or null when there are none.
     *
     * The job is the editor's description of the search: the stages with their measured
     * sizes, the transitions, the stages per row and the version of the layout algorithm.
     * Any change to one of them gives another key, so stored arrangements never go stale.
     *
     * @param   integer  $workflowId  The workflow
     * @param   string   $job         The job as JSON, as the editor sends it
     *
     * @return  array|null  Positions by stage id: [id => ['x' => float, 'y' => float]]
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getArrangedLayout(int $workflowId, string $job): ?array
    {
        $this->checkLayoutJob($workflowId, $job);

        $data = $this->getLayoutCache()->get($this->getLayoutCacheId($workflowId, $job));

        if (!\is_string($data)) {
            return null;
        }

        $positions = json_decode($data, true);

        return \is_array($positions) ? $positions : null;
    }

    /**
     * Stores the stage positions that "Arrange Stages" found for a job.
     *
     * @param   integer  $workflowId  The workflow
     * @param   string   $job         The job as JSON, as the editor sends it
     * @param   array    $positions   Positions by stage id: [id => ['x' => number, 'y' => number]]
     *
     * @return  boolean  True when stored
     *
     * @since   __DEPLOY_VERSION__
     */
    public function storeArrangedLayout(int $workflowId, string $job, array $positions): bool
    {
        $ids   = $this->checkLayoutJob($workflowId, $job);
        $clean = [];

        foreach ($ids as $id) {
            $x = $positions[$id]['x'] ?? null;
            $y = $positions[$id]['y'] ?? null;

            if (!is_numeric($x) || !is_numeric($y) || abs((float) $x) > 1000000 || abs((float) $y) > 1000000) {
                throw new \InvalidArgumentException(Text::_('COM_WORKFLOW_GRAPH_ERROR_INVALID_LAYOUT'));
            }

            $clean[$id] = ['x' => round((float) $x, 1), 'y' => round((float) $y, 1)];
        }

        return (bool) $this->getLayoutCache()->store(json_encode($clean), $this->getLayoutCacheId($workflowId, $job));
    }

    /**
     * Checks a layout job: valid JSON of a sensible size, about stages of this workflow only.
     *
     * @param   integer  $workflowId  The workflow
     * @param   string   $job         The job as JSON
     *
     * @return  string[]  The ids of the stages in the job
     *
     * @throws  \InvalidArgumentException
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function checkLayoutJob(int $workflowId, string $job): array
    {
        $data = \strlen($job) <= 200000 ? json_decode($job, true) : null;

        if (!\is_array($data) || !isset($data['nodes']) || !\is_array($data['nodes']) || !$data['nodes']) {
            throw new \InvalidArgumentException(Text::_('COM_WORKFLOW_GRAPH_ERROR_INVALID_LAYOUT'));
        }

        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__workflow_stages'))
            ->where($db->quoteName('workflow_id') . ' = :workflowId')
            ->bind(':workflowId', $workflowId, ParameterType::INTEGER);

        $stageIds = array_map('strval', $db->setQuery($query)->loadColumn());
        $ids      = [];

        foreach ($data['nodes'] as $node) {
            $id = \is_array($node) && isset($node[0]) && \is_scalar($node[0]) ? (string) $node[0] : '';

            if (!\in_array($id, $stageIds, true)) {
                throw new \InvalidArgumentException(Text::_('COM_WORKFLOW_GRAPH_ERROR_INVALID_LAYOUT'));
            }

            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * The cache key: the workflow and the job, hashed.
     *
     * @param   integer  $workflowId  The workflow
     * @param   string   $job         The job as JSON
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function getLayoutCacheId(int $workflowId, string $job): string
    {
        return hash('sha256', $workflowId . ':' . $job);
    }

    /**
     * The cache for arranged layouts. Caching is on for this group even when the site's
     * caching is off: a search takes up to a few seconds, reading the result back a moment.
     * System > Clear Cache empties it.
     *
     * @return  OutputController
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function getLayoutCache(): OutputController
    {
        return Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', [
            'defaultgroup' => 'com_workflow_layout',
            'caching'      => true,
            'lifetime'     => 60 * 24 * 30,
        ]);
    }
}
