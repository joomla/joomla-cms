<?php

/**
 * @package     Joomla.CMS
 * @subpackage  Layout
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$displayData['document']->getWebAssetManager()->useScript('joomla.edit-description');
?>
<p class="readmore">
    <a href="#description" class="js-show-description">
        <?php echo Text::_('JGLOBAL_SHOW_FULL_DESCRIPTION'); ?>
    </a>
</p>
