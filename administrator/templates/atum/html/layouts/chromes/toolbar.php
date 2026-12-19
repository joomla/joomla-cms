<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  Templates.Atum
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Module chrome for rendering the toolbar with its toggle button
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$module = $displayData['module'];

if (trim((string) $module->content) === '') {
    return;
}

HTMLHelper::_('bootstrap.collapse', '.toggler-toolbar');
?>
<button class="navbar-toggler toggler-toolbar toggler-burger collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#subhead-container" aria-controls="subhead-container" aria-expanded="false" aria-label="<?php echo Text::_('TPL_ATUM_TOOLBAR'); ?>">
    <span class="toggler-toolbar-icon"></span>
</button>
<div id="subhead-container" class="subhead mb-3">
    <div class="row">
        <div class="col-md-12">
            <?php echo $module->content; ?>
        </div>
    </div>
</div>
