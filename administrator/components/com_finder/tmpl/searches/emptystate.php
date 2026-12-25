<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_finder
 *
 * @copyright   (C) 2021 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;

$displayData = [
    'textPrefix' => 'COM_FINDER',
    'formURL'    => 'index.php?option=com_finder&view=searches',
    'helpURL'    => 'https://guide.joomla.org/help-pages-references/smart-search/smart-search-search-term-analysis',
    'icon'       => 'icon-search',
    'title'      => Text::_('COM_FINDER_MANAGER_SEARCHES'),
    'content'    => Text::_('COM_FINDER_EMPTYSTATE_SEARCHES_CONTENT'),

    'controlFields' => $this->filterForm->renderControlFields(),
];

echo LayoutHelper::render('joomla.content.emptystate', $displayData);
