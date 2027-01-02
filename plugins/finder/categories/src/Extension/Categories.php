<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Finder.categories
 *
 * @copyright   (C) 2011 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Finder\Categories\Extension;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Finder as FinderEvent;
use Joomla\Component\Finder\Administrator\Indexer\Adapter;
use Joomla\Component\Finder\Administrator\Indexer\Helper;
use Joomla\Component\Finder\Administrator\Indexer\Indexer;
use Joomla\Component\Finder\Administrator\Indexer\Result;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

/**
 * Smart Search adapter for Joomla Categories.
 *
 * @since  2.5
 */
final class Categories extends Adapter implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /**
     * The plugin identifier.
     *
     * @var    string
     * @since  2.5
     */
    protected $context = 'Categories';

    /**
     * The extension name.
     *
     * @var    string
     * @since  2.5
     */
    protected $extension = 'com_categories';

    /**
     * The sublayout to use when rendering the results.
     *
     * @var    string
     * @since  2.5
     */
    protected $layout = 'category';

    /**
     * The type of content that the adapter indexes.
     *
     * @var    string
     * @since  2.5
     */
    protected $type_title = 'Category';

    /**
     * The table name.
     *
     * @var    string
     * @since  2.5
     */
    protected $table = '#__categories';

    /**
     * The field the published state is stored in.
     *
     * @var    string
     * @since  2.5
     */
    protected $state_field = 'published';

    /**
     * Load the language file on instantiation.
     *
     * @var    boolean
     * @since  3.1
     */
    protected $autoloadLanguage = true;

    /**
     * The state, access and parent of a category before it is saved.
     *
     * @var    ?\stdClass
     * @since  __DEPLOY_VERSION__
     */
    private ?\stdClass $oldCategory = null;

    /**
     * Returns an array of events this subscriber will listen to.
     *
     * @return  array
     *
     * @since   5.2.0
     */
    public static function getSubscribedEvents(): array
    {
        return array_merge(parent::getSubscribedEvents(), [
            'onFinderAfterDelete' => 'onFinderAfterDelete',
            'onFinderAfterSave'   => 'onFinderAfterSave',
            'onFinderBeforeSave'  => 'onFinderBeforeSave',
            'onFinderChangeState' => 'onFinderChangeState',
        ]);
    }

    /**
     * Method to setup the indexer to be run.
     *
     * @return  boolean  True on success.
     *
     * @since   2.5
     */
    protected function setup()
    {
        return true;
    }

    /**
     * Method to remove the link information for items that have been deleted.
     *
     * @param   FinderEvent\AfterDeleteEvent   $event  The event instance.
     *
     * @return  void.
     *
     * @since   2.5
     * @throws  \Exception on database error.
     */
    public function onFinderAfterDelete(FinderEvent\AfterDeleteEvent $event): void
    {
        $context = $event->getContext();
        $table   = $event->getItem();

        if ($context === 'com_categories.category') {
            $this->remove($table->id);
        }
    }

    /**
     * Smart Search after save content method.
     * Reindexes the link information for a category that has been saved.
     * It also makes adjustments if the access level of the category has changed.
     *
     * @param   FinderEvent\AfterSaveEvent   $event  The event instance.
     *
     * @return  void
     *
     * @since   2.5
     * @throws  \Exception on database error.
     */
    public function onFinderAfterSave(FinderEvent\AfterSaveEvent $event): void
    {
        $context = $event->getContext();
        $row     = $event->getItem();
        $isNew   = $event->getIsNew();

        // We only want to handle categories here.
        if ($context === 'com_categories.category') {
            // Check if the access levels are different.
            if (!$isNew && $this->old_access != $row->access) {
                // Process the change.
                $this->itemAccessChange($row);
            }

            // Reindex the category item.
            $this->reindex($row->id);

            // The state and access of the subcategories depend on this category.
            if (
                !$isNew && $this->oldCategory !== null
                && ($this->oldCategory->published != $row->published
                || $this->oldCategory->access != $row->access
                || $this->oldCategory->parent_id != $row->parent_id)
            ) {
                $this->reindexDescendants($row->id);
            }
        }
    }

    /**
     * Smart Search before content save method.
     * This event is fired before the data is actually saved.
     *
     * @param   FinderEvent\BeforeSaveEvent   $event  The event instance.
     *
     * @return  void
     *
     * @since   2.5
     * @throws  \Exception on database error.
     */
    public function onFinderBeforeSave(FinderEvent\BeforeSaveEvent $event): void
    {
        $context = $event->getContext();
        $row     = $event->getItem();
        $isNew   = $event->getIsNew();

        // We only want to handle categories here.
        if ($context === 'com_categories.category') {
            // Query the database for the old access level and the parent if the item isn't new.
            if (!$isNew) {
                $this->checkItemAccess($row);

                $db    = $this->getDatabase();
                $id    = (int) $row->id;
                $query = $db->createQuery()
                    ->select($db->quoteName(['published', 'access', 'parent_id']))
                    ->from($db->quoteName('#__categories'))
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':id', $id, ParameterType::INTEGER);

                $this->oldCategory = $db->setQuery($query)->loadObject();
            }
        }
    }

    /**
     * Method to update the link information for items that have been changed
     * from outside the edit screen. This is fired when the item is published,
     * unpublished, archived, or unarchived from the list view.
     *
     * @param   FinderEvent\AfterChangeStateEvent   $event  The event instance.
     *
     * @return  void
     *
     * @since   2.5
     */
    public function onFinderChangeState(FinderEvent\AfterChangeStateEvent $event): void
    {
        $context = $event->getContext();
        $pks     = $event->getPks();
        $value   = $event->getValue();

        // We only want to handle categories here.
        if ($context === 'com_categories.category') {
            /*
             * The published state of a category is tied to the state of its parent categories,
             * so the category and all its subcategories are reindexed.
             */
            foreach ($pks as $pk) {
                $this->reindex((int) $pk);
                $this->reindexDescendants((int) $pk);
            }
        }

        // Handle when the plugin is disabled.
        if ($context === 'com_plugins.plugin' && $value === 0) {
            $this->pluginDisable($pks);
        }
    }

    /**
     * Method to index an item. The item must be a Result object.
     *
     * @param   Result  $item  The item to index as a Result object.
     *
     * @return  void
     *
     * @since   2.5
     * @throws  \Exception on database error.
     */
    protected function index(Result $item)
    {
        // Check if the extension is enabled.
        if (ComponentHelper::isEnabled($this->extension) === false) {
            return;
        }

        // Extract the extension element
        $parts             = explode('.', $item->extension);
        $extension_element = $parts[0];

        // Check if the extension that owns the category is also enabled.
        if (ComponentHelper::isEnabled($extension_element) === false) {
            return;
        }

        $item->setLanguage();

        $extension = ucfirst(substr($extension_element, 4));

        // Initialize the item parameters.
        $item->params = new Registry($item->params);

        $item->metadata = new Registry($item->metadata);

        /*
         * Add the metadata processing instructions based on the category's
         * configuration parameters.
         */

        // Add the meta author.
        $item->metaauthor = $item->metadata->get('author');

        // Handle the link to the metadata.
        $item->addInstruction(Indexer::META_CONTEXT, 'link');
        $item->addInstruction(Indexer::META_CONTEXT, 'metakey');
        $item->addInstruction(Indexer::META_CONTEXT, 'metadesc');
        $item->addInstruction(Indexer::META_CONTEXT, 'metaauthor');
        $item->addInstruction(Indexer::META_CONTEXT, 'author');

        // Deactivated Methods
        // $item->addInstruction(Indexer::META_CONTEXT, 'created_by_alias');

        // Trigger the onContentPrepare event.
        $item->summary = Helper::prepareContent($item->summary, $item->params);

        // Create a URL as identifier to recognise items again.
        $item->url = $this->getUrl($item->id, $item->extension, $this->layout);

        /*
         * Build the necessary route information.
         * Need to import component route helpers dynamically, hence the reason it's handled here.
         */
        $class = $extension . 'HelperRoute';

        // Need to import component route helpers dynamically, hence the reason it's handled here.
        \JLoader::register($class, JPATH_SITE . '/components/' . $extension_element . '/helpers/route.php');

        if (class_exists($class) && method_exists($class, 'getCategoryRoute')) {
            $item->route = $class::getCategoryRoute($item->id, $item->language);
        } else {
            $class = 'Joomla\\Component\\' . $extension . '\\Site\\Helper\\RouteHelper';

            if (class_exists($class) && method_exists($class, 'getCategoryRoute')) {
                $item->route = $class::getCategoryRoute($item->id, $item->language);
            } else {
                // This category has no frontend route.
                return;
            }
        }

        // Get the menu title if it exists.
        $title = $this->getItemMenuTitle($item->url);

        // Adjust the title if necessary.
        if (!empty($title) && $this->params->get('use_menu_title', true)) {
            $item->title = $title;
        }

        // Translate the state. Categories should only be published if all parent categories are published.
        $item->state = $this->translateState($item->state, $item->cat_state);

        // The access levels of the parent categories apply as well.
        $access = $this->getCombinedAccess(
            array_merge([(int) $item->access], $this->getCategoryAccessLevels((int) $item->parent_id))
        );

        if ($access === null) {
            // No view level grants access to exactly the users who may see the category, so hide it.
            $item->state = 0;
        } else {
            $item->access = $access;
        }

        // Get taxonomies to display
        $taxonomies = $this->params->get('taxonomies', ['type', 'language']);

        // Add the type taxonomy data.
        if (\in_array('type', $taxonomies)) {
            $item->addTaxonomy('Type', 'Category');
        }

        // Add the language taxonomy data.
        if (\in_array('language', $taxonomies)) {
            $item->addTaxonomy('Language', $item->language);
        }

        // Get content extras.
        Helper::getContentExtras($item);

        // Index the item.
        $this->indexer->index($item);
    }

    /**
     * Method to get the SQL query used to retrieve the list of content items.
     *
     * @param   mixed  $query  An object implementing QueryInterface or null.
     *
     * @return  QueryInterface  A database object.
     *
     * @since   2.5
     */
    protected function getListQuery($query = null)
    {
        $db = $this->getDatabase();

        // Check if we can use the supplied SQL query.
        $query = $query instanceof QueryInterface ? $query : $db->createQuery();

        $query->select(
            $db->quoteName(
                [
                    'a.id',
                    'a.title',
                    'a.alias',
                    'a.extension',
                    'a.metakey',
                    'a.metadesc',
                    'a.metadata',
                    'a.language',
                    'a.lft',
                    'a.parent_id',
                    'a.level',
                    'a.access',
                    'a.params',
                ]
            )
        )
            ->select(
                $db->quoteName(
                    [
                        'a.description',
                        'a.created_user_id',
                        'a.modified_time',
                        'a.modified_user_id',
                        'a.created_time',
                        'a.published',
                    ],
                    [
                        'summary',
                        'created_by',
                        'modified',
                        'modified_by',
                        'start_date',
                        'state',
                    ]
                )
            );

        // Handle the alias CASE WHEN portion of the query.
        $case_when_item_alias = ' CASE WHEN ';
        $case_when_item_alias .= $query->charLength($db->quoteName('a.alias'), '!=', '0');
        $case_when_item_alias .= ' THEN ';
        $a_id = $query->castAs('CHAR', $db->quoteName('a.id'));
        $case_when_item_alias .= $query->concatenate([$a_id, 'a.alias'], ':');
        $case_when_item_alias .= ' ELSE ';
        $case_when_item_alias .= $a_id . ' END AS slug';

        // The state of the parent categories, NULL for top level categories.
        $ancestorState = $db->createQuery()
            ->select('MIN(CASE WHEN ' . $db->quoteName('p.published') . ' IN (1, 2) THEN 1 ELSE 0 END)')
            ->from($db->quoteName('#__categories', 'p'))
            ->where($db->quoteName('p.lft') . ' < ' . $db->quoteName('a.lft'))
            ->where($db->quoteName('p.rgt') . ' > ' . $db->quoteName('a.rgt'))
            ->where($db->quoteName('p.id') . ' > 1');

        $query->select($case_when_item_alias)
            ->select('(' . $ancestorState . ') AS ' . $db->quoteName('cat_state'))
            ->from($db->quoteName('#__categories', 'a'))
            ->where($db->quoteName('a.id') . ' > 1');

        return $query;
    }

    /**
     * Method to remove a category from the index.
     *
     * The URL of an indexed category contains the component the category belongs to
     * and not com_categories, so the link is found by its type and id.
     *
     * @param   string   $id                The id of the category.
     * @param   boolean  $removeTaxonomies  Remove empty taxonomies.
     *
     * @return  boolean  True on success.
     *
     * @since   __DEPLOY_VERSION__
     * @throws  \Exception on database error.
     */
    protected function remove($id, $removeTaxonomies = true)
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('link_id'))
            ->from($db->quoteName('#__finder_links'));
        $query = $this->whereLink($query, (int) $id);
        $items = $db->setQuery($query)->loadColumn();

        foreach ($items as $item) {
            $this->indexer->remove($item, $removeTaxonomies);
        }

        return true;
    }

    /**
     * Method to change the value of a category in the index.
     *
     * @param   string   $id        The id of the category.
     * @param   string   $property  The property that is being changed.
     * @param   integer  $value     The new value of that property.
     *
     * @return  boolean  True on success.
     *
     * @since   __DEPLOY_VERSION__
     * @throws  \Exception on database error.
     */
    protected function change($id, $property, $value)
    {
        if ($property !== 'state' && $property !== 'access') {
            return true;
        }

        $db    = $this->getDatabase();
        $value = (int) $value;
        $query = $db->createQuery()
            ->update($db->quoteName('#__finder_links'))
            ->set($db->quoteName($property) . ' = :value')
            ->bind(':value', $value, ParameterType::INTEGER);
        $query = $this->whereLink($query, (int) $id);

        $db->setQuery($query)->execute();

        return true;
    }

    /**
     * Method to remove the index entries of categories that don't exist anymore.
     *
     * @return  integer
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onFinderGarbageCollection()
    {
        $db     = $this->getDatabase();
        $typeId = $this->getTypeId();

        $subquery = $db->createQuery()
            ->select(
                'CONCAT(' . $db->quote('index.php?option=') . ', ' . $db->quoteName('extension') . ', '
                . $db->quote('&view=' . $this->layout . '&id=') . ', ' . $db->quoteName('id') . ')'
            )
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('id') . ' > 1');

        $query = $db->createQuery()
            ->select($db->quoteName('link_id'))
            ->from($db->quoteName('#__finder_links'))
            ->where($db->quoteName('type_id') . ' = :typeId')
            ->where($db->quoteName('url') . ' NOT IN (' . $subquery . ')')
            ->bind(':typeId', $typeId, ParameterType::INTEGER);

        $items = $db->setQuery($query)->loadColumn();

        foreach ($items as $item) {
            $this->indexer->remove($item);
        }

        return \count($items);
    }

    /**
     * Method to update the index data on access level changes of a category.
     *
     * The access levels of the parent categories apply to the category as well.
     *
     * @param   \Joomla\CMS\Table\Table  $row  The category table.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function itemAccessChange($row)
    {
        $this->changeAccess(
            (int) $row->id,
            array_merge([(int) $row->access], $this->getCategoryAccessLevels((int) $row->parent_id))
        );
    }

    /**
     * Method to restrict a query on the links table to the index entries of a category.
     *
     * @param   QueryInterface  $query  The query.
     * @param   integer         $id     The id of the category.
     *
     * @return  QueryInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    private function whereLink(QueryInterface $query, int $id): QueryInterface
    {
        $db     = $this->getDatabase();
        $typeId = $this->getTypeId();
        $url    = 'index.php?option=%&view=' . $this->layout . '&id=' . $id;

        return $query
            ->where($db->quoteName('type_id') . ' = :typeId')
            ->where($db->quoteName('url') . ' LIKE :url')
            ->bind(':typeId', $typeId, ParameterType::INTEGER)
            ->bind(':url', $url);
    }

    /**
     * Method to reindex all subcategories of a category.
     *
     * @param   integer  $id  The id of the category.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function reindexDescendants(int $id): void
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('c.id'))
            ->from($db->quoteName('#__categories', 'c'))
            ->join(
                'INNER',
                $db->quoteName('#__categories', 'p'),
                $db->quoteName('c.lft') . ' > ' . $db->quoteName('p.lft') . ' AND ' . $db->quoteName('c.rgt') . ' < ' . $db->quoteName('p.rgt')
            )
            ->where($db->quoteName('p.id') . ' = :id')
            ->order($db->quoteName('c.lft'))
            ->bind(':id', $id, ParameterType::INTEGER);

        foreach ($db->setQuery($query)->loadColumn() as $childId) {
            $this->reindex((int) $childId);
        }
    }

    /**
     * Method to get a SQL query to load the published and access states for
     * a category and its parents.
     *
     * @return  QueryInterface  A database object.
     *
     * @since   2.5
     */
    protected function getStateQuery()
    {
        $query = $this->getDatabase()->createQuery();

        $query->select(
            $this->getDatabase()->quoteName(
                [
                    'a.id',
                    'a.parent_id',
                    'a.access',
                ]
            )
        )
            ->select(
                $this->getDatabase()->quoteName(
                    [
                        'a.' . $this->state_field,
                        'c.published',
                        'c.access',
                    ],
                    [
                        'state',
                        'cat_state',
                        'cat_access',
                    ]
                )
            )
            ->from($this->getDatabase()->quoteName('#__categories', 'a'))
            ->join(
                'INNER',
                $this->getDatabase()->quoteName('#__categories', 'c'),
                $this->getDatabase()->quoteName('c.id') . ' = ' . $this->getDatabase()->quoteName('a.parent_id')
            );

        return $query;
    }
}
