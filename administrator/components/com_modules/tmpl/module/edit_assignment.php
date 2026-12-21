<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_modules
 *
 * @copyright   (C) 2009 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\Component\Menus\Administrator\Helper\MenusHelper;
use Joomla\Component\Modules\Administrator\Extension\ModulesComponent;
use Joomla\Component\Modules\Administrator\Helper\ModulesHelper;

/** @var \Joomla\Component\Modules\Administrator\View\Module\HtmlView $this */

// Initialise related data.
$menuTypes = MenusHelper::getMenuLinks();
$wa = $this->getDocument()->getWebAssetManager();
$wa->useScript('joomla.treeselectmenu')
    ->useScript('com_modules.admin-module-edit-assignment');

$params = ComponentHelper::getParams('com_modules');

$inheritEnabled = $params->get('enable_inherit', 0);

if ($inheritEnabled) {
    $wa->usePreset('com_modules.admin-module-inherit');
    Text::script('COM_MODULES_INHERITED_BADGE');
}
?>
<div class="control-group">
    <label id="jform_menus-lbl" class="control-label" for="jform_assignment"><?php echo Text::_('COM_MODULES_MODULE_ASSIGN'); ?></label>
    <div id="jform_menus" class="controls">
        <select class="form-select" name="jform[assignment]" id="jform_assignment">
            <?php echo HTMLHelper::_('select.options', ModulesHelper::getAssignmentOptions($this->item->client_id), 'value', 'text', $this->item->assignment, true); ?>
        </select>
    </div>
