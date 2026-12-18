<?php

/**
 * @package     Joomla.Site
 * @subpackage  Layout
 *
 * @copyright   (C) 2016 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Form\Form;

extract($displayData);

/**
 * Layout variables
 * -----------------
 * @var   Form    $tmpl             The Empty form for template
 * @var   array   $forms            Array of JForm instances for render the rows
 * @var   bool    $multiple         The multiple state for the form field
 * @var   int     $min              Count of minimum repeating in multiple mode
 * @var   int     $max              Count of maximum repeating in multiple mode
 * @var   string  $name             Name of the input field.
 * @var   string  $fieldname        The field name
 * @var   string  $fieldId          The field ID
 * @var   string  $control          The forms control
 * @var   string  $label            The field label
 * @var   string  $description      The field description
 * @var   array   $buttons          Array of the buttons that will be rendered
 * @var   bool    $groupByFieldset  Whether group the subform fields by it`s fieldset
 * @var   bool    $hiddenLabel      Whether the legend is visually hidden
 * @var   bool    $required         Is this field required?
 */
$form = $forms[0];
?>

<?php if (!empty($label)) : ?>
<fieldset class="mb-0<?php echo $hiddenLabel ? '' : ' options-form'; ?>">
    <legend<?php echo $hiddenLabel ? ' class="visually-hidden"' : ''; ?>>
        <?php echo $label; ?><?php echo $required ? '<span class="star" aria-hidden="true">&#160;*</span>' : ''; ?>
    </legend>
<?php endif; ?>
<div class="subform-wrapper">
<?php foreach ($form->getGroup('') as $field) : ?>
    <?php echo $field->renderField(); ?>
<?php endforeach; ?>
</div>
<?php if (!empty($label)) : ?>
</fieldset>
<?php endif; ?>
