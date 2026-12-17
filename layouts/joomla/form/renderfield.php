
<?php

/**
 * @package     Joomla.Site
 * @subpackage  Layout
 *
 * @copyright   (C) 2014 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;

extract($displayData);

/**
 * Layout variables
 * -----------------
 * @var   array   $options      Optional parameters
 * @var   string  $id           The id of the input this label is for
 * @var   string  $name         The name of the input this label is for
 * @var   string  $label        The html code for the label
 * @var   string  $input        The input field html code
 * @var   string  $description  An optional description to use as in–line help text
 * @var   string  $descClass    The class name to use for the description
 */

if (!empty($options['showonEnabled'])) {
    /** @var Joomla\CMS\WebAsset\WebAssetManager $wa */
    $wa = Factory::getApplication()->getDocument()->getWebAssetManager();
    $wa->useScript('showon');
}

$class           = empty($options['class']) ? '' : ' ' . $options['class'];
$rel             = empty($options['rel']) ? '' : ' ' . $options['rel'];
$descriptionId   = ($id ?? $name) . '-desc';
$popoverId       = $descriptionId . '-popover';
$hideLabel       = !empty($options['hiddenLabel']);
$hideDescription = empty($options['hiddenDescription']) ? false : $options['hiddenDescription'];
$descClass       = ($options['descClass'] ?? '') ?: (!empty($options['inlineHelp']) ? 'hide-aware-inline-help d-none' : '');

if (!empty($parentclass)) {
    $class .= ' ' . $parentclass;
}

// Description classes for the global description toggle.
$globalDescClass = trim('hide-aware-inline-help d-none ' . $descClass);

// Accessible name for the description button.
$descriptionLabel = htmlspecialchars(strip_tags($label) . ' description', ENT_QUOTES, 'UTF-8');

?>
<div class="control-group<?php echo $class; ?>"<?php echo $rel; ?>>
    <?php if ($hideLabel) : ?>
        <div class="visually-hidden"><?php echo $label; ?></div>
    <?php else : ?>
        <div class="control-label">
            <?php echo $label; ?>
            <?php if (!$hideDescription && !empty($description)) : ?>
                <button type="button" class="btn btn-link field-description-button" popovertarget="<?php echo $popoverId; ?>" aria-label="<?php echo $descriptionLabel; ?>">
                    <span class="icon-info-circle" aria-hidden="true"></span>
                </button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="controls">
        <?php if ($hideLabel && !$hideDescription && !empty($description)) : ?>
            <button type="button" class="btn btn-link field-description-button" popovertarget="<?php echo $popoverId; ?>" aria-label="<?php echo $descriptionLabel; ?>">
                <span class="icon-info-circle" aria-hidden="true"></span>
            </button>
        <?php endif; ?>

        <?php echo $input; ?>

        <?php if (!$hideDescription && !empty($description)) : ?>
            <div id="<?php echo $popoverId; ?>" class="field-description-popover" popover="auto">
                <small class="form-text">
                    <?php echo $description; ?>
                </small>
            </div>
            <div id="<?php echo $descriptionId; ?>" class="<?php echo $globalDescClass; ?>">
                <small class="form-text">
                    <?php echo $description; ?>
                </small>
            </div>
        <?php endif; ?>
    </div>
</div>
