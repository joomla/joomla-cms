<?php

/**
 * @package     Joomla.Site
 * @subpackage  com_contact
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \Joomla\Component\Contact\Site\View\Form\HtmlView $this */
/** @var Joomla\CMS\WebAsset\WebAssetManager $wa */
$wa = $this->getDocument()->getWebAssetManager();
$wa->useScript('keepalive')
    ->useScript('form.validate');
?>
<div class="edit item-page<?php echo $this->pageclass_sfx; ?>">
    <?php if ($this->params->get('show_page_heading')) : ?>
        <div class="page-header">
            <h1>
                <?php echo $this->escape($this->params->get('page_heading')); ?>
            </h1>
        </div>
    <?php endif; ?>

    <form action="<?php echo Route::_('index.php'); ?>" method="post"
        name="adminForm" id="adminForm" class="form-validate form-vertical">
        <fieldset>
            <legend><?php echo Text::_(empty($this->item->id) ? 'COM_CONTACT_NEW_CONTACT' : 'COM_CONTACT_EDIT_CONTACT'); ?></legend>
            <?php echo $this->form->renderField('name'); ?>
            <?php echo $this->form->renderField('catid'); ?>
            <?php echo $this->form->renderFieldset('details'); ?>
            <?php // The toggle button of the editor floats, the tags start below it ?>
            <div class="clearfix">
                <?php echo $this->form->renderField('misc'); ?>
            </div>
            <?php echo $this->form->renderField('tags'); ?>
        </fieldset>

        <?php foreach ($this->form->getFieldsets() as $name => $fieldset) : ?>
            <?php // Custom fields ?>
            <?php if (str_starts_with($name, 'fields-') && $this->form->getFieldset($name)) : ?>
                <fieldset>
                    <legend><?php echo Text::_($fieldset->label); ?></legend>
                    <?php if (!empty($fieldset->description)) : ?>
                        <p><?php echo Text::_($fieldset->description); ?></p>
                    <?php endif; ?>
                    <?php echo $this->form->renderFieldset($name); ?>
                </fieldset>
            <?php endif; ?>
        <?php endforeach; ?>

        <?php echo $this->form->renderControlFields(); ?>
        <div class="d-grid gap-2 d-sm-block mb-2">
            <button type="button" class="btn btn-primary" onclick="Joomla.submitbutton('contact.save')">
                <span class="icon-check" aria-hidden="true"></span>
                <?php echo Text::_('JSAVE'); ?>
            </button>
            <button type="button" class="btn btn-danger" onclick="Joomla.submitbutton('contact.cancel')">
                <span class="icon-times" aria-hidden="true"></span>
                <?php echo Text::_('JCANCEL'); ?>
            </button>
            <?php if ($this->params->get('save_history', 0) && $this->item->id && ComponentHelper::isEnabled('com_contenthistory')) : ?>
                <?php echo $this->form->getInput('contenthistory'); ?>
            <?php endif; ?>
        </div>
    </form>
</div>
