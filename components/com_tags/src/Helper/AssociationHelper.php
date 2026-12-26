<?php

/**
 * @package     Joomla.Site
 * @subpackage  com_tags
 *
 * @copyright   (C) 2024 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Tags\Site\Helper;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Associations;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\Utilities\ArrayHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Tags Component Association Helper
 *
 * @since  __DEPLOY_VERSION__
 */
abstract class AssociationHelper
{
    /**
     * Method to get the associations for a given item
     *
     * @param   integer|integer[]  $id      Id or array of ids of the item
     * @param   string             $view    Name of the view
     * @param   string             $layout  View layout
     *
     * @return  array   Array of associations for the item
     *
     * @since  __DEPLOY_VERSION__
     */
    public static function getAssociations($id = 0, $view = null, $layout = null)
    {
        $jinput     = Factory::getApplication()->getInput();
        $view       = $view ?? $jinput->get('view');
        $component  = $jinput->getCmd('option');
        $id         = empty($id) ? $jinput->getInt('id') : $id;
        $clanguages = LanguageHelper::getContentLanguages();

        // The tag view accepts a single id as well as an array of ids
        $id = array_filter(ArrayHelper::toInteger((array) $id));

        if ($layout === null && $jinput->get('view') == $view && $component == 'com_tags') {
            $layout = $jinput->get('layout', '', 'string');
        }

        if ($view === 'tag') {
            if ($id) {
                $temp = [];

                foreach ($id as $i) {
                    $associations = Associations::getAssociations(
                        'com_tags',
                        '#__tags',
                        'com_tags.tag',
                        $i,
                        'id',
                        'alias',
                        null
                    );

                    foreach (array_keys($clanguages) as $lang) {
                        if (!isset($temp[$lang])) {
                            $temp[$lang] = [];
                        }

                        if (isset($associations[$lang])) {
                            $temp[$lang][] = $associations[$lang]->id;
                        } else {
                            $temp[$lang][] = $i;
                        }
                    }
                }

                $return = [];

                foreach ($temp as $tag => $item) {
                    $return[$tag] = RouteHelper::getComponentTagRoute($item, $tag);
                }

                return $return;
            }
        }

        return [];
    }
}
