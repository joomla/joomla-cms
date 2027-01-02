<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2017 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Categories;

use Joomla\CMS\Factory;
use Joomla\CMS\Helper\SecondaryCategoriesHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\DatabaseNotFoundException;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;

\defined('_JEXEC') or die;

/**
 * Categories Class.
 *
 * @since  1.6
 */
class Categories implements CategoryInterface, DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    /**
     * Array to hold the object instances
     *
     * @var    Categories[]
     * @since  1.6
     */
    public static $instances = [];

    /**
     * Array of category nodes
     *
     * @var    CategoryNode[]
     * @since  1.6
     */
    protected $_nodes;

    /**
     * Array of checked categories -- used to save values when _nodes are null
     *
     * @var    boolean[]
     * @since  1.6
     */
    protected $_checkedCategories;

    /**
     * Name of the extension the categories belong to
     *
     * @var    string
     * @since  1.6
     */
    protected $_extension;

    /**
     * Name of the linked content table to get category content count
     *
     * @var    string
     * @since  1.6
     */
    protected $_table;

    /**
     * Name of the category field
     *
     * @var    string
     * @since  1.6
     */
    protected $_field;

    /**
     * Name of the key field
     *
     * @var    string
     * @since  1.6
     */
    protected $_key;

    /**
     * Name of the items access field
     *
     * @var    string
     * @since  6.2.0
     */
    protected $_accessfield;

    /**
     * Name of the items state field
     *
     * @var    string
     * @since  1.6
     */
    protected $_statefield;

    /**
     * Array of options
     *
     * @var    array
     * @since  1.6
     */
    protected $_options = [];

    /**
     * Class constructor
     *
     * @param   array  $options  Array of options
     *
     * @since   1.6
     */
    public function __construct($options)
    {
        $this->_extension   = $options['extension'];
        $this->_table       = $options['table'];
        $this->_field       = isset($options['field']) && $options['field'] ? $options['field'] : 'catid';
        $this->_key         = isset($options['key']) && $options['key'] ? $options['key'] : 'id';
        $this->_accessfield = $options['accessfield'] ?? null;
        $this->_statefield  = $options['statefield'] ?? 'state';

        $options['access']                 ??= 'true';
        $options['published']              ??= 1;
        $options['countItems']             ??= 0;
        $options['accessOnItems']          ??= 1;
        $options['categoryMappingContext'] ??= null;
        $options['currentlang'] = Multilanguage::isEnabled() ? Factory::getLanguage()->getTag() : 0;

        $this->_options = $options;
    }

    /**
     * Returns a reference to a Categories object
     *
     * @param   string  $extension  Name of the categories extension
     * @param   array   $options    An array of options
     *
     * @return  Categories|boolean  Categories object on success, boolean false if an object does not exist
     *
     * @since       1.6
     *
     * @deprecated  4.0 will be removed in 7.0
     *              Use the ComponentInterface to get the categories
     *              Example: Factory::getApplication()->bootComponent($component)->getCategory($options, $section);
     */
    public static function getInstance($extension, $options = [])
    {
        $hash = md5(strtolower($extension) . serialize($options));

        if (isset(self::$instances[$hash])) {
            return self::$instances[$hash];
        }

        $categories = null;

        try {
            $parts = explode('.', $extension, 2);

            $component = Factory::getApplication()->bootComponent($parts[0]);

            if ($component instanceof CategoryServiceInterface) {
                $categories = $component->getCategory($options, \count($parts) > 1 ? $parts[1] : '');
            }
        } catch (SectionNotFoundException) {
            $categories = null;
        }

        self::$instances[$hash] = $categories;

        return self::$instances[$hash];
    }

    /**
     * Loads a specific category and all its children in a CategoryNode object.
     *
     * @param   mixed    $id         an optional id integer or equal to 'root'
     * @param   boolean  $forceload  True to force  the _load method to execute
     *
     * @return  CategoryNode|null  CategoryNode object or null if $id is not valid
     *
     * @since   1.6
     */
    public function get($id = 'root', $forceload = false)
    {
        if ($id !== 'root') {
            $id = (int) $id;

            if ($id == 0) {
                $id = 'root';
            }
        }

        // If this $id has not been processed yet, execute the _load method
        if ((!isset($this->_nodes[$id]) && !isset($this->_checkedCategories[$id])) || $forceload) {
            $this->_load($id);
        }

        // If we already have a value in _nodes for this $id, then use it.
        if (isset($this->_nodes[$id])) {
            return $this->_nodes[$id];
        }

        return null;
    }

    /**
     * Returns the extension of the category.
     *
     * @return   string  The extension
     *
     * @since   3.9.0
     */
    public function getExtension()
    {
        return $this->_extension;
    }

    /**
     * Returns options.
     *
     * @return  array
     *
     * @since   4.3.2
     */
    public function getOptions()
    {
        return $this->_options;
    }

    /**
     * Get the configured context to use for category mapping.
     *
     * @return string|null
     *
     * @since __DEPLOY_VERSION__
     */
    protected function getCategoryMappingContext(): ?string
    {
        return $this->_options['categoryMappingContext'];
    }

    /**
     * Load method
     *
     * @param   int|string  $id  Id of category to load
     *
     * @return  void
     *
     * @since   1.6
     */
    protected function _load($id)
    {
        try {
            $db = $this->getDatabase();
        } catch (DatabaseNotFoundException) {
            @trigger_error('Database must be set, this will not be caught anymore in 7.0.', E_USER_DEPRECATED);
            $db = Factory::getContainer()->get(DatabaseInterface::class);
        }

        $app       = Factory::getApplication();
        $user      = Factory::getUser();
        $extension = $this->_extension;

        if ($id !== 'root') {
            $id = (int) $id;

            if ($id === 0) {
                $id = 'root';
            }
        }

        // Record that has this $id has been checked
        $this->_checkedCategories[$id] = true;

        $query = $db->createQuery()
            ->select(
                [
                    $db->quoteName('c.id'),
                    $db->quoteName('c.asset_id'),
                    $db->quoteName('c.access'),
                    $db->quoteName('c.alias'),
                    $db->quoteName('c.checked_out'),
                    $db->quoteName('c.checked_out_time'),
                    $db->quoteName('c.created_time'),
                    $db->quoteName('c.created_user_id'),
                    $db->quoteName('c.description'),
                    $db->quoteName('c.extension'),
                    $db->quoteName('c.hits'),
                    $db->quoteName('c.language'),
                    $db->quoteName('c.level'),
                    $db->quoteName('c.lft'),
                    $db->quoteName('c.metadata'),
                    $db->quoteName('c.metadesc'),
                    $db->quoteName('c.metakey'),
                    $db->quoteName('c.modified_time'),
                    $db->quoteName('c.note'),
                    $db->quoteName('c.params'),
                    $db->quoteName('c.parent_id'),
                    $db->quoteName('c.path'),
                    $db->quoteName('c.published'),
                    $db->quoteName('c.rgt'),
                    $db->quoteName('c.title'),
                    $db->quoteName('c.modified_user_id'),
                    $db->quoteName('c.version'),
                ]
            );

        $case_when = ' CASE WHEN ';
        $case_when .= $query->charLength($db->quoteName('c.alias'), '!=', '0');
        $case_when .= ' THEN ';
        $c_id = $query->castAs('CHAR', $db->quoteName('c.id'));
        $case_when .= $query->concatenate([$c_id, $db->quoteName('c.alias')], ':');
        $case_when .= ' ELSE ';
        $case_when .= $c_id . ' END as ' . $db->quoteName('slug');

        $query->select($case_when)
            ->where('(' . $db->quoteName('c.extension') . ' = :extension OR ' . $db->quoteName('c.extension') . ' = ' . $db->quote('system') . ')')
            ->bind(':extension', $extension);

        if ($this->_options['access']) {
            $groups = $user->getAuthorisedViewLevels();
            $query->whereIn($db->quoteName('c.access'), $groups);
        }

        if ($this->_options['published'] == 1) {
            $query->where($db->quoteName('c.published') . ' = 1');
        }

        $query->order($db->quoteName('c.lft'));

        $query->from($db->quoteName('#__categories', 'c'));

        if ($id !== 'root') {
            $pathIds     = [];
            $selected    = null;
            $parentId    = $id;
            $parentQuery = $db->createQuery()
                ->select($db->quoteName(['parent_id', 'lft', 'rgt']))
                ->from($db->quoteName('#__categories'))
                ->where($db->quoteName('id') . ' = :parentId')
                ->bind(':parentId', $parentId, ParameterType::INTEGER);

            while ($parentId > 0 && !\in_array($parentId, $pathIds, true)) {
                $pathCategory = $db->setQuery($parentQuery)->loadObject();

                if ($pathCategory === null) {
                    break;
                }

                $selected ??= $pathCategory;
                $pathIds[]  = $parentId;
                $parentId   = (int) $pathCategory->parent_id;
            }

            if ($selected === null) {
                $query->where('1 = 0');
            } else {
                $selectedLft = (int) $selected->lft;
                $selectedRgt = (int) $selected->rgt;
                $descendants = $db->quoteName('c.lft') . ' > :selectedLft AND ' . $db->quoteName('c.lft') . ' < :selectedRgt';

                if ($app->isClient('site') && Multilanguage::isEnabled()) {
                    $descendants .= ' AND ' . $db->quoteName('c.language')
                        . ' IN (' . implode(',', $query->bindArray([$app->getLanguage()->getTag(), '*'], ParameterType::STRING)) . ')';
                }

                // Known bounds and the path as id list keep the query index driven, a self join on lft/rgt scans the whole table
                $query->where(
                    '((' . $descendants . ') OR ' . $db->quoteName('c.id')
                    . ' IN (' . implode(',', $query->bindArray($pathIds, ParameterType::INTEGER)) . '))'
                )
                    ->bind(':selectedLft', $selectedLft, ParameterType::INTEGER)
                    ->bind(':selectedRgt', $selectedRgt, ParameterType::INTEGER);
            }
        } elseif ($app->isClient('site') && Multilanguage::isEnabled()) {
            $query->whereIn($db->quoteName('c.language'), [Factory::getLanguage()->getTag(), '*'], ParameterType::STRING);
        }

        // Note: i for item
        if ($this->_options['countItems'] == 1) {
            $subQuery = $db->createQuery()
                ->select('COUNT(' . $db->quoteName($db->escape('i.' . $this->_key)) . ')')
                ->from($db->quoteName($db->escape($this->_table), 'i'))
                ->where($db->quoteName($db->escape('i.' . $this->_field)) . ' = ' . $db->quoteName('c.id'));

            $itemConditions = $this->getItemCountConditions($db, $query, $user);

            if ($itemConditions) {
                $subQuery->where($itemConditions);
            }

            $query->select('(' . $subQuery . ') AS ' . $db->quoteName('numitems'));
        }

        // Get the results
        $db->setQuery($query);
        $results        = $db->loadObjectList('id');
        $childrenLoaded = false;

        if ($this->_options['countItems'] == 1 && $results) {
            $this->addSecondaryItemCounts($db, $results, $user);
        }

        if (\count($results)) {
            // Foreach categories
            foreach ($results as $result) {
                // Deal with root category
                if ($result->id == 1) {
                    $result->id = 'root';
                }

                // Deal with parent_id
                if ($result->parent_id == 1) {
                    $result->parent_id = 'root';
                }

                // Create the node
                if (!isset($this->_nodes[$result->id])) {
                    // Create the CategoryNode and add to _nodes
                    $this->_nodes[$result->id] = new CategoryNode($result, $this);

                    // If this is not root and if the current node's parent is in the list or the current node parent is 0
                    if ($result->id !== 'root' && (isset($this->_nodes[$result->parent_id]) || $result->parent_id == 1)) {
                        // Compute relationship between node and its parent - set the parent in the _nodes field
                        $this->_nodes[$result->id]->setParent($this->_nodes[$result->parent_id]);
                    }

                    // If the node's parent id is not in the _nodes list and the node is not root (doesn't have parent_id == 0),
                    // then remove the node from the list
                    if (!(isset($this->_nodes[$result->parent_id]) || $result->parent_id == 0)) {
                        unset($this->_nodes[$result->id]);
                        continue;
                    }

                    if ($result->id == $id || $childrenLoaded) {
                        $this->_nodes[$result->id]->setAllLoaded();
                        $childrenLoaded = true;
                    }
                } elseif ($result->id == $id || $childrenLoaded) {
                    // Create the CategoryNode
                    $this->_nodes[$result->id] = new CategoryNode($result, $this);

                    if ($result->id !== 'root' && (isset($this->_nodes[$result->parent_id]) || $result->parent_id)) {
                        // Compute relationship between node and its parent
                        $this->_nodes[$result->id]->setParent($this->_nodes[$result->parent_id]);
                    }

                    // If the node's parent id is not in the _nodes list and the node is not root (doesn't have parent_id == 0),
                    // then remove the node from the list
                    if (!(isset($this->_nodes[$result->parent_id]) || $result->parent_id == 0)) {
                        unset($this->_nodes[$result->id]);
                        continue;
                    }

                    if ($result->id == $id || $childrenLoaded) {
                        $this->_nodes[$result->id]->setAllLoaded();
                        $childrenLoaded = true;
                    }
                }
            }
        } else {
            $this->_nodes[$id] = null;
        }
    }

    /**
     * Get the conditions an item must meet to be counted, binding their values to the given query.
     *
     * @param   DatabaseInterface  $db     The database driver.
     * @param   QueryInterface     $query  The query the condition values are bound to.
     * @param   User               $user   The user whose view levels apply.
     *
     * @return  string[]  The conditions on the item table aliased as "i".
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getItemCountConditions(DatabaseInterface $db, QueryInterface $query, User $user): array
    {
        $conditions = [];

        if ($this->_accessfield && $this->_options['accessOnItems']) {
            $conditions[] = $db->quoteName($db->escape('i.' . $this->_accessfield))
                . ' IN (' . implode(',', $query->bindArray($user->getAuthorisedViewLevels())) . ')';
        }

        if ($this->_options['published'] == 1) {
            $conditions[] = $db->quoteName($db->escape('i.' . $this->_statefield)) . ' = 1';

            if (isset($this->_options['check_dates']) && $this->_options['check_dates']) {
                $nullDate = $db->getNullDate();
                $nowDate  = Factory::getDate()->toSql();

                $conditions[] = '(' . $db->quoteName('i.publish_up') . ' IS NULL OR ' . $db->quoteName('i.publish_up') . ' = :nullDate1 OR ' . $db->quoteName('i.publish_up') . ' <= :nowDate1)';
                $conditions[] = '(' . $db->quoteName('i.publish_down') . ' IS NULL OR ' . $db->quoteName('i.publish_down') . ' = :nullDate2 OR ' . $db->quoteName('i.publish_down') . ' >= :nowDate2)';

                $query->bind(':nullDate1', $nullDate)
                    ->bind(':nowDate1', $nowDate)
                    ->bind(':nullDate2', $nullDate)
                    ->bind(':nowDate2', $nowDate);
            }
        }

        if ($this->_options['currentlang'] !== 0) {
            $conditions[] = $db->quoteName('i.language')
                . ' IN (' . implode(',', $query->bindArray([$this->_options['currentlang'], '*'], ParameterType::STRING)) . ')';
        }

        return $conditions;
    }

    /**
     * Add the items mapped to the loaded categories as secondary category to their item count.
     *
     * @param   DatabaseInterface  $db       The database driver.
     * @param   object[]           $results  The loaded category rows keyed by id, with the primary item count in numitems.
     * @param   User               $user     The user whose view levels apply.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addSecondaryItemCounts(DatabaseInterface $db, array $results, User $user): void
    {
        $context = $this->getCategoryMappingContext();

        if ($context === null || !SecondaryCategoriesHelper::isEnabled($context)) {
            return;
        }

        // One grouped query, a correlated count per category makes the estimated costs of the category query explode
        $query = $db->createQuery()
            ->select([$db->quoteName('m.category_id'), 'COUNT(' . $db->quoteName('m.item_id') . ') AS ' . $db->quoteName('numitems')])
            ->from($db->quoteName('#__category_item_map', 'm'))
            ->join(
                'INNER',
                $db->quoteName($db->escape($this->_table), 'i'),
                $db->quoteName($db->escape('i.' . $this->_key)) . ' = ' . $db->quoteName('m.item_id')
            )
            ->where(
                [
                    $db->quoteName('m.context') . ' = :context',
                    $db->quoteName('m.category_id') . ' IN (' . implode(',', array_map('intval', array_keys($results))) . ')',
                    $db->quoteName($db->escape('i.' . $this->_field)) . ' <> ' . $db->quoteName('m.category_id'),
                ]
            )
            ->bind(':context', $context)
            ->group($db->quoteName('m.category_id'));

        $itemConditions = $this->getItemCountConditions($db, $query, $user);

        if ($itemConditions) {
            $query->where($itemConditions);
        }

        $secondaryCounts = $db->setQuery($query)->loadAssocList('category_id', 'numitems');

        foreach ($results as $result) {
            $result->numitems = (int) $result->numitems + (int) ($secondaryCounts[$result->id] ?? 0);
        }
    }
}
