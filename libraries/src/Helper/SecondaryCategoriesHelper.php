<?php

/**
 * Joomla! Content Management System
 *
 * @copyright   (C) 2026 Open Source Matters, Inc.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Helper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;
use Joomla\Utilities\ArrayHelper;

/**
 * Secondary Categories helper class, provides methods to perform tasks relevant
 * to secondary category mapping of content.
 *
 * @since  __DEPLOY_VERSION__
 */
class SecondaryCategoriesHelper extends CMSHelper
{
    /**
     * Sequence used to keep derived membership table aliases unique.
     *
     * @var    integer
     * @since  __DEPLOY_VERSION__
     */
    private static int $membershipAliasCounter = 0;

    /**
     * Alias for querying mapping table (e.g., 'com_content.article').
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private string $typeAlias;

    /**
     * Secondary category counter property names indexed by item state.
     *
     * @var    array<int, string>
     * @since  __DEPLOY_VERSION__
     */
    private const COUNTER_NAMES = [
        -2 => 'count_secondary_trashed',
        0  => 'count_secondary_unpublished',
        1  => 'count_secondary_published',
        2  => 'count_secondary_archived',
    ];

    /**
     * SecondaryCategories constructor.
     *
     * @param   string  $typeAlias  The Type Alias
     *
     * @since   __DEPLOY_VERSION__
     */
    public function __construct(string $typeAlias)
    {
        $this->typeAlias = $typeAlias;
    }

