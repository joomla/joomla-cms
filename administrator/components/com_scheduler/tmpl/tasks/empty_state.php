<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_scheduler
 *
 * @copyright   (C) 2021 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Help\Help;
use Joomla\CMS\Layout\LayoutHelper;

/** @var \Joomla\Component\Scheduler\Administrator\View\Tasks\HtmlView $this */

$displayData = [
    'textPrefix'    => 'COM_SCHEDULER',
    'formURL'       => 'index.php?option=com_scheduler&task=task.add',
    'helpURL'       => Help::createUrl('Scheduled_Tasks'),
    'icon'          => 'icon-clock clock',
    'controlFields' => $this->filterForm->renderControlFields(),
];

if ($this->getCurrentUser()->authorise('core.create', 'com_scheduler')) {
    $displayData['createURL'] = 'index.php?option=com_scheduler&view=select&layout=default';
}

echo LayoutHelper::render('joomla.content.emptystate', $displayData);
