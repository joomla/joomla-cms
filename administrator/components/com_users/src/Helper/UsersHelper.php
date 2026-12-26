<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_users
 *
 * @copyright   (C) 2017 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Users\Administrator\Helper;

use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Helper\UserGroupsHelper;

\defined('_JEXEC') or die;

/**
 * Users component helper.
 *
 * @since  1.6
 */
class UsersHelper extends ContentHelper
{
    /**
     * Get a list of the user groups for filtering.
     *
     * @return  array  An array of \JHtmlOption elements.
     *
     * @since   1.6
     */
    public static function getGroups()
    {
        $options = UserGroupsHelper::getInstance()->getAll();

        foreach ($options as &$option) {
            $option->value = $option->id;
            $option->text  = str_repeat('- ', $option->level) . $option->title;
        }

        return $options;
    }

    /**
     * Get a list of the User Groups for Viewing Access Levels
     *
     * @param   string  $rules  User Groups in JSON format
     *
     * @return  string  $groups  Comma separated list of User Groups
     *
     * @since   3.6
     */
    public static function getVisibleByGroups($rules)
    {
        $rules = json_decode($rules);

        if (!$rules) {
            return false;
        }

        $db    = Factory::getDbo();
        $query = $db->createQuery()
            ->select($db->quoteName('title', 'text'))
            ->from($db->quoteName('#__usergroups'))
            ->whereIn($db->quoteName('id'), $rules);
        $db->setQuery($query);

        $groups = $db->loadColumn();
        $groups = implode(', ', $groups);

        return $groups;
    }
}
