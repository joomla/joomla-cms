<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.autosave
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\ToolbarFactoryInterface;
use Joomla\Plugin\System\Autosave\DraftView;

$alertId = DraftView::CONTROLS_ID . '-alert-message';

$escape = static fn (string $key): string => htmlspecialchars(Text::_($key), ENT_QUOTES, 'UTF-8');

// The list of the dialog is its own form, so its checkboxes and toolbar buttons never refer to the edit form.
$listId      = DraftView::CONTROLS_ID . '-list';
$stub        = DraftView::CONTROLS_ID . '-cb';
$currentForm = Text::_('PLG_SYSTEM_AUTOSAVE_COMPARE_CURRENT');

// The toolbars are built as the Versions dialog builds its toolbar; the list buttons wait for a selection.
$toolbars    = Factory::getContainer()->get(ToolbarFactoryInterface::class);
$listToolbar = $toolbars->createToolbar(DraftView::CONTROLS_ID . '-list-toolbar');
$listToolbar->basicButton('draft-restore', 'PLG_SYSTEM_AUTOSAVE_ACTION_RESTORE')
    ->attributes(['data-draft-action' => 'restore'])
    ->icon('icon-upload')
    ->buttonClass('btn btn-success')
    ->listCheck(true)
    ->form($listId);
$listToolbar->basicButton('draft-compare', 'PLG_SYSTEM_AUTOSAVE_ACTION_COMPARE')
    ->attributes(['data-draft-action' => 'compare'])
    ->icon('icon-search-plus')
    ->listCheck(true)
    ->form($listId);
$listToolbar->basicButton('draft-discard', 'PLG_SYSTEM_AUTOSAVE_ACTION_DISCARD')
    ->attributes(['data-draft-action' => 'discard'])
    ->buttonClass('btn btn-danger')
    ->icon('icon-times')
    ->listCheck(true)
    ->form($listId);

// A comparison replaces the list, with Back, and Restore for a draft that is compared with the form.
$detailToolbar = $toolbars->createToolbar(DraftView::CONTROLS_ID . '-detail-toolbar');
$detailToolbar->basicButton('draft-back', 'JTOOLBAR_BACK')
    ->attributes(['data-draft-action' => 'back'])
    ->icon('icon-arrow-left')
    ->form($listId);
$detailToolbar->basicButton('draft-restore-shown', 'PLG_SYSTEM_AUTOSAVE_ACTION_RESTORE')
    ->attributes(['data-draft-action' => 'restore'])
    ->icon('icon-upload')
    ->buttonClass('btn btn-success')
    ->form($listId);
