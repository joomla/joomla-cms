<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.autosave
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\System\Autosave;

use Joomla\CMS\Date\Date;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;
use Joomla\Plugin\System\Autosave\Exception\AutosaveException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Store private drafts for individual edit forms.
 *
 * Every write is one conditional statement, so concurrent requests of the same form cannot overwrite newer values.
 *
 * @since  __DEPLOY_VERSION__
 */
final class DraftStore
{
    /**
     * The number of drafts with values a user keeps, and separately the number of drafts without values. Older drafts
     * are deleted, as Versions deletes the oldest versions.
     *
     * @var    integer
     * @since  __DEPLOY_VERSION__
     */
    public const MAX_OWNER_ROWS = 64;

    /**
     * The tasks that FormController registers for save(), e.g. article.apply.
     *
     * @var    string[]
     * @since  __DEPLOY_VERSION__
     */
    public const SAVE_TASKS = ['apply', 'save', 'save2menu', 'save2new', 'save2copy', 'editAssociations'];

    /**
     * The largest draft, in bytes.
     *
     * @var    integer
     * @since  __DEPLOY_VERSION__
     */
    public const MAX_PAYLOAD_BYTES = 4194304;

    /**
     * How long a draft is kept after its last change, in seconds.
     *
     * @var    integer
     * @since  __DEPLOY_VERSION__
     */
    public const IDLE_TTL = 604800;

    /**
     * How long a draft without values is kept after its last change, in seconds, e.g. the draft of a form that is open
     * but unchanged, or whose values were discarded. Such a draft holds no work, only the form that may still use it.
     *
     * @var    integer
     * @since  __DEPLOY_VERSION__
     */
    public const EMPTY_TTL = 86400;

    /**
     * How long a draft is kept after its form was opened, in seconds.
     *
     * @var    integer
     * @since  __DEPLOY_VERSION__
     */
    public const ABSOLUTE_TTL = 2592000;

    /**
     * How long the draft of a saved form is remembered, so that a late autosave of that form cannot store it again.
     *
     * @var    integer
     * @since  __DEPLOY_VERSION__
     */
    public const SAVED_TTL = 86400;

