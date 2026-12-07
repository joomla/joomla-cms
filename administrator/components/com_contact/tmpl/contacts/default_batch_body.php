<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_contact
 *
 * @copyright   (C) 2015 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;

/** @var \Joomla\Component\Contact\Administrator\View\Contacts\HtmlView $this */

$published = (int) $this->state->get('filter.published');
$noUser    = true;
?>

<div class="p-3">
    <div class="row">
        <?php if (Multilanguage::isEnabled()) : ?>
            <div class="form-group col-md-6">
                <div class="controls">
                    <?php echo LayoutHelper::render('joomla.html.batch.language', []); ?>
                </div>
            </div>
        <?php endif; ?>
        <div class="form-group col-md-6">
            <div class="controls">
                <?php echo LayoutHelper::render('joomla.html.batch.access', []); ?>
            </div>
        </div>
    </div>
    <div class="row">
        <?php if ($published >= 0) : ?>
            <div class="form-group col-md-6">
                <div class="controls">
                    <?php echo LayoutHelper::render('joomla.html.batch.item', ['extension' => 'com_contact']); ?>
                </div>
            </div>
        <?php endif; ?>
        <div class="form-group col-md-6">
            <div class="controls">
                <?php echo LayoutHelper::render('joomla.html.batch.tag', []); ?>
            </div>
        </div>
    </div>
    <?php // Like in the form, the creator can only be changed with access to the users ?>
    <?php if ($this->getCurrentUser()->authorise('core.manage', 'com_users')) : ?>
        <div class="row">
            <div class="form-group col-md-6">
                <div class="controls">
                    <label id="batch-linked-creator-lbl" for="batch-linked-creator">
                        <?php echo Text::_('COM_CONTACT_BATCH_LINKED_CREATOR_LABEL'); ?>
                    </label>
                    <select name="batch[linked_creator]" class="form-select" id="batch-linked-creator" aria-describedby="batch-linked-creator-desc">
                        <option value=""><?php echo Text::_('COM_CONTACT_BATCH_LINKED_CREATOR_KEEP'); ?></option>
                        <option value="1"><?php echo Text::_('COM_CONTACT_BATCH_LINKED_CREATOR_SET'); ?></option>
                    </select>
                    <div id="batch-linked-creator-desc" class="small text-muted">
                        <?php echo Text::_('COM_CONTACT_BATCH_LINKED_CREATOR_DESC'); ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
<div class="btn-toolbar p-3">
    <joomla-toolbar-button task="contact.batch" class="ms-auto">
        <button type="button" class="btn btn-success"><?php echo Text::_('JGLOBAL_BATCH_PROCESS'); ?></button>
    </joomla-toolbar-button>
</div>
