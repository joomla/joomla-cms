<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.autosave
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\Plugin\System\Autosave\DraftView;

/**
 * The autosave status, shown at the end of the page toolbar, which stays in sight while the form scrolls.
 *
 * The text changes silently: a state that needs attention is also reported as a message, which is announced.
 * An unchanged form shows nothing. From the first change until it is autosaved, the status shows "Autosaving...",
 * then "Autosaved". Every state starts hidden, and the autosave script shows the current one when it starts.
 *
 * On a small screen the template collapses the toolbar into a list of full-width buttons, so the status ends that
 * list instead of standing between its buttons. The Bootstrap breakpoint sm is the width where the template does so.
 *
 * The status has the colour of the page text (text-body). The toolbar keeps the dark text colour of the light mode
 * in the dark mode, as only its buttons, which have their own colours, show text in core.
 */
$statusStates = [
    'clean'       => [null, null],
    'detecting'   => [null, null],
    'preserving'  => ['PLG_SYSTEM_AUTOSAVE_DRAFT_STATE_PRESERVING', 'icon-spinner icon-spin'],
    'preserved'   => ['PLG_SYSTEM_AUTOSAVE_DRAFT_STATE_PRESERVED', 'icon-check'],
    'offline'     => ['PLG_SYSTEM_AUTOSAVE_DRAFT_STATE_OFFLINE', 'icon-exclamation-triangle'],
    'conflict'    => ['PLG_SYSTEM_AUTOSAVE_DRAFT_STATE_CONFLICT', 'icon-exclamation-triangle'],
    'unavailable' => ['PLG_SYSTEM_AUTOSAVE_DRAFT_STATE_UNAVAILABLE', 'icon-exclamation-triangle'],
];
?>
<div id="<?php echo DraftView::CONTROLS_ID; ?>-status" class="d-flex align-items-center gap-2 text-body order-last order-sm-0 mt-2 mt-sm-0 ms-sm-3">
    <span data-draft-status aria-busy="false">
        <?php foreach ($statusStates as $statusState => [$statusText, $statusIcon]) : ?>
            <span data-draft-state="<?php echo $statusState; ?>" hidden>
                <?php if ($statusText !== null) : ?>
                    <span class="<?php echo $statusIcon; ?>" aria-hidden="true"></span>
                    <?php echo Text::_($statusText); ?>
                <?php endif; ?>
            </span>
        <?php endforeach; ?>
    </span>
</div>