    /**
     * Constructor.
     *
     * @param   DatabaseInterface  $db  The database.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * Store the draft of a form that is shown, without values.
     *
     * Every form stores its own draft when it opens, as FormController checks out the item that it opens for editing,
     * so forms that open at the same time cannot overwrite each other's drafts. A draft without values is never
     * offered. Its form deletes it when the page is left, see release(). A page that ends without telling, e.g. when
     * the browser stops, leaves it until it expires, so the owner's expired drafts are deleted here, and only the
     * newest drafts without values are kept.
     *
     * @param   integer  $owner       The user ID of the owner.
     * @param   array    $descriptor  The description of the saved item.
     * @param   Date     $now         The current time.
     *
     * @return  array  The draft, with a new draft ID.
     *
     * @throws  AutosaveException  When there is no owner.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function open(int $owner, array $descriptor, Date $now): array
    {
        if ($owner <= 0) {
            throw new AutosaveException('forbidden', 'Draft storage requires an existing owner.');
        }

        $draft = [
            'draft_id'          => bin2hex(random_bytes(16)),
            'owner_id'          => $owner,
            'context'           => $descriptor['context'],
            'target_id'         => $descriptor['target'],
            'scope'             => $descriptor['scope'],
            'excluded_fields'   => $descriptor['excluded_fields'],
            'baseline_revision' => $descriptor['revision'],
            'created'           => $now->toSql(),
        ];

        $row = (object) ([
            'scope'           => json_encode($draft['scope'], JSON_THROW_ON_ERROR),
            'excluded_fields' => json_encode($draft['excluded_fields'], JSON_THROW_ON_ERROR),
            'client_revision' => 0,
            'saved'           => 0,
            'modified'        => $draft['created'],
            'expires'         => $this->deadline($now, self::EMPTY_TTL),
        ] + $draft);

        $this->deleteExpired($owner, $draft['created']);

        // The newest drafts without values, with the one stored now. The others are deleted while they hold no values:
        // a form that autosaved its draft since keeps it.
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('draft_id'))
            ->from($this->db->quoteName('#__autosave_drafts'))
            ->where($this->db->quoteName('owner_id') . ' = :owner')
            ->where($this->db->quoteName('payload') . ' IS NULL')
            ->order($this->db->quoteName('modified') . ' DESC, ' . $this->db->quoteName('draft_id'))
            ->bind(':owner', $owner, ParameterType::INTEGER)
            ->setLimit(self::MAX_OWNER_ROWS, self::MAX_OWNER_ROWS - 1);
        $older = $this->db->setQuery($query)->loadColumn();

        if ($older !== []) {
            $query = $this->db->createQuery()
                ->delete($this->db->quoteName('#__autosave_drafts'))
                ->where($this->db->quoteName('owner_id') . ' = :owner')
                ->where($this->db->quoteName('payload') . ' IS NULL')
                ->whereIn($this->db->quoteName('draft_id'), $older, ParameterType::STRING)
                ->bind(':owner', $owner, ParameterType::INTEGER);
            $this->db->setQuery($query)->execute();
        }

        $this->db->insertObject('#__autosave_drafts', $row);

        return $draft;
    }

    /**
     * Read an unexpired draft of its owner.
     *
     * @param   integer  $owner  The user ID of the owner.
     * @param   string   $id     The draft ID.
     * @param   Date     $now    The current time.
     *
     * @return  array  The draft row.
     *
     * @throws  AutosaveException  When the owner has no such draft or it has expired.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function read(int $owner, string $id, Date $now): array
    {
        $row = $this->load($owner, $id);

        if ($row === null) {
            throw new AutosaveException('draft_not_found', 'The draft was not found.');
        }

        if ($row['expires'] <= $now->toSql()) {
            throw new AutosaveException('draft_expired', 'The draft has expired.');
        }

        return $row;
    }

    /**
     * List the owner's other unsaved drafts of the same item, newest first, without their values.
     *
     * A draft whose changed fields have the values that the form shows holds nothing to restore, e.g. the draft of a
     * page that was reloaded, so it is not listed. It is kept: the form may not autosave these values, as it opened
     * with them.
     *
     * Drafts with the same values are listed once, as the newest of them. The others are kept: each can be the draft
     * of a form that is still open, e.g. in another tab, which continues to autosave in it.
     *
     * @param   array   $draft  The draft of the form that is open.
     * @param   Date    $now    The current time.
     * @param   ?array  $shown  The values that the form shows, normalized, if known.
     *
     * @return  array  The draft headers, with the revision that a discard of the draft names.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function find(array $draft, Date $now, ?array $shown = null): array
    {
        $instant = $now->toSql();
        $query   = $this->sameItem($draft)
            ->select($this->db->quoteName(['draft_id', 'client_revision', 'changed_fields', 'payload_digest', 'baseline_revision', 'modified', 'expires']))
            ->from($this->db->quoteName('#__autosave_drafts'))
            ->where($this->db->quoteName('expires') . ' > :now')
            ->where($this->db->quoteName('saved') . ' = 0')
            ->where($this->db->quoteName('payload') . ' IS NOT NULL')
            ->where($this->db->quoteName('draft_id') . ' <> :draft')
            ->order($this->db->quoteName('modified') . ' DESC, ' . $this->db->quoteName('draft_id'))
            ->bind(':now', $instant)
            ->bind(':draft', $draft['draft_id'])
            ->setLimit(self::MAX_OWNER_ROWS);

        $headers = [];

        foreach ($this->db->setQuery($query)->loadAssocList() as $row) {
            $values = $row['payload_digest'];
            $fields = json_decode($row['changed_fields'], true, 32, JSON_THROW_ON_ERROR);

            if ($shown !== null && $values === self::digest(DraftPayload::select($shown, $fields), $fields)) {
                continue;
            }

            unset($row['payload_digest'], $row['changed_fields']);
            $row['client_revision'] = (int) $row['client_revision'];
            $headers[$values] ??= $row;
        }

        return array_values($headers);
    }

    /**
     * Store a newer revision of a draft's values.
     *
     * A form whose edits are undone stores a revision without values. The draft is then offered no more, and an
     * earlier revision that arrives later, e.g. a request of a page that was left, is refused by its revision. A
     * draft that is gone, e.g. expired, is not stored again.
     *
     * @param   array    $draft     The draft, as read() returns it.
     * @param   integer  $revision  The revision that the browser numbered these values with.
     * @param   ?array   $payload   The values of the changed fields, or null when the user has undone all edits.
     * @param   ?array   $changed   The names of the changed fields, as DraftPayload::changedFields() returns them, or
     *                              null with the payload.
     * @param   Date     $now       The current time.
     *
     * @return  array  The draft row after the write.
     *
     * @throws  AutosaveException         When the draft cannot take these values.
     * @throws  \InvalidArgumentException  When only one of the values and the names is given.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function preserve(array $draft, int $revision, ?array $payload, ?array $changed, Date $now): array
    {
        if (($payload === null) !== ($changed === null)) {
            throw new \InvalidArgumentException('The values and the names of the changed fields go together.');
        }

        $encoded = $payload === null ? null : self::encode($payload);

        if ($encoded !== null && \strlen($encoded) > self::MAX_PAYLOAD_BYTES) {
            throw new AutosaveException('payload_too_large', 'The draft is too large. Ordinary saving remains available.');
        }

        $deadline = $this->deadline(new Date($draft['created'], 'UTC'), self::ABSOLUTE_TTL);

        if ($deadline <= $now->toSql()) {
            throw new AutosaveException('draft_expired', 'The draft has expired.');
        }

        $values = [
            'client_revision' => $revision,
            'payload'         => $encoded,
            'changed_fields'  => $changed === null ? null : self::encode($changed),
            'payload_digest'  => $payload === null ? null : self::digest($payload, $changed),
            'modified'        => $now->toSql(),
            'expires'         => min($this->deadline($now, $payload === null ? self::EMPTY_TTL : self::IDLE_TTL), $deadline),
        ];

        $instant = $now->toSql();
        $query   = $this->update($draft, $values)
            ->where($this->db->quoteName('saved') . ' = 0')
            ->where($this->db->quoteName('client_revision') . ' < :revision')
            ->where($this->db->quoteName('expires') . ' > :now')
            ->bind(':revision', $revision, ParameterType::INTEGER)
            ->bind(':now', $instant);

        if ($this->db->setQuery($query)->execute() && $this->db->getAffectedRows() === 1) {
            return ['payload' => $payload, 'changed_fields' => $changed, 'saved' => 0] + $values + $draft;
        }

        // The draft did not take the values: tell why.
        $row = $this->load((int) $draft['owner_id'], $draft['draft_id']);

        if ($row === null) {
            throw new AutosaveException('draft_not_found', 'The draft was not found.');
        }

        if ($row['saved']) {
            throw new AutosaveException('draft_retired', 'The form of this draft has been saved.');
        }

        if ($row['expires'] <= $instant) {
            throw new AutosaveException('draft_expired', 'The draft has expired.');
        }

        // A repeated request, e.g. after a timeout, is acknowledged once more. The values are compared, not
        // $revision: the PostgreSQL driver turns the variables bound to a statement into strings.
        if ($row['client_revision'] === $values['client_revision'] && $row['payload_digest'] === $values['payload_digest']) {
            return $row;
        }

        throw new AutosaveException('revision_conflict', 'A different or newer draft revision is already preserved.');
    }

    /**
     * Close the draft of a form that was saved or that another form continues, so that no late autosave of that
     * form stores it again.
     *
     * @param   array  $draft  The draft, as read() returns it.
     * @param   Date   $now    The current time.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function close(array $draft, Date $now): void
    {
        $values = [
            'saved'          => 1,
            'payload'        => null,
            'changed_fields' => null,
            'payload_digest' => null,
            'modified'       => $now->toSql(),
            'expires'        => $this->deadline($now, self::SAVED_TTL),
        ];

        $this->db->setQuery($this->update($draft, $values))->execute();
    }

    /**
     * Discard the values of a draft of its owner, as it was read or listed, and of the owner's other unsaved drafts of
     * the same item with the same values, which the list showed as this draft.
     *
     * The drafts are kept without values, as the draft of a form that is open but unchanged: each can be the draft of
     * a form that is still open, e.g. in another tab, which continues to autosave in it. A draft without values is
     * offered no more, and is deleted when the page of its form is left or when it expires. A draft that changed since
     * it was read or listed holds newer work, so it keeps its values.
     *
     * A form discards only drafts of its own item, as it lists only those. A draft of another item is treated as
     * missing.
     *
     * @param   array    $draft     The draft of the form that asks, which keeps its values.
     * @param   string   $id        The draft ID.
     * @param   integer  $revision  The revision of the draft that was read or listed.
     * @param   Date     $now       The current time.
     *
     * @return  void
     *
     * @throws  AutosaveException  When the owner has no such draft with values, or it changed since.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function discard(array $draft, string $id, int $revision, Date $now): void
    {
        $owner = (int) $draft['owner_id'];
        $row   = $this->load($owner, $id);

        if ($row === null || $row['payload_digest'] === null || $id === $draft['draft_id'] || !self::isSameItem($row, $draft)) {
            throw new AutosaveException('draft_not_found', 'The draft was not found.');
        }

        $expires = $this->deadline($now, self::EMPTY_TTL);
        $values  = ['payload' => null, 'changed_fields' => null, 'payload_digest' => null, 'expires' => $expires];
        $query   = $this->update($row, $values)
            ->where($this->db->quoteName('saved') . ' = 0')
            ->where($this->db->quoteName('client_revision') . ' = :revision')
            ->where($this->db->quoteName('payload_digest') . ' IS NOT NULL')
            ->bind(':revision', $revision, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();

        if ($this->db->getAffectedRows() !== 1) {
            $current = $this->load($owner, $id);

            if ($current === null || $current['payload_digest'] === null) {
                throw new AutosaveException('draft_not_found', 'The draft was not found.');
            }

            throw new AutosaveException('draft_changed', 'The draft has changed since it was read.');
        }

        // The draft was read with the revision it had, so these are its values.
        $query = $this->sameItem($row)
            ->update($this->db->quoteName('#__autosave_drafts'))
            ->set($this->db->quoteName('payload') . ' = NULL')
            ->set($this->db->quoteName('changed_fields') . ' = NULL')
            ->set($this->db->quoteName('payload_digest') . ' = NULL')
            ->set($this->db->quoteName('expires') . ' = :expires')
            ->where($this->db->quoteName('saved') . ' = 0')
            ->where($this->db->quoteName('payload_digest') . ' = :digest')
            ->where($this->db->quoteName('draft_id') . ' <> :keep')
            ->bind(':expires', $expires)
            ->bind(':digest', $row['payload_digest'])
            ->bind(':keep', $draft['draft_id']);
        $this->db->setQuery($query)->execute();
    }

    /**
     * Delete the owner's oldest drafts with values above the limit, and the owner's expired drafts.
     *
     * Drafts without values, e.g. of forms that are open but unchanged, do not count against the limit, so opening
     * forms never removes unsaved work. They have their own limit, see open(). Drafts with the same values as the draft
     * just written are kept: find() lists them once, and each can be the draft of a form that is still open.
     *
     * The draft just written is never deleted, also when other drafts were changed in the same second: it counts
     * against the limit, and only the other drafts are ordered by their last change.
     *
     * @param   array  $row  The draft after the write, as preserve() returns it.
     *
     * @return  boolean  Whether drafts were deleted, so that a form offers its drafts again.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function prune(array $row): bool
    {
        $deleted = false;
        $owner   = (int) $row['owner_id'];
        $kept    = $row['payload'] === null ? self::MAX_OWNER_ROWS : self::MAX_OWNER_ROWS - 1;
        $query   = $this->db->createQuery()
            ->select($this->db->quoteName(['draft_id', 'client_revision']))
            ->from($this->db->quoteName('#__autosave_drafts'))
            ->where($this->db->quoteName('owner_id') . ' = :owner')
            ->where($this->db->quoteName('payload') . ' IS NOT NULL')
            ->where($this->db->quoteName('draft_id') . ' <> :draft')
            ->order($this->db->quoteName('modified') . ' DESC, ' . $this->db->quoteName('draft_id'))
            ->bind(':owner', $owner, ParameterType::INTEGER)
            ->bind(':draft', $row['draft_id'])
            ->setLimit(self::MAX_OWNER_ROWS, $kept);
        $older = $this->db->setQuery($query)->loadAssocList();

        if ($older !== []) {
            // Each draft is deleted at the revision it was selected with: a form that autosaved it since, e.g. in
            // another tab, made it one of the newest drafts, so it is kept.
            $query = $this->db->createQuery()
                ->delete($this->db->quoteName('#__autosave_drafts'))
                ->where($this->db->quoteName('owner_id') . ' = :owner')
                ->bind(':owner', $owner, ParameterType::INTEGER);
            $selected = [];

            foreach ($older as $index => $draft) {
                $older[$index]['client_revision'] = (int) $draft['client_revision'];

                $query->bind(':prune_draft' . $index, $older[$index]['draft_id'])
                    ->bind(':prune_revision' . $index, $older[$index]['client_revision'], ParameterType::INTEGER);
                $selected[] = '(' . $this->db->quoteName('draft_id') . ' = :prune_draft' . $index
                    . ' AND ' . $this->db->quoteName('client_revision') . ' = :prune_revision' . $index . ')';
            }

            $this->db->setQuery($query->where('(' . implode(' OR ', $selected) . ')'))->execute();
            $deleted = $this->db->getAffectedRows() > 0;
        }

        // Expired drafts are never offered, so deleting them changes no offer.
        $this->deleteExpired($owner, $row['modified']);

        return $deleted;
    }

    /**
     * Delete the draft of a form whose page is left, when the next page does not continue it.
     *
     * A form deletes its draft when it keeps no values in it, or when the form of a new item is cancelled, as
     * FormController::cancel() throws its unsaved values away. Close on the form of a saved item keeps the draft: it is
     * also how the item is checked in. Later autosaves of a deleted draft are refused, as a draft is never stored again
     * once it is gone.
     *
     * @param   integer  $owner  The user ID of the owner.
     * @param   string   $id     The draft ID.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function release(int $owner, string $id): void
    {
        $query = $this->db->createQuery()
            ->delete($this->db->quoteName('#__autosave_drafts'))
            ->where($this->db->quoteName('owner_id') . ' = :owner')
            ->where($this->db->quoteName('draft_id') . ' = :draft')
            ->bind(':owner', $owner, ParameterType::INTEGER)
            ->bind(':draft', $id);
        $this->db->setQuery($query)->execute();
    }

    /**
     * Delete the owner's expired drafts.
     *
     * @param   integer  $owner    The user ID of the owner.
     * @param   string   $instant  The current time, as SQL date.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function deleteExpired(int $owner, string $instant): void
    {
        $query = $this->db->createQuery()
            ->delete($this->db->quoteName('#__autosave_drafts'))
            ->where($this->db->quoteName('owner_id') . ' = :owner')
            ->where($this->db->quoteName('expires') . ' <= :now')
            ->bind(':owner', $owner, ParameterType::INTEGER)
            ->bind(':now', $instant);
        $this->db->setQuery($query)->execute();
    }

    /**
     * Encode draft values, or the names of the changed fields, as they are stored.
     *
     * @param   array  $value  The normalized values, or the names.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Get the digest that identifies the same changes in other drafts and in the form that is shown.
     *
     * The changes are compared exactly, as drafts with the same digest are listed once and discarded together. The form
     * reads the content of its editors once they have started, so it sends the values that it shows.
     *
     * @param   array     $payload  The normalized values of the changed fields.
     * @param   string[]  $changed  The names of the changed fields.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private static function digest(array $payload, array $changed): string
    {
        return hash('sha256', self::encode([$changed, $payload]));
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
        $query = $this->db->createQuery()
            ->delete($this->db->quoteName('#__autosave_drafts'))
            ->where($this->db->quoteName('owner_id') . ' = :owner')
            ->bind(':owner', $owner, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
    }

    /**
     * Delete the drafts of all users of an item, for example when the item is deleted.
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
        $query = $this->db->createQuery()
            ->delete($this->db->quoteName('#__autosave_drafts'))
            ->where($this->db->quoteName('context') . ' = :context')
            ->where($this->db->quoteName('target_id') . ' = :target')
            ->bind(':context', $context)
            ->bind(':target', $target);
        $this->db->setQuery($query)->execute();
    }

    /**
     * Load a draft of its owner. Missing and foreign IDs are intentionally indistinguishable.
     *
     * @param   integer  $owner  The user ID of the owner.
     * @param   string   $id     The draft ID.
     *
     * @return  array|null  The draft row, or null when the owner has no such draft.
     *
     * @since   __DEPLOY_VERSION__
     */
    private function load(int $owner, string $id): ?array
    {
        if ($owner <= 0 || preg_match('/^[a-f0-9]{32}$/D', $id) !== 1) {
            return null;
        }

        $query = $this->db->createQuery()
            ->select('*')
            ->from($this->db->quoteName('#__autosave_drafts'))
            ->where($this->db->quoteName('owner_id') . ' = :owner')
            ->where($this->db->quoteName('draft_id') . ' = :draft')
            ->bind(':owner', $owner, ParameterType::INTEGER)
            ->bind(':draft', $id);
        $row = $this->db->setQuery($query)->loadAssoc();

        if (!$row) {
            return null;
        }

        foreach (['owner_id', 'client_revision', 'saved'] as $key) {
            $row[$key] = (int) $row[$key];
        }

        foreach (['scope', 'excluded_fields', 'payload', 'changed_fields'] as $key) {
            $row[$key] = $row[$key] === null ? null : json_decode($row[$key], true, 32, JSON_THROW_ON_ERROR);
        }

        return $row;
    }