    /**
     * Check whether secondary categories are enabled for the given type.
     *
     * Each component (com_content, com_contact, com_banners, com_newsfeeds)
     * has its own switch in its options, like the workflow switch.
     * New installations have it enabled, updated installations have it
     * disabled until an administrator turns it on.
     *
     * @param   string  $typeAlias  The type alias, e.g. 'com_content.article', or an extension name.
     *
     * @return  boolean  True when secondary categories are enabled for the extension.
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function isEnabled(string $typeAlias): bool
    {
        $extension = explode('.', $typeAlias)[0];

        return (bool) ComponentHelper::getParams($extension)->get('secondary_categories_enabled', 0);
    }

    /**
     * Get the database driver.
     *
     * @return  DatabaseInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function getDb(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }

    /**
     * Normalize category IDs to a clean integer array.
     *
     * @param   mixed  $categoryIds  Category IDs to normalize (array, int, or mixed).
     *
     * @return  array  Clean array of category IDs, empty if no valid IDs.
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function normalizeCategoryIds(mixed $categoryIds): array
    {
        if (!\is_array($categoryIds)) {
            $categoryIds = (array) $categoryIds;
        }

        return array_values(
            array_unique(
                array_filter(
                    ArrayHelper::toInteger($categoryIds)
                )
            )
        );
    }

    /**
     * Build a complete category membership SQL condition.
     *
     * Generates SQL that matches items belonging to one or more categories,
     * considering both primary category assignment and secondary category mappings.
     *
     * The ids of the secondarily mapped items are loaded up front, so the condition is
     *   (alias.catid IN (...) [OR alias.catid IN (descendants)])
     *   [OR alias.id IN (mapped item ids)]
     *
     * @param   array   $categoryIds           The category IDs to match.
     * @param   bool    $includeSubcategories   Whether to include child categories in the match.
     * @param   int     $levels                 Maximum depth of subcategories to include.
     * @param   string  $tableAlias             Table alias for the content table (default: 'a').
     * @param   string  $categoryColumn         Primary category column name (default: 'catid').
     * @param   string  $keyColumn              Item key column name (default: 'id').
     *
     * @return  string  The complete SQL condition, or '1 = 0' if no valid categories.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function buildCategoryMembershipCondition(array $categoryIds, bool $includeSubcategories = false, int $levels = 1, string $tableAlias = 'a', string $categoryColumn = 'catid', string $keyColumn = 'id'): string
    {
        $db = $this->getDb();

        $categoryIds = static::normalizeCategoryIds($categoryIds);

        if (empty($categoryIds)) {
            return '1 = 0';
        }

        $catidColumn = $db->quoteName($tableAlias . '.' . $categoryColumn);
        $idColumn    = $db->quoteName($tableAlias . '.' . $keyColumn);

        $primaryCondition = $this->buildPrimaryCategoryCondition($catidColumn, $categoryIds, $includeSubcategories, $levels);

        if (!static::isEnabled($this->typeAlias)) {
            return '(' . $primaryCondition . ')';
        }

        // An id list keeps the OR index friendly, "id IN (subquery)" forces a scan of the whole item table
        $secondaryIds = ArrayHelper::toInteger(
            $db->setQuery($this->getMappedItemIdsQuery($categoryIds, $includeSubcategories, $levels))->loadColumn()
        );

        if (!$secondaryIds) {
            return $primaryCondition;
        }

        return '(' . $primaryCondition . ' OR ' . $idColumn . ' IN (' . implode(',', $secondaryIds) . '))';
    }

    /**
     * Apply an index-friendly primary and secondary category filter.
     *
     * @param   QueryInterface  $query                 The query to filter.
     * @param   string          $itemTable             Item table name.
     * @param   array           $categoryIds           Category IDs to match.
     * @param   bool            $includeSubcategories  Include child categories.
     * @param   int             $levels                Maximum child depth.
     * @param   string          $tableAlias            Item table alias.
     * @param   string          $categoryColumn        Primary category column.
     * @param   string          $keyColumn             Item key column.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function applyCategoryMembershipFilter(QueryInterface $query, string $itemTable, array $categoryIds, bool $includeSubcategories = false, int $levels = 1, string $tableAlias = 'a', string $categoryColumn = 'catid', string $keyColumn = 'id'): void
    {
        $db          = $this->getDb();
        $categoryIds = static::normalizeCategoryIds($categoryIds);

        if (!$categoryIds) {
            $query->where('1 = 0');
            return;
        }

        if (!static::isEnabled($this->typeAlias)) {
            $query->where($this->buildPrimaryCategoryCondition($db->quoteName($tableAlias . '.' . $categoryColumn), $categoryIds, $includeSubcategories, $levels));

            return;
        }

        // PostgreSQL scans the whole item table for the join with the union, the OR with an id list stays on the indexes
        if ($db->getServerType() === 'postgresql') {
            $query->where($this->buildCategoryMembershipCondition($categoryIds, $includeSubcategories, $levels, $tableAlias, $categoryColumn, $keyColumn));

            return;
        }

        $primary = $db->createQuery()
            ->select($db->quoteName('p.' . $keyColumn, 'item_id'))
            ->from($db->quoteName($itemTable, 'p'))
            ->where($this->buildPrimaryCategoryCondition($db->quoteName('p.' . $categoryColumn), $categoryIds, $includeSubcategories, $levels));

        // UNION is required: one item can be in both sets. The mapped-item
        // query is embedded in this outer query, so its alias must be unique
        // when more than one membership filter is applied.
        $alias = 'catmatch' . self::$membershipAliasCounter++;

        $secondary = $this->getMappedItemIdsQuery($categoryIds, $includeSubcategories, $levels);

        $query->innerJoin(
            '(' . $primary . ' UNION ' . $secondary . ') AS ' . $db->quoteName($alias),
            $db->quoteName($alias . '.item_id') . ' = ' . $db->quoteName($tableAlias . '.' . $keyColumn)
        );
    }

    /**
     * Build the primary category condition portion.
     *
     * @param   string             $catidColumn          The quoted catid column name.
     * @param   array              $categoryIds          The category IDs array.
     * @param   bool               $includeSubcategories Whether to include subcategories.
     * @param   int                $levels               Maximum depth.
     *
     * @return  string  The primary category SQL condition.
     *
     * @since   __DEPLOY_VERSION__
     */
    private function buildPrimaryCategoryCondition(string $catidColumn, array $categoryIds, bool $includeSubcategories, int $levels): string
    {
        $categoryIdList = $this->getCategoryIdList($categoryIds, $includeSubcategories, $levels);

        if ($categoryIdList === '') {
            return '1 = 0';
        }

        return $catidColumn . ' IN (' . $categoryIdList . ')';
    }

