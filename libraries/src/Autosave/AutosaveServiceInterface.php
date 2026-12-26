<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Autosave;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The interface for a component whose administrator edit forms keep drafts.
 *
 * @since  __DEPLOY_VERSION__
 */
interface AutosaveServiceInterface
{
    /**
     * Returns the contexts whose edit forms keep drafts, with their options.
     *
     * The context names the component and the view, model and controller of its edit form,
     * e.g. com_content.article. The options are:
     * - scope:    The request variables that tell where a new item belongs, as the controller
     *             appends them to the edit URL, e.g. ['workflow_id', 'extension'] for a transition.
     * - exclude:  The fields that a draft never stores, named with their group as Form names them,
     *             e.g. ['params.hideitems']: fields that the edit layout does not show from the form
     *             data, and values that change without the item being saved. A restore keeps them as the
     *             form shows them. A field that holds a secret, e.g. an API key in a text field, sets the
     *             attribute autosave="false" in its form XML instead, also when an extension adds it to
     *             another form.
     * - ignore:   The table columns that change without the item being saved, e.g. ['impmade', 'clicks']
     *             of a banner, as the ignoreChanges option of a content type lists them for versions.
     *             A change of them does not mean that the item was saved after the form was opened.
     *
     * The model of the context saves the item to a table, as AdminModel does. A restore shows a
     * draft through the reload task of the controller, as Joomla shows the form again after a
     * failed save, so the edit layout must show every other field from the form data.
     *
     * @return  array<string, array{scope?: string[], exclude?: string[], ignore?: string[]}>
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getAutosaveContexts(): array;
}