    /**
     * Start an update of the given columns of a draft of its owner.
     *
     * @param   array  $draft   The draft.
     * @param   array  $values  The columns to write.
     *
     * @return  QueryInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    private function update(array $draft, array $values): QueryInterface
    {
        $owner = (int) $draft['owner_id'];
        $query = $this->db->createQuery()
            ->update($this->db->quoteName('#__autosave_drafts'))
            ->where($this->db->quoteName('owner_id') . ' = :owner')
            ->where($this->db->quoteName('draft_id') . ' = :draft')
            ->bind(':owner', $owner, ParameterType::INTEGER)
            ->bind(':draft', $draft['draft_id']);

        foreach ($values as $column => $value) {
            $query->set($this->db->quoteName($column) . ' = :set_' . $column)
                ->bind(':set_' . $column, $values[$column], $value === null ? ParameterType::NULL : (\is_int($value) ? ParameterType::INTEGER : ParameterType::STRING));
        }

        return $query;
    }

    /**
     * Whether two drafts belong to the same owner and item: the same saved item, or for a new item the same place.
     *
     * @param   array  $draft  A draft, as read() returns it.
     * @param   array  $other  Another draft, as read() returns it.
     *
     * @return  boolean
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function isSameItem(array $draft, array $other): bool
    {
        return (int) $draft['owner_id'] === (int) $other['owner_id'] && $draft['context'] === $other['context']
            && $draft['target_id'] === $other['target_id'] && $draft['scope'] === $other['scope'];
    }

    /**
     * Start a query of the owner's drafts of the same item as a draft.
     *
     * @param   array  $draft  The draft.
     *
     * @return  QueryInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    private function sameItem(array $draft): QueryInterface
    {
        $owner = (int) $draft['owner_id'];
        $scope = json_encode($draft['scope'], JSON_THROW_ON_ERROR);
        $query = $this->db->createQuery()
            ->where($this->db->quoteName('owner_id') . ' = :owner')
            ->where($this->db->quoteName('context') . ' = :context')
            ->where($this->db->quoteName('scope') . ' = :scope')
            ->bind(':owner', $owner, ParameterType::INTEGER)
            ->bind(':context', $draft['context'])
            ->bind(':scope', $scope);

        if ($draft['target_id'] === null) {
            return $query->where($this->db->quoteName('target_id') . ' IS NULL');
        }

        return $query->where($this->db->quoteName('target_id') . ' = :target')->bind(':target', $draft['target_id']);
    }

    /**
     * Get the time some seconds after a time, as SQL date.
     *
     * @param   Date     $now      The time.
     * @param   integer  $seconds  The seconds.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function deadline(Date $now, int $seconds): string
    {
        return (new Date('@' . ($now->getTimestamp() + $seconds), 'UTC'))->toSql();
    }
}