    /**
     * Get the given categories, optionally with their descendants, as a comma separated id list.
     *
     * @param   array  $categoryIds           The normalized category IDs.
     * @param   bool   $includeSubcategories  Whether to include subcategories.
     * @param   int    $levels                Maximum depth.
     *
     * @return  string  The id list, empty when no category matches.
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getCategoryIdList(array $categoryIds, bool $includeSubcategories, int $levels): string
    {
        if (!$includeSubcategories) {
            return implode(',', $categoryIds);
        }

        // An id list keeps the indexes on the category columns usable, the nested set subquery does not
        return implode(',', ArrayHelper::toInteger(
            $this->getDb()->setQuery($this->getDescendantCategoryIdsQuery($categoryIds, $levels, true))->loadColumn()
        ));
    }

    /**
     * Add category rows to mapping table.
     * Includes duplicate prevention to prevent database errors during batch operations.
     *
     * @param   integer  $itemId  The item ID.
     * @param   array    $catIds  Array of category IDs to add.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function addMappings(int $itemId, array $catIds): void
    {
        if (!static::isEnabled($this->typeAlias)) {
            return;
        }

        if (empty($catIds)) {
            return;
        }

        $db = $this->getDb();

        // Prevent duplicate key errors: check what already exists
        $existing = $this->getCurrentSecondaryCategoriesByItem($itemId);
        $catIds   = array_diff($catIds, $existing);

        if (empty($catIds)) {
            return;
        }

        // Get max ordering to append new items at the end
        $maxOrderingQuery = $db->createQuery()
            ->select('MAX(' . $db->quoteName('ordering') . ')')
            ->from($db->quoteName('#__category_item_map'))
            ->where($db->quoteName('context') . ' = :context')
            ->where($db->quoteName('item_id') . ' = :itemId')
            ->bind(':context', $this->typeAlias, ParameterType::STRING)
            ->bind(':itemId', $itemId, ParameterType::INTEGER);

        $maxOrdering = (int) $db->setQuery($maxOrderingQuery)->loadResult();
        $ordering    = $maxOrdering + 1;

        $query = $db->createQuery()
            ->insert($db->quoteName('#__category_item_map'))
            ->columns([
                $db->quoteName('context'),
                $db->quoteName('item_id'),
                $db->quoteName('category_id'),
                $db->quoteName('ordering'),
            ]);

        $boundValues = [];

        foreach (array_values($catIds) as $index => $catId) {
            $contextKey    = ':context' . $index;
            $itemIdKey     = ':itemId' . $index;
            $categoryIdKey = ':categoryId' . $index;
            $orderingKey   = ':ordering' . $index;

            $boundValues[$contextKey]    = $this->typeAlias;
            $boundValues[$itemIdKey]     = $itemId;
            $boundValues[$categoryIdKey] = (int) $catId;
            $boundValues[$orderingKey]   = $ordering++;

            $query->values(
                implode(',', [$contextKey, $itemIdKey, $categoryIdKey, $orderingKey])
            )
                ->bind($contextKey, $boundValues[$contextKey], ParameterType::STRING)
                ->bind($itemIdKey, $boundValues[$itemIdKey], ParameterType::INTEGER)
                ->bind($categoryIdKey, $boundValues[$categoryIdKey], ParameterType::INTEGER)
                ->bind($orderingKey, $boundValues[$orderingKey], ParameterType::INTEGER);
        }

        $db->setQuery($query)->execute();
    }

    /** Add one category mapping to multiple items in three queries. */
    public function addMappingsToItems(array $itemIds, int $catId): void
    {
        if (!static::isEnabled($this->typeAlias)) {
            return;
        }

        $itemIds = static::normalizeCategoryIds($itemIds);
        if (!$itemIds || $catId <= 0) {
            return;
        }

        $db       = $this->getDb();
        $existing = array_map('intval', $db->setQuery($db->createQuery()
            ->select($db->quoteName('item_id'))->from($db->quoteName('#__category_item_map'))
            ->where($db->quoteName('context') . ' = ' . $db->quote($this->typeAlias))
            ->where($db->quoteName('category_id') . ' = ' . $catId)
            ->whereIn($db->quoteName('item_id'), $itemIds, ParameterType::INTEGER))->loadColumn());
        $itemIds = array_values(array_diff($itemIds, $existing));
        if (!$itemIds) {
            return;
        }

        $max = $db->setQuery($db->createQuery()
            ->select([$db->quoteName('item_id'), 'MAX(' . $db->quoteName('ordering') . ') AS ' . $db->quoteName('maxo')])
            ->from($db->quoteName('#__category_item_map'))
            ->where($db->quoteName('context') . ' = ' . $db->quote($this->typeAlias))
            ->whereIn($db->quoteName('item_id'), $itemIds, ParameterType::INTEGER)
            ->group($db->quoteName('item_id')))->loadAssocList('item_id', 'maxo');
        $query = $db->createQuery()->insert($db->quoteName('#__category_item_map'))
            ->columns($db->quoteName(['context', 'item_id', 'category_id', 'ordering']));
        $boundValues = [];

        foreach ($itemIds as $i => $itemId) {
            $keys                  = [':context' . $i, ':item' . $i, ':category' . $i, ':ordering' . $i];
            $boundValues[$keys[0]] = $this->typeAlias;
            $boundValues[$keys[1]] = (int) $itemId;
            $boundValues[$keys[2]] = $catId;
            $boundValues[$keys[3]] = ((int) ($max[$itemId] ?? 0)) + 1;

            $query->values(implode(',', $keys))
                ->bind($keys[0], $boundValues[$keys[0]], ParameterType::STRING)
                ->bind($keys[1], $boundValues[$keys[1]], ParameterType::INTEGER)
                ->bind($keys[2], $boundValues[$keys[2]], ParameterType::INTEGER)
                ->bind($keys[3], $boundValues[$keys[3]], ParameterType::INTEGER);
        }
        $db->setQuery($query)->execute();
    }

