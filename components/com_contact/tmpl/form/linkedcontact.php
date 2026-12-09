<?php

/**
 * @package     Joomla.Site
 * @subpackage  com_contact
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \Joomla\Component\Contact\Site\View\Form\HtmlView $this */
?>
<div class="com-contact-linkedcontact<?php echo $this->pageclass_sfx; ?>">
    <?php if ($this->params->get('show_page_heading')) : ?>
        <div class="page-header">
            <h1>
                <?php echo $this->escape($this->params->get('page_heading')); ?>
            </h1>
        </div>
    <?php endif; ?>

    <?php if (!$this->items) : ?>
        <div class="alert alert-info">
            <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
            <?php echo Text::_('COM_CONTACT_LINKEDCONTACT_NO_CONTACT'); ?>
        </div>
    <?php else : ?>
        <p><?php echo Text::_('COM_CONTACT_LINKEDCONTACT_SELECT'); ?></p>
        <ul class="com-contact-linkedcontact__items list-unstyled">
            <?php foreach ($this->items as $item) : ?>
                <li class="mb-2">
                    <?php if ($item->canEdit) : ?>
                        <a href="<?php echo Route::_($item->link); ?>">
                            <?php echo $this->escape($item->name); ?>
                        </a>
                    <?php else : ?>
                        <?php echo $this->escape($item->name); ?>
                    <?php endif; ?>
                    <?php if ($item->category_title) : ?>
                        <span class="text-muted">(<?php echo $this->escape($item->category_title); ?>)</span>
                    <?php endif; ?>
                    <?php if ((int) $item->published === 0) : ?>
                        <span class="badge bg-warning text-light"><?php echo Text::_('JUNPUBLISHED'); ?></span>
                    <?php endif; ?>
                    <?php if (!$item->canEdit) : ?>
                        <span class="text-muted"><?php echo Text::_('COM_CONTACT_LINKEDCONTACT_NOT_EDITABLE'); ?></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