</div>
<div id="menuselect-group" class="control-group">
    <label id="jform_menuselect-lbl" class="control-label" for="jform_menuselect"><?php echo Text::_('JGLOBAL_MENU_SELECTION'); ?></label>
    <div id="jform_menuselect" class="controls">
        <?php if (!empty($menuTypes)) : ?>
        <div class="card-header">
            <section class="d-flex align-items-center flex-wrap w-100" aria-label="<?php echo Text::_('COM_MODULES_GLOBAL'); ?>">
                <div class="d-flex align-items-center flex-fill mb-1" role="group" aria-label="<?php echo Text::_('COM_MODULES_GLOBAL_ASSIGN'); ?>"><?php echo Text::_('COM_MODULES_GLOBAL_ASSIGN'); ?>
                    <button id="treeCheckAll" class="btn btn-secondary btn-sm mx-1" type="button">
                        <?php echo Text::_('JALL'); ?>
                    </button>
                    <button id="treeUncheckAll" class="btn btn-secondary btn-sm mx-1" type="button">
                        <?php echo Text::_('JNONE'); ?>
                    </button>
                </div>
                <div class="d-flex align-items-center mb-1 flex-fill" role="group" aria-label="<?php echo Text::_('COM_MODULES_GLOBAL_TREE_EXPAND'); ?>"><?php echo Text::_('COM_MODULES_GLOBAL_TREE_EXPAND'); ?>
                    <button id="treeExpandAll" class="btn btn-secondary btn-sm mx-1" type="button">
                        <?php echo Text::_('JALL'); ?>
                    </button>
                    <button id="treeCollapseAll" class="btn btn-secondary btn-sm mx-1" type="button">
                        <?php echo Text::_('JNONE'); ?>
                    </button>
                </div>
                <div role="search" class="flex-grow-1">
                    <label for="treeselectfilter" class="visually-hidden"><?php echo Text::_('COM_MODULES_SEARCH_MENUITEM'); ?></label>
                    <input type="text" id="treeselectfilter" name="treeselectfilter" class="form-control search-query" autocomplete="off" placeholder="<?php echo Text::_('JSEARCH_FILTER'); ?>">
                </div>
            </section>
        </div>
        <div class="card-body">
            <ul class="treeselect">
                <?php foreach ($menuTypes as &$type) : ?>
                    <?php if (count($type->links)) : ?>
                        <?php $prevlevel = 0; ?>
                    <li>
                        <div class="treeselect-item treeselect-header">
                            <label class="nav-header"><?php echo $type->title; ?></label></div>
                        <?php foreach ($type->links as $i => $link) : ?>
                            <?php
                            if ($prevlevel < $link->level) {
                                echo '<ul class="treeselect-sub">';
                            } elseif ($prevlevel > $link->level) {
                                echo str_repeat('</li></ul>', $prevlevel - $link->level);
                            } else {
                                echo '</li>';
                            }
                            $selected = 0;
                            if ($this->item->assignment == 0) {
                                $selected = 1;
                            } elseif ($this->item->assignment < 0) {
                                $selected = in_array(-$link->value, $this->item->assigned);
                            } elseif ($this->item->assignment > 0) {
                                $selected = in_array($link->value, $this->item->assigned);
                            }

                            $isParent = false;
                            $nextId = $i + 1;
                            if (isset($type->links[$nextId])) {
                                $nextLevel = $type->links[$nextId]->level;
                                $isParent = $link->level < $nextLevel;
                            }
                            ?>
                            <li>
                                <div class="treeselect-item">
                                    <?php
                                    $uselessMenuItem = in_array($link->type, ['separator', 'heading', 'alias', 'url']);
                                    $storedInherit   = (int) ($this->item->inherit[$link->value] ?? ModulesComponent::INHERIT_NONE);
                                    $storedSource    = \in_array($storedInherit, [ModulesComponent::INHERIT_DIRECT, ModulesComponent::INHERIT_ALL], true);
                                    $isSource        = $uselessMenuItem && $storedSource;
                                    // Such an item is only ticked while it passes the module on to its sub-items.
                                    $checked = $selected && (!$uselessMenuItem || $isSource);
                                    // Without the Inherit to dropdown, unticking it is the way to stop that.
                                    $disabled = $uselessMenuItem && ($inheritEnabled || !$isSource);
                                    $id = 'jform_menuselect';
                                    ?>
                                    <input type="checkbox" class="novalidate form-check-input" name="jform[assigned][]" id="<?php echo $id . $link->value; ?>" value="<?php echo (int) $link->value; ?>"<?php echo $storedInherit === ModulesComponent::INHERIT_ADDED ? ' data-inherit-row="1"' : ''; ?><?php echo $checked ? ' checked="checked"' : '';
                                    echo $disabled ? ' disabled="disabled"' : ''; ?>>
                                    <label for="<?php echo $id . $link->value; ?>" class="">
                                        <?php echo $link->text; ?>
                                        <?php if (Multilanguage::isEnabled() && $link->language != '' && $link->language != '*') : ?>
                                            <?php if ($link->language_image) : ?>
                                                <?php echo HTMLHelper::_('image', 'mod_languages/' . $link->language_image . '.gif', $link->language_title, ['title' => $link->language_title], true); ?>
                                            <?php else : ?>
                                                <?php echo '<span class="badge bg-secondary" title="' . $link->language_title . '">' . $link->language_sef . '</span>'; ?>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if ($link->published == 0) : ?>
                                            <?php echo ' <span class="badge bg-secondary">' . Text::_('JUNPUBLISHED') . '</span>'; ?>
                                        <?php endif; ?>
                                        <?php if ($uselessMenuItem) : ?>
                                            <?php echo ' <span class="badge bg-secondary">' . Text::_('COM_MODULES_MENU_ITEM_' . strtoupper($link->type)) . '</span>'; ?>
                                        <?php endif; ?>
                                    </label>
                                    <?php if ($inheritEnabled) : ?>
                                        <?php
                                        // A menu item with children gets the dropdown, and so does one that lost its children but still passes the module on, so that setting stays visible.
                                        $hasInheritControl = ($isParent || $storedSource) && $link->level != 0;
                                        $inheritValue      = $hasInheritControl && $storedSource ? $storedInherit : ModulesComponent::INHERIT_NONE;
                                        ?>
                                        <?php if ($hasInheritControl) : ?>
                                            <?php
                                            $inheritId    = 'jform_inherit' . (int) $link->value;
                                            $inheritTitle = strip_tags($link->text);
                                            ?>
                                            <span class="module-inherit-control">
                                                <label class="module-inherit-label" for="<?php echo $inheritId; ?>"><?php echo Text::_('COM_MODULES_INHERIT_TO_LABEL'); ?></label>
                                                <select
                                                    id="<?php echo $inheritId; ?>"
                                                    class="form-select form-select-sm"
                                                    data-inherit-menu-id="<?php echo (int) $link->value; ?>"
                                                    data-inherit-menu-title="<?php echo $this->escape($inheritTitle); ?>"
                                                    aria-label="<?php echo $this->escape(Text::sprintf('COM_MODULES_INHERIT_TO_MENU_ITEM_LABEL', $inheritTitle)); ?>"
                                                >
                                                    <option value="<?php echo ModulesComponent::INHERIT_NONE; ?>"<?php echo $inheritValue === ModulesComponent::INHERIT_NONE ? ' selected' : ''; ?>><?php echo Text::_('COM_MODULES_INHERIT_NOT_SET'); ?></option>
                                                    <option value="<?php echo ModulesComponent::INHERIT_DIRECT; ?>"<?php echo $inheritValue === ModulesComponent::INHERIT_DIRECT ? ' selected' : ''; ?>><?php echo Text::_('COM_MODULES_INHERIT_DIRECT'); ?></option>
                                                    <option value="<?php echo ModulesComponent::INHERIT_ALL; ?>"<?php echo $inheritValue === ModulesComponent::INHERIT_ALL ? ' selected' : ''; ?>><?php echo Text::_('COM_MODULES_INHERIT_ALL'); ?></option>
                                                </select>
                                            </span>
                                            <input type="hidden" name="jform[inherit][<?php echo (int) $link->value; ?>]" value="<?php echo $inheritValue; ?>">
                                        <?php endif; ?>
                                        <span class="module-inherit-lock-badge badge bg-info d-none"></span>
                                    <?php endif; ?>
                                </div>
                            <?php

                            if (!isset($type->links[$i + 1])) {
                                echo str_repeat('</li></ul>', $link->level);
                            }
                            $prevlevel = $link->level;
                            ?>
                        <?php endforeach; ?>
                    </li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ul>
            <joomla-alert id="noresultsfound" type="warning" class="hidden"><?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?></joomla-alert>
            <div class="hidden" id="treeselectmenu">
                <div class="nav-hover treeselect-menu">
                    <div class="dropdown">
                        <button type="button" data-bs-toggle="dropdown" class="dropdown-toggle btn btn-sm btn-light">
                            <span class="caret"></span>
                            <span class="visually-hidden"><?php echo Text::sprintf('JGLOBAL_TOGGLE_DROPDOWN'); ?></span>
                        </button>
                        <div class="dropdown-menu">
                            <div class="dropdown-header"><?php echo Text::_('COM_MODULES_SUBITEMS'); ?></div>
                            <div class="dropdown-divider"></div>
                            <a class="dropdown-item checkall"><span class="icon-check-square" aria-hidden="true"></span> <?php echo Text::_('JSELECT'); ?></a>
                            <a class="dropdown-item uncheckall"><span class="icon-square" aria-hidden="true"></span> <?php echo Text::_('COM_MODULES_DESELECT'); ?></a>
                            <div class="treeselect-menu-expand">
                                <div class="dropdown-divider"></div>
                                <a class="dropdown-item expandall"><span class="icon-plus" aria-hidden="true"></span> <?php echo Text::_('COM_MODULES_EXPAND'); ?></a>
                                <a class="dropdown-item collapseall"><span class="icon-minus" aria-hidden="true"></span> <?php echo Text::_('COM_MODULES_COLLAPSE'); ?></a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
