<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_finder
 *
 * @copyright   (C) 2011 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Finder\Administrator\Table;

use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Nested;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\String\StringHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Map table class for the Finder package.
 *
 * @since  2.5
 */
class MapTable extends Nested
{
    /**
     * Constructor
     *
     * @param   DatabaseInterface     $db          Database connector object
     * @param   ?DispatcherInterface  $dispatcher  Event dispatcher for this table
     *
     * @since   2.5
     */
    public function __construct(DatabaseInterface $db, ?DispatcherInterface $dispatcher = null)
    {
        parent::__construct('#__finder_taxonomy', 'id', $db, $dispatcher);

        $this->setColumnAlias('published', 'state');
        $this->access = (int) Factory::getApplication()->get('access');
    }

    /**
     * Override check function
     *
     * @return  boolean
     *
     * @see     Table::check()
     * @since   4.0.0
     */
    public function check()
    {
        try {
            parent::check();
        } catch (\Exception $e) {
            $this->setError($e->getMessage());

            return false;
        }

        // Check for a title.
        if (trim($this->title) == '') {
            $this->setError(Text::_('JLIB_DATABASE_ERROR_MUSTCONTAIN_A_TITLE_CATEGORY'));

            return false;
        }

        $this->alias = ApplicationHelper::stringURLSafe($this->title, $this->language);

        if (trim($this->alias) == '') {
            $this->alias = md5(serialize($this->getProperties()));
        }

        // The alias column is limited to 400 characters, and transliteration can make an alias longer than its title.
        $this->alias = StringHelper::substr($this->alias, 0, 400);

        return true;
    }

    /**
     * Override rebuild function to keep the path within the size of its column.
     *
     * @param   integer  $parentId  The root of the tree to rebuild.
     * @param   integer  $leftId    The left id to start with in building the tree.
     * @param   integer  $level     The level to assign to the current nodes.
     * @param   string   $path      The path to the current nodes.
     *
     * @return  integer|boolean  1 + value of root rgt on success, false on failure
     *
     * @see     Nested::rebuild()
     * @since   __DEPLOY_VERSION__
     */
    public function rebuild($parentId = null, $leftId = 0, $level = 0, $path = '')
    {
        return parent::rebuild($parentId, $leftId, $level, StringHelper::substr($path, 0, 400));
    }

    /**
     * Override rebuildPath function to keep the path within the size of its column.
     *
     * @param   integer  $pk  Primary key of the node for which to get the path.
     *
     * @return  boolean  True on success.
     *
     * @see     Nested::rebuildPath()
     * @since   __DEPLOY_VERSION__
     */
    public function rebuildPath($pk = null)
    {
        $k  = $this->_tbl_key;
        $pk = $pk ?? $this->$k;

        // Get the aliases for the path from the node to the root node.
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select('p.alias')
            ->from($this->_tbl . ' AS n, ' . $this->_tbl . ' AS p')
            ->where('n.lft BETWEEN p.lft AND p.rgt')
            ->where('n.' . $k . ' = ' . (int) $pk)
            ->order('p.lft');
        $segments = $db->setQuery($query)->loadColumn();

        // Make sure to remove the root path if it exists in the list.
        if (!empty($segments) && $segments[0] === 'root') {
            array_shift($segments);
        }

        $path = StringHelper::substr(trim(implode('/', $segments), ' /\\'), 0, 400);

        $query->clear()
            ->update($this->_tbl)
            ->set('path = ' . $db->quote($path))
            ->where($k . ' = ' . (int) $pk);
        $db->setQuery($query)->execute();

        $this->path = $path;

        return true;
    }
}
