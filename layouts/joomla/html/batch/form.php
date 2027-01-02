<?php

/**
 * @package     Joomla.Site
 * @subpackage  Layout
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Form\Form;

/**
 * Layout variables
 * -----------------
 * @var  array  $displayData  Array with the key form: the batch form with the options added by plugins
 */

$form = $displayData['form'] ?? null;

if (!$form instanceof Form) {
    return;
}

?>
<?php foreach (array_keys($form->getFieldsets()) as $fieldset) : ?>
    <div class="batch-form-fieldset" data-batch-fieldset="<?php echo $this->escape($fieldset); ?>">
        <?php echo $form->renderFieldset($fieldset); ?>
    </div>
<?php endforeach; ?>
