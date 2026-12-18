<?php

/**
 * @package     Joomla.Site
 * @subpackage  Layout
 *
 * @copyright   (C) 2013 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$data = $displayData;

// Load the form list fields
$list = $data['view']->filterForm->getGroup('list');
?>
<?php if ($list) : ?>
    <div class="ordering-select">
        <?php foreach ($list as $fieldName => $field) : ?>
            <?php
            // Choosing a sort order must not reload the page, so it is applied with a button instead.
            $classes     = explode(' ', (string) $field->class);
            $applyButton = $field->fieldname === 'fullordering' && in_array('js-select-submit-on-change', $classes, true);

            if ($applyButton) {
                $field->class = implode(' ', array_diff($classes, ['js-select-submit-on-change']));
            }
            ?>
            <div class="js-stools-field-list">
                <span class="visually-hidden"><?php echo $field->label; ?></span>
                <?php if ($applyButton) : ?>
                    <div class="input-group">
                        <?php echo $field->input; ?>
                        <button type="submit" class="btn btn-primary js-stools-btn-sort"><?php echo Text::_('JGLOBAL_APPLY_SORT_ORDER'); ?></button>
                    </div>
                <?php else : ?>
                    <?php echo $field->input; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