    /**
     * Remove category rows from mapping table.
     *
     * @param   integer  $itemId  The item ID.
     * @param   array    $catIds  Array of category IDs to remove.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function removeMappings(int $itemId, array $catIds): void
    {
        if (empty($catIds)) {
            return;
        }

        $db = $this->getDb();

        $catIds      = array_values($catIds);
        $boundCatIds = [];
        $catIdKeys   = [];

        foreach ($catIds as $index => $catId) {
            $catIdKey               = ':categoryId' . $index;
            $boundCatIds[$catIdKey] = (int) $catId;
            $catIdKeys[]            = $catIdKey;
        }

        $query = $db->createQuery()
            ->delete($db->quoteName('#__category_item_map'))
            ->where($db->quoteName('context') . ' = :context')
            ->where($db->quoteName('item_id') . ' = :itemId')
            ->where($db->quoteName('category_id') . ' IN (' . implode(',', $catIdKeys) . ')')
            ->bind(':context', $this->typeAlias, ParameterType::STRING)
            ->bind(':itemId', $itemId, ParameterType::INTEGER);

        foreach (array_keys($boundCatIds) as $catIdKey) {
            $query->bind($catIdKey, $boundCatIds[$catIdKey], ParameterType::INTEGER);
        }

        $db->setQuery($query)->execute();
    }

    /**
     * Get current secondary categories for a single item.
     *
     * @param   integer  $itemId  The item ID.
     *
     * @return  array  An array of category IDs.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getCurrentSecondaryCategoriesByItem(int $itemId): array
    {
        if (!static::isEnabled($this->typeAlias)) {
            return [];
        }

        $db = $this->getDb();

        $query = $db->createQuery()
            ->select($db->quoteName('category_id'))
            ->from($db->quoteName('#__category_item_map'))
            ->where($db->quoteName('context') . ' = :context')
            ->where($db->quoteName('item_id') . ' = :itemId')
            ->bind(':context', $this->typeAlias, ParameterType::STRING)
            ->bind(':itemId', $itemId, ParameterType::INTEGER);

        return array_map('intval', $db->setQuery($query)->loadColumn());
    }

    /**
     * Get secondary category IDs for multiple items, keyed by item ID.
     *
     * @param   array  $itemIds  Item IDs.
     *
     * @return  array<int, array<int, int>>
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getSecondaryCategoriesForItems(array $itemIds): array
    {
        $itemIds = static::normalizeCategoryIds($itemIds);

        if (!$itemIds) {
            return [];
        }

        if (!static::isEnabled($this->typeAlias)) {
            return array_fill_keys($itemIds, []);
        }

        $db   = $this->getDb();
        $rows = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['item_id', 'category_id']))
                ->from($db->quoteName('#__category_item_map'))
                ->where($db->quoteName('context') . ' = ' . $db->quote($this->typeAlias))
                ->whereIn($db->quoteName('item_id'), $itemIds, ParameterType::INTEGER)
                ->order($db->quoteName(['item_id', 'ordering']))
        )->loadAssocList();
        $categories = array_fill_keys($itemIds, []);

        foreach ($rows as $row) {
            $categories[(int) $row['item_id']][] = (int) $row['category_id'];
        }

        return $categories;
    }

    /**
     * Get the number of related items for each secondary category grouped by state.
     *
     * @param   int[]   $categoryIds      The category ids.
     * @param   string  $itemTable        The database table name for the items (e.g. '#__content').
     * @param   string  $columnStateName  The column name representing the state (defaults to 'state').
     *
     * @return  array<int, array<string, int>>
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getCategoryItemCounts(array $categoryIds, string $itemTable, string $columnStateName = 'state'): array
    {
        if (empty($categoryIds)) {
            return [];
        }

        $db = $this->getDb();

        $counts = [];

        foreach ($categoryIds as $categoryId) {
            foreach (self::COUNTER_NAMES as $counterName) {
                $counts[(int) $categoryId][$counterName] = 0;
            }
        }

        if (!static::isEnabled($this->typeAlias)) {
            return $counts;
        }

        $query = $db->createQuery()
            ->select(
                [
                    $db->quoteName('m.category_id', 'catid'),
                    $db->quoteName('c.' . $columnStateName, 'state'),
                    'COUNT(*) AS ' . $db->quoteName('count'),
                ]
            )
            ->from($db->quoteName('#__category_item_map', 'm'))
            ->innerJoin(
                $db->quoteName($itemTable, 'c'),
                $db->quoteName('c.id') . ' = ' . $db->quoteName('m.item_id')
            )
            ->where($db->quoteName('m.context') . ' = :countContext')
            ->whereIn($db->quoteName('m.category_id'), $categoryIds, ParameterType::INTEGER)
            ->whereIn($db->quoteName('c.' . $columnStateName), array_keys(self::COUNTER_NAMES), ParameterType::INTEGER)
            ->group($db->quoteName(['m.category_id', 'c.' . $columnStateName]))
            ->bind(':countContext', $this->typeAlias, ParameterType::STRING);

        $relations = $db->setQuery($query)->loadObjectList();
        foreach ($relations as $relation) {
            $counts[(int) $relation->catid][self::COUNTER_NAMES[(int) $relation->state]] = (int) $relation->count;
        }
        return $counts;
    }

    /**
     * Builds a query that returns descendant category ids for one or more categories.
     *
     * @param   integer|array  $categoryIds  Category id(s).
     * @param   integer        $levels       Descendant depth.
     * @param   boolean        $includeSelf  Also return the given categories.
     *
     * @return  QueryInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getDescendantCategoryIdsQuery(int|array $categoryIds, int $levels = 1, bool $includeSelf = false): QueryInterface
    {
        $db = $this->getDb();

        $categoryIds = static::normalizeCategoryIds($categoryIds);

        $query = $db->createQuery()
            ->select($db->quoteName('sub.id'))
            ->from($db->quoteName('#__categories', 'sub'))
            ->innerJoin(
                $db->quoteName('#__categories', 'parent'),
                $db->quoteName('sub.lft') . ($includeSelf ? ' >= ' : ' > ') . $db->quoteName('parent.lft')
                    . ' AND ' . $db->quoteName('sub.lft') . ' < ' . $db->quoteName('parent.rgt')
            );

        if (empty($categoryIds)) {
            return $query->where('1 = 0');
        }

        $query->where($db->quoteName('parent.id') . ' IN (' . implode(',', $categoryIds) . ')');

        if ($levels >= 0) {
            $query->where($db->quoteName('sub.level') . ' <= ' . $db->quoteName('parent.level') . ' + ' . (int) $levels);
        }

        return $query;
    }

    /**
     * Builds a query that returns item ids mapped to one or more secondary categories.
     *
     * @param   integer|array  $categoryIds           Category id(s).
     * @param   boolean        $includeSubcategories  Include child categories.
     * @param   integer        $levels                Descendant depth.
     *
     * @return  QueryInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getMappedItemIdsQuery(int|array $categoryIds, bool $includeSubcategories = false, int $levels = 1): QueryInterface
    {
        $db = $this->getDb();

        $categoryIds = static::normalizeCategoryIds($categoryIds);

        $query = $db->createQuery()
            ->select((\count($categoryIds) > 1 || $includeSubcategories ? 'DISTINCT ' : '') . $db->quoteName('m.item_id'))
            ->from($db->quoteName('#__category_item_map', 'm'))
            ->where($db->quoteName('m.context') . ' = ' . $db->quote($this->typeAlias));

        if (empty($categoryIds)) {
            return $query->where('1 = 0');
        }

        if (!static::isEnabled($this->typeAlias)) {
            return $query->where('1 = 0');
        }

        $categoryIdList = $this->getCategoryIdList($categoryIds, $includeSubcategories, $levels);

        if ($categoryIdList === '') {
            return $query->where('1 = 0');
        }

        $query->where($db->quoteName('m.category_id') . ' IN (' . $categoryIdList . ')');

        $app = Factory::getApplication();

        if ($app->isClient('site')) {
            $query->innerJoin($db->quoteName('#__categories', 'mapcat'), $db->quoteName('mapcat.id') . ' = ' . $db->quoteName('m.category_id'));
            $user = $app->getIdentity();

            $query->where($db->quoteName('mapcat.published') . ' = 1');

            if (!$user->authorise('core.admin')) {
                // This query is embedded as SQL in an outer query, so avoid
                // query-local placeholders which would not be bound there.
                $query->where(
                    $db->quoteName('mapcat.access') . ' IN ('
                    . implode(',', array_map('intval', $user->getAuthorisedViewLevels())) . ')'
                );
            }
        }

        return $query;
    }

    /**
     * Load secondary categories for the given items.
     *
     * Adds a secondary_categories property to each item containing
     * the mapped secondary category objects.
     *
     * @param   array  $items  The items to populate.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function loadSecondaryCategoriesForItems(array &$items): void
    {
        if (empty($items)) {
            return;
        }

        $itemIds = [];

        foreach ($items as $item) {
            if (!empty($item->id)) {
                $itemIds[]                  = (int) $item->id;
                $item->secondary_categories = [];
            }
        }

        if (empty($itemIds)) {
            return;
        }

        if (!static::isEnabled($this->typeAlias)) {
            return;
        }

        $db    = $this->getDb();
        $user  = Factory::getApplication()->getIdentity();
        $query = $db->createQuery();

        $query
            ->select([
                $db->quoteName('m.item_id'),
                $db->quoteName('m.ordering'),
                $db->quoteName('c.id'),
                $db->quoteName('c.title'),
                $db->quoteName('c.alias'),
                $db->quoteName('c.parent_id'),
                $db->quoteName('c.created_user_id', 'category_uid'),
                $db->quoteName('c.level', 'category_level'),
                $db->quoteName('c.published', 'category_published'),
                $db->quoteName('parent.id', 'parent_category_id'),
                $db->quoteName('parent.title', 'parent_category_title'),
                $db->quoteName('parent.created_user_id', 'parent_category_uid'),
                $db->quoteName('parent.level', 'parent_category_level'),
            ])
            ->from($db->quoteName('#__category_item_map', 'm'))
            ->innerJoin(
                $db->quoteName('#__categories', 'c'),
                $db->quoteName('c.id') . ' = ' . $db->quoteName('m.category_id')
            )
            ->leftJoin(
                $db->quoteName('#__categories', 'parent'),
                $db->quoteName('parent.id') . ' = ' . $db->quoteName('c.parent_id')
            )
            ->where($db->quoteName('m.context') . ' = :context')
            ->whereIn($db->quoteName('m.item_id'), $itemIds, ParameterType::INTEGER)
            ->bind(':context', $this->typeAlias, ParameterType::STRING)
            ->order($db->quoteName('m.item_id'))
            ->order($db->quoteName('m.ordering'));

        if (Factory::getApplication()->isClient('site')) {
            $query->where($db->quoteName('c.published') . ' = 1');
        }

        if (!$user->authorise('core.admin')) {
            $query->whereIn(
                $db->quoteName('c.access'),
                $user->getAuthorisedViewLevels(),
                ParameterType::INTEGER
            );
        }

        $rows = $db->setQuery($query)->loadObjectList();

        $mapped = [];

        foreach ($rows as $row) {
            $mapped[(int) $row->item_id][] = $row;
        }

        foreach ($items as $item) {
            $item->secondary_categories = $mapped[$item->id] ?? [];
        }
    }

    /**
     * Replace all category mappings for an item with a new set.
     * Explicitly preserves the array keys as the ordering value.
     *
     * @param   integer  $itemId  The item ID.
     * @param   array    $catIds  Array of category IDs.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function replaceMappings(int $itemId, array $catIds): void
    {
        if (!static::isEnabled($this->typeAlias)) {
            return;
        }

        $db = $this->getDb();

        // Delete all existing mappings for this item
        $this->removeAllMappings($itemId);
        if (empty($catIds)) {
            return;
        }

        // Insert new mappings, preserving array keys as ordering
        $query = $db->createQuery()
            ->insert($db->quoteName('#__category_item_map'))
            ->columns([
                $db->quoteName('context'),
                $db->quoteName('item_id'),
                $db->quoteName('category_id'),
                $db->quoteName('ordering'),
            ]);

        $boundValues = [];

        $index = 0;

        foreach ($catIds as $ordering => $categoryId) {
            $contextKey    = ':context' . $index;
            $itemIdKey     = ':itemId' . $index;
            $categoryIdKey = ':categoryId' . $index;
            $orderingKey   = ':ordering' . $index;

            $boundValues[$contextKey]    = $this->typeAlias;
            $boundValues[$itemIdKey]     = $itemId;
            $boundValues[$categoryIdKey] = (int) $categoryId;
            $boundValues[$orderingKey]   = (int) $ordering;

            $query->values(implode(',', [$contextKey, $itemIdKey, $categoryIdKey, $orderingKey]))
                ->bind($contextKey, $boundValues[$contextKey], ParameterType::STRING)
                ->bind($itemIdKey, $boundValues[$itemIdKey], ParameterType::INTEGER)
                ->bind($categoryIdKey, $boundValues[$categoryIdKey], ParameterType::INTEGER)
                ->bind($orderingKey, $boundValues[$orderingKey], ParameterType::INTEGER);

            $index++;
        }

        $db->setQuery($query)->execute();
    }

    /**
     * Remove all category mappings for one or more items.
     *
     * @param   integer  ...$itemIds  One or more item IDs.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function removeAllMappings(int ...$itemIds): void
    {
        if (empty($itemIds)) {
            return;
        }

        $db = $this->getDb();

        $itemIds      = array_values($itemIds);
        $boundItemIds = [];
        $itemIdKeys   = [];

        foreach ($itemIds as $index => $itemId) {
            $itemIdKey                = ':itemId' . $index;
            $boundItemIds[$itemIdKey] = (int) $itemId;
            $itemIdKeys[]             = $itemIdKey;
        }

        $query = $db->createQuery()
            ->delete($db->quoteName('#__category_item_map'))
            ->where($db->quoteName('context') . ' = :context')
            ->where($db->quoteName('item_id') . ' IN (' . implode(',', $itemIdKeys) . ')')
            ->bind(':context', $this->typeAlias, ParameterType::STRING);

        foreach (array_keys($boundItemIds) as $itemIdKey) {
            $query->bind($itemIdKey, $boundItemIds[$itemIdKey], ParameterType::INTEGER);
        }

        $db->setQuery($query)->execute();
    }
}
