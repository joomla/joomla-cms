<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.autosave
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\System\Autosave;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Date\Date;
use Joomla\CMS\User\User;
use Joomla\Plugin\System\Autosave\Exception\AutosaveException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Draft operations of the edit forms, and the clean-up after a save.
 *
 * @since  __DEPLOY_VERSION__
 */
final class DraftService
{
    /**
     * Constructor.
     *
     * @param   CMSApplicationInterface  $application  The administrator application, whose components declare the contexts.
     * @param   DraftStore               $store        The draft storage.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function __construct(private readonly CMSApplicationInterface $application, private readonly DraftStore $store)
    {
    }

    /**
     * Open a draft for a prepared form.
     *
     * The draft is stored without values, as FormController checks out the item when it opens the form. It is
     * offered once the form keeps values.
     *
     * @param   User   $user        The owner of the draft.
     * @param   array  $descriptor  The description of the saved item, as the provider gives it.
     * @param   Date   $now         The current time.
     *
     * @return  array  The draft.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function open(User $user, array $descriptor, Date $now): array
    {
        return $this->store->open((int) $user->id, $descriptor, $now);
    }

    /**
     * Delete all drafts of a user, for example when the user account is deleted.
     *
     * @param   integer  $owner  The user ID.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function deleteOwner(int $owner): void
    {
        $this->store->deleteOwner($owner);
    }

    /**
     * Delete the drafts of all users of a deleted item.
     *
     * @param   string  $context  The context of the item, e.g. com_content.article.
     * @param   string  $target   The ID of the item.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function deleteItem(string $context, string $target): void
    {
        $this->store->deleteItem($context, $target);
    }

    /**
     * Execute a request of the draft endpoint.
     *
     * @param   string  $operation  The operation, e.g. preserve.
     * @param   array   $request    The decoded request.
     * @param   User    $user       The current user.
     * @param   Date    $now        The current time.
     *
     * @return  array
     *
     * @throws  AutosaveException          When the draft cannot be used.
     * @throws  \InvalidArgumentException  When the request is invalid.
     *
     * @since  __DEPLOY_VERSION__
     */
    public function execute(string $operation, array $request, User $user, Date $now): array
    {
        $keys = match ($operation) {
            'preserve'          => ['draft_id', 'client_revision', 'payload', 'changed'],
            'read', 'discard'   => ['draft_id', 'source_id', 'client_revision'],
            'close'             => ['draft_id', 'source_id'],
            'detect', 'release' => ['draft_id'],
            default             => throw new \InvalidArgumentException('Unsupported draft operation.'),
        };

        // Detection may send the values that the form shows.
        $optional = $operation === 'detect' ? ['payload' => true] : [];

        if (
            array_diff_key(array_flip($keys), $request) || array_diff_key($request, array_flip($keys), $optional)
            || !\is_string($request['draft_id']) || !\is_string($request['source_id'] ?? '')
        ) {
            throw new \InvalidArgumentException('Invalid draft request.');
        }

        $owner = (int) $user->id;

        // A form reads and discards a draft as it listed it, never the newer work of a form that is still open.
        if (
            \in_array($operation, ['read', 'discard'], true)
            && (!\is_int($request['client_revision']) || $request['client_revision'] < 0)
        ) {
            throw new \InvalidArgumentException('Invalid draft revision.');
        }

        // A form whose page is left deletes its own draft, also when the draft has expired.
        if ($operation === 'release') {
            $this->store->release($owner, $request['draft_id']);

            return [];
        }

        // The draft of the form that asks.
        $draft = $this->store->read($owner, $request['draft_id'], $now);

        if ($operation === 'discard') {
            $this->store->discard($draft, $request['source_id'], $request['client_revision']);

            return [];
        }

        // A form that continues the draft of its previous page, e.g. after the reload task, deletes that draft as a
        // save does. An autosave that the page sent before it was left and that arrives later is then refused, as a
        // draft is never stored again once it is gone. The previous page edited the same item, so a draft of another
        // item, e.g. named by an outdated handover, stays.
        if ($operation === 'close') {
            $previous = $this->store->read($owner, $request['source_id'], $now);

            if (!DraftStore::isSameItem($previous, $draft)) {
                throw new AutosaveException('scope_conflict', 'The draft does not belong to this form.');
            }

            $this->store->release($owner, $previous['draft_id']);

            return [];
        }

        $current = DraftProvider::resolve($this->application, $draft['context'])->read($draft, $user);

        if ($operation === 'preserve') {
            if (!\is_int($request['client_revision']) || $request['client_revision'] < 1) {
                throw new \InvalidArgumentException('Invalid draft revision.');
            }

            if ($current['revision'] !== $draft['baseline_revision']) {
                throw new AutosaveException('base_revision_conflict', 'The item was saved after this form was opened.');
            }

            // The draft keeps the names of the fields that are excluded from its values. A form whose edits are undone
            // sends no values and no changed fields, ordered by its revision like any other autosave.
            $payload = null;
            $changed = null;

            if ($request['payload'] !== null || $request['changed'] !== null) {
                $payload = DraftPayload::normalize($request['payload'], $draft['excluded_fields']);
                $changed = DraftPayload::changedFields($request['changed'], $payload, $draft['excluded_fields']);
            }

            $row = $this->store->preserve($draft, $request['client_revision'], $payload, $changed, $now);

            // The autosave can remove drafts that the form offers, e.g. the oldest drafts above the limit.
            return ['modified' => $row['modified'], 'pruned' => $this->store->prune($row)];
        }

        if ($operation === 'detect') {
            // A draft with the values that the form shows holds nothing to restore, e.g. after a reload of a form that
            // shows the values of its session, as an edit form does until it is saved or closed. The form of a new item
            // offers the unsaved drafts of new items where it belongs, e.g. of a page that was left or of a browser that
            // stopped, as the form of a saved item offers the unsaved drafts of that item.
            $shown      = isset($request['payload']) ? DraftPayload::normalize($request['payload'], $draft['excluded_fields']) : null;
            $candidates = $this->store->find($draft, $now, $shown);

            foreach ($candidates as &$candidate) {
                $candidate['conflict'] = $candidate['baseline_revision'] !== $current['revision'];
                unset($candidate['baseline_revision']);
            }

            return ['candidates' => $candidates, 'conflict' => $current['revision'] !== $draft['baseline_revision']];
        }

        $source = $this->store->read($owner, $request['source_id'], $now);

        if (!DraftStore::isSameItem($source, $draft)) {
            throw new AutosaveException('scope_conflict', 'The draft does not belong to this form.');
        }

        // A draft without values, e.g. discarded in another tab, holds nothing to compare or restore.
        if ($source['payload'] === null) {
            throw new AutosaveException('draft_not_found', 'The draft was not found.');
        }

        // The values that are compared or restored are those of the draft as the form listed it.
        if ($source['client_revision'] !== $request['client_revision']) {
            throw new AutosaveException('draft_changed', 'The draft has changed since it was listed.');
        }

        // Only the owner's own draft values are returned, never values of the saved item: the values of the changed
        // fields, which a restore puts into the form as it is. The revision names these values when the draft is
        // discarded after its restore.
        $payload = DraftPayload::normalize($source['payload'], $draft['excluded_fields']);

        return [
            'payload'         => $payload,
            'changed'         => DraftPayload::changedFields($source['changed_fields'], $payload, $draft['excluded_fields']),
            'client_revision' => $source['client_revision'],
            'conflict'        => $source['baseline_revision'] !== $current['revision'],
        ];
    }