?>
<div id="<?php echo DraftView::CONTROLS_ID; ?>" data-draft-ui>
    <?php /* The alerts are shown in the system message area like its messages: the type icon, the message, and the buttons below it. */ ?>
    <template data-draft-alert-template>
        <joomla-alert type="info" dismiss close-text="<?php echo $escape('JCLOSE'); ?>" data-draft-alert>
            <div class="alert-heading">
                <span class="info" data-draft-alert-icon></span>
                <span class="visually-hidden" data-draft-alert-type data-info="<?php echo $escape('INFO'); ?>" data-warning="<?php echo $escape('WARNING'); ?>"><?php echo Text::_('INFO'); ?></span>
            </div>
            <div class="alert-wrapper">
                <div class="alert-message">
                    <p id="<?php echo $alertId; ?>">
                        <span data-draft-alert-message="one"><?php echo Text::sprintf('PLG_SYSTEM_AUTOSAVE_ALERT_ONE', '<time data-draft-latest></time>'); ?></span>
                        <span data-draft-alert-message="several" hidden><?php echo Text::sprintf('PLG_SYSTEM_AUTOSAVE_ALERT_SEVERAL', '<time data-draft-latest></time>'); ?></span>
                        <span data-draft-alert-message="conflict" hidden><?php echo Text::_('PLG_SYSTEM_AUTOSAVE_ALERT_CONFLICT'); ?></span>
                    </p>
                    <p class="mb-0">
                        <button type="button" class="btn btn-primary" aria-describedby="<?php echo $alertId; ?>" data-draft-action="review">
                            <?php echo Text::_('PLG_SYSTEM_AUTOSAVE_ACTION_REVIEW'); ?>
                        </button>
                        <button type="button" class="btn btn-danger" aria-describedby="<?php echo $alertId; ?>" data-draft-action="discard-all">
                            <?php echo Text::_('PLG_SYSTEM_AUTOSAVE_ACTION_DISCARD'); ?>
                        </button>
                    </p>
                </div>
            </div>
        </joomla-alert>
    </template>
    <?php /* The dialog is laid out as the Versions dialog page: a toolbar above a list with checkboxes. */ ?>
    <template data-draft-dialog-template>
        <div class="contentpane" data-draft-dialog>
            <?php /* The message container of the Versions page, above the toolbar. The page's own container is behind the
                     dialog, which is destroyed on close; while it is open, document.getElementById() still finds the page's
                     container first. */ ?>
            <div id="system-message-container" aria-live="polite" data-draft-dialog-messages></div>
            <div class="container-popup">
                <div class="subhead noshadow mb-3" data-draft-list-toolbar>
                    <?php echo $listToolbar->render(); ?>
                </div>
                <div class="subhead noshadow mb-3" data-draft-detail-toolbar hidden>
                    <?php echo $detailToolbar->render(); ?>
                </div>
                <form id="<?php echo $listId; ?>" data-stub="<?php echo $stub; ?>" data-draft-list>
                    <table class="table table-sm">
                        <caption class="visually-hidden"><?php echo Text::_('PLG_SYSTEM_AUTOSAVE_DIALOG_TITLE'); ?></caption>
                        <thead>
                            <?php // The widths add up to the 66% of the Versions columns, so the table spaces its Date column alike. ?>
                            <tr>
                                <td class="w-1 text-center">
                                    <?php echo HTMLHelper::_('grid.checkall', 'checkall-toggle', 'Joomla.checkAll(this, \'' . $stub . '\')'); ?>
                                </td>
                                <th scope="col" class="w-15"><?php echo Text::_('JDATE'); ?></th>
                                <th scope="col" class="w-50"><?php echo Text::_('PLG_SYSTEM_AUTOSAVE_DIALOG_EXPIRES'); ?></th>
                            </tr>
                        </thead>
                        <tbody data-draft-rows></tbody>
                        <tbody>
                            <tr>
                                <td class="text-center">
                                    <?php echo HTMLHelper::_('grid.id', 0, 0, false, 'current', $stub, $currentForm, $listId); ?>
                                </td>
                                <th scope="row">
                                    <?php echo $currentForm; ?>
                                    <span class="icon-star" aria-hidden="true"></span>
                                </th>
                                <td>&mdash;</td>
                            </tr>
                        </tbody>
                    </table>
                    <input type="hidden" name="boxchecked" value="0">
                </form>
                <div data-draft-detail hidden>
                    <h2 class="mb-3" tabindex="-1" data-draft-detail-heading>
                        <span data-draft-detail-title="form"><?php echo Text::sprintf('PLG_SYSTEM_AUTOSAVE_COMPARE_HEADING', '<time></time>'); ?></span>
                        <span data-draft-detail-title="drafts" hidden><?php echo Text::sprintf('PLG_SYSTEM_AUTOSAVE_COMPARE_HEADING_DRAFTS', '<time></time>', '<time></time>'); ?></span>
                    </h2>
                    <div data-draft-detail-body></div>
                </div>
            </div>
        </div>
    </template>
    <?php /* A row as the Versions list renders it, with the checkbox of HTMLHelper grid.id for this list. */ ?>
    <template data-draft-row-template>
        <tr>
            <td class="text-center">
                <?php // As in grid.id, nothing separates the label and the checkbox, which would wrap in the narrow column. ?>
                <label data-draft-select-label><span class="visually-hidden"></span></label><input class="form-check-input js-grid-item-is-checked" autocomplete="off" type="checkbox" name="cid[]"
                    data-item-form-id="<?php echo $listId; ?>" data-draft-select>
            </td>
            <th scope="row"><time data-draft-updated></time></th>
            <td><time data-draft-expires></time></td>
        </tr>
    </template>
</div>
