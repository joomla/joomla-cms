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
            // Choosing a sort order reloads the list, so tell screen reader users beforehand.
            $reloads = $field->fieldname === 'fullordering'
                && ($field->onchange || str_contains((string) $field->class, 'js-select-submit-on-change'));

            if ($reloads) {
                $field->description = Text::_('JGLOBAL_SORT_BY_RELOAD_DESC');
            }
            ?>
            <div class="js-stools-field-list">
                <span class="visually-hidden"><?php echo $field->label; ?></span>
                <?php echo $field->input; ?>
                <?php if ($reloads) : ?>
                    <span id="<?php echo $field->id; ?>-desc" class="visually-hidden"><?php echo $field->description; ?></span>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