    /**
     * Delete the submitted form's draft after the save of its item succeeded, so that no late autosave stores it again,
     * and discard the drafts that the form restored, whose changes the save kept.
     *
     * A restored draft is kept until the form that restored it is saved, so that the form can still be cancelled: its
     * changes are then offered again. It is discarded as the form read it, as Discard does: a draft that changed since,
     * e.g. in a tab that is still open, holds newer work, so it keeps its values.
     *
     * The user's other drafts of the item, e.g. of another tab, can hold other work, so they stay and are offered as
     * made before the last save, like an older version of the item.
     *
     * Called by the system plugin before the response of a FormController save task that succeeded, never by a request
     * of the draft endpoint.
     *
     * @param   string       $context  The model context, e.g. com_content.article.
     * @param   string|null  $target   The ID of the item that the submitted form edits, or null for a new item.
     * @param   Date         $now      The current time.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function reconcileSave(string $context, ?string $target, Date $now): void
    {
        $application = $this->application;
        $submitted   = $application->getInput()->post->get('autosave', [], 'array');
        $id          = $submitted['draft_id'] ?? null;
        $owner       = (int) $application->getIdentity()->id;

        if (!\is_string($id)) {
            return;
        }

        try {
            $draft = $this->store->read($owner, $id, $now);
        } catch (AutosaveException) {
            // A draft that is gone or expired needs no deleting.
            return;
        }

        // The draft of another form, e.g. of another item that the request names, stays.
        if ($draft['context'] !== $context || $draft['target_id'] !== $target) {
            return;
        }

        $this->store->release($owner, $draft['draft_id']);

        // The restored drafts are named by their ID, with the revision that the form read.
        foreach ((array) ($submitted['restored'] ?? []) as $source => $revision) {
            if (!\is_string($source) || !is_numeric($revision)) {
                continue;
            }

            try {
                // A restore reads drafts of the same item, and of the same place for a new item, which discard() checks.
                $this->store->discard($draft, $source, (int) $revision);
            } catch (AutosaveException) {
                // A draft that is gone, expired or changed since it was read keeps what it holds.
            }
        }
    }
}
