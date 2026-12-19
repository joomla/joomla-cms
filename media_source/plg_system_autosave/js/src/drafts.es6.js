/**
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * Compare two lists of form values, or two sets of changes.
 *
 * @param {Array|Object} left   The first values.
 * @param {Array|Object} right  The second values.
 *
 * @returns {boolean}
 */
const same = (left, right) => JSON.stringify(left) === JSON.stringify(right);

/** The errors after which the same values can be sent again. */
const RETRYABLE = ['transport_failure', 'service_unavailable', 'internal_error'];

/**
 * Milliseconds without a change before a changed form is autosaved. Pauses between words are shorter,
 * so typing sends no request; a pause in typing saves the form.
 */
const DEBOUNCE = 1000;

/**
 * Milliseconds before a finished change is autosaved: a choice in a list, a checkbox or a switch, or a field that
 * is left. Changes made right after it, e.g. several tags chosen in a row, are autosaved with it.
 */
const FINISHED = 300;

/** Milliseconds before a draft request is given up. */
const TIMEOUT = 15000;

/** The largest request body, in bytes, that browsers send after the page is closed (fetch keepalive). */
const KEEPALIVE_BYTES = 65536;

/**
 * Send the draft requests of one edit form, one autosave at a time.
 */
export default class DraftRuntime {
  /**
   * @param {Object}   options
   * @param {Object}   options.configuration  The form configuration, with the draft ID, endpoint and interval.
   * @param {Function} options.capture        Returns the changed fields: their names (changed) and values (payload).
   * @param {Function} options.shown          Returns the values that the form shows.
   * @param {Function} options.onState        Receives the state and the error code.
   */
  constructor({
    configuration, capture, shown, onState,
  }) {
    this.configuration = configuration;
    this.capture = capture;
    this.shown = shown;
    this.onState = onState;
    this.timer = null;
    this.deadlineTimer = null;
    this.dirtySince = null;
    this.acknowledged = null;
    // Whether the server may keep values of this form: an autosave was sent, and no undo was acknowledged since.
    this.mayHaveDraft = false;
    this.lastPreserved = null;
    // Whether the last autosave removed other drafts, e.g. the oldest drafts above the limit, which the form may offer.
    this.pruned = false;
    this.submitting = false;
    this.hidden = false;
    this.revision = 0;
    this.pending = false;
    this.finishedChange = false;
    this.failed = null;
    this.inFlight = null;
    this.requests = new Set();
    this.destroyed = false;
    this.blocked = false;
    this.state = 'clean';
    this.code = null;
  }

  status(state, code = null) {
    if (this.destroyed) return;
    this.code = code;
    this.state = state;
    this.onState({ state, code });
  }

  changed() {
    if (this.destroyed) return;
    this.revision += 1;
    this.pending = true;
    // A change waits for a pause in typing, also after a finished change.
    this.finishedChange = false;
    if (this.dirtySince === null) this.dirtySince = Date.now();
    // A form that was too large to autosave may fit after this change, e.g. when content was removed.
    if (this.blocked && this.code === 'payload_too_large') {
      this.blocked = false;
      this.failed = null;
    }
    if (this.blocked) return;
    this.status('dirty');
    this.schedule();
  }

  /**
   * Autosave the changes soon, without waiting for a pause in typing: the user finished a change, e.g. chose
   * in a list or left a field.
   */
  finished() {
    if (this.destroyed || !this.pending) return;
    this.finishedChange = true;
    this.schedule();
  }

  stopTimers() {
    clearTimeout(this.timer);
    clearTimeout(this.deadlineTimer);
    this.timer = null;
    this.deadlineTimer = null;
  }

  schedule() {
    if (this.destroyed || this.submitting || this.blocked || this.inFlight || !this.pending) return;
    const due = () => { this.stopTimers(); this.flush(); };
    clearTimeout(this.timer);
    let delay = this.finishedChange ? FINISHED : DEBOUNCE;
    if (this.hidden) delay = 0;
    this.timer = setTimeout(due, delay);
    if (this.deadlineTimer === null) {
      this.deadlineTimer = setTimeout(due, Math.max(0, this.configuration.interval - (Date.now() - this.dirtySince)));
    }
  }

  /**
   * Pause autosaving while the form is saved. The save closes this draft, so no later autosave is needed.
   *
   * @param {boolean} submitting  Whether the form is being saved, or false when the submission was cancelled.
   */
  submit(submitting) {
    if (this.destroyed) return;
    this.submitting = submitting;
    if (submitting) this.stopTimers();
    else this.schedule();
  }

  /**
   * Autosave at once while the page is hidden. A hidden page can be frozen or closed without notice,
   * so its timers may never run again. Newer changes do not wait for an autosave that runs: the server keeps the
   * newest revision, whichever request arrives first.
   */
  hide() {
    if (this.destroyed) return;
    this.hidden = true;
    if (this.submitting) return;
    this.stopTimers();
    if (this.pending && this.inFlight) this.inFlight = null;
    if (this.failed) this.retry();
    else this.flush();
  }

  /**
   * Autosave at once when the page is left. The requests of the page end with it, so the values of an autosave
   * that runs are sent again, with the newer values, in a request that outlives the page. A form that keeps no
   * values deletes its draft, unless the next page continues it, e.g. after a save that fails.
   *
   * @param {boolean} continued  Whether the next page continues the draft of this form.
   */
  leave(continued = false) {
    if (this.destroyed) return;
    if (this.inFlight) {
      this.inFlight = null;
      this.pending = true;
    }
    this.hide();
    // An autosave that hide() sends marks the draft as one that may hold values before the request starts.
    if (!continued && !this.submitting && !this.mayHaveDraft) this.release();
  }

  /**
   * Throw the work of the form away as the page is left, when the form of a new item is cancelled: its changes are
   * not autosaved, and its draft is deleted. An autosave of this form that arrives later is refused, as a draft is
   * never stored again once it is gone.
   */
  abandon() {
    if (this.destroyed) return;
    this.stopTimers();
    this.pending = false;
    this.failed = null;
    this.submitting = true;
    this.release();
  }

  /**
   * Delete the draft of this form, in a request that outlives the page.
   */
  release() {
    this.hidden = true;
    this.request('release', { draft_id: this.configuration.draftId }).catch(() => {
      // The page is gone. A draft without values is never offered, and is deleted when it expires.
    });
  }

  /**
   * Wait for a pause in typing again, now that the page is shown.
   */
  show() {
    this.hidden = false;
  }

  /**
   * Send one request to the draft endpoint.
   *
   * @param {string} operation  The operation, e.g. preserve.
   * @param {Object} data       The request.
   *
   * @returns {Promise<Object>} The data of the answer.
   */
  async request(operation, data) {
    if (this.destroyed) throw new DOMException('Disposed form', 'AbortError');
    const controller = new AbortController();
    const payload = JSON.stringify(data);
    // A request of a hidden page is completed even when the page is closed meanwhile, as far as browsers allow.
    const keepalive = this.hidden && new TextEncoder().encode(payload).length <= KEEPALIVE_BYTES;
    let timedOut = false;
    const timer = setTimeout(() => { timedOut = true; controller.abort(); }, TIMEOUT);
    // Disposing the form cancels its requests, except the one that is to outlive the page.
    if (!keepalive) this.requests.add(controller);
    try {
      const url = new URL(this.configuration.endpoint, globalThis.location.href);
      url.searchParams.set('task', `draft.${operation}`);
      const response = await fetch(url.toString(), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': Joomla.getOptions('csrf.token') },
        body: payload,
        keepalive,
        signal: controller.signal,
      });
      const body = await response.json();
      if (!response.ok || body.success !== true) {
        // The endpoint names each error it reports. An error without a name is com_ajax refusing a user who is
        // not logged in, e.g. after the session expired, before the endpoint runs.
        const refused = response.ok && body.success === false && !body.data;
        throw Object.assign(new Error('Draft request failed'), { code: body.data?.code || (refused ? 'authentication_required' : 'service_unavailable') });
      }
      if (this.destroyed) throw new DOMException('Disposed form', 'AbortError');
      return body.data;
    } catch (error) {
      if (timedOut) throw Object.assign(new Error('Draft response timeout'), { code: 'transport_failure' });
      if (!error.code && error.name !== 'AbortError') error.code = 'transport_failure';
      throw error;
    } finally {
      clearTimeout(timer);
      this.requests.delete(controller);
    }
  }

  flush(retry = false) {
    if (this.destroyed || this.inFlight || (this.blocked && !retry) || (!this.pending && !this.failed)) {
      return this.inFlight || Promise.resolve(false);
    }
    this.stopTimers();
    // A retry sends the failed values again, or the newer values when the form changed since.
    const snapshot = retry && this.failed && !this.pending
      ? this.failed
      : { draft_id: this.configuration.draftId, client_revision: this.revision, ...this.capture() };
    const changes = { changed: snapshot.changed, payload: snapshot.payload };
    if (snapshot.client_revision === this.revision) {
      this.pending = false;
      this.finishedChange = false;
      this.dirtySince = null;
    }
    if (!retry && this.acknowledged && same(changes, this.acknowledged)) {
      this.status('preserved');
      return Promise.resolve(false);
    }
    // A form without changed fields has no unfinished work, for either new or existing items. When the edits are
    // undone, a stored draft would only repeat them, so a revision without values replaces it. A revision, not a
    // removal: an earlier autosave that reaches the server later is then refused instead of storing it again.
    const undone = !snapshot.changed.length;
    if (undone && !this.mayHaveDraft) {
      this.status('clean');
      return Promise.resolve(false);
    }
    // A request may reach storage even if its response never reaches this form.
    this.mayHaveDraft = true;
    this.failed = null;
    this.acknowledged = null;
    this.status('preserving');
    const write = (async () => {
      try {
        const result = await this.request('preserve', undone ? { ...snapshot, payload: null, changed: null } : snapshot);
        if (this.destroyed || this.inFlight !== write) return false;
        this.mayHaveDraft = !undone;
        this.pruned = result.pruned === true;
        this.lastPreserved = undone ? null : result.modified;
        this.acknowledged = undone ? null : changes;
        this.status(this.pending ? 'dirty' : (undone ? 'clean' : 'preserved'));
        return !undone;
      } catch (error) {
        // A save of the form ends this draft; the page is about to show the saved item.
        if (this.destroyed || this.inFlight !== write || this.submitting) return false;
        this.failed = snapshot;
        this.blocked = true;
        const state = error.code === 'base_revision_conflict' ? 'conflict' : 'unavailable';
        this.status(RETRYABLE.includes(error.code) ? 'offline' : state, error.code);
        return false;
      } finally {
        if (this.inFlight === write) {
          this.inFlight = null;
          this.stopTimers();
          this.schedule();
        }
      }
    })();
    this.inFlight = write;
    return write;
  }

  async candidates() {
    const { revision } = this;
    if (!this.pending && !this.inFlight && !this.failed && !this.blocked && !this.lastPreserved) {
      this.status('detecting');
    }
    try {
      // The values that the form shows: a draft with these values holds nothing to restore, so it is not offered.
      const result = await this.request('detect', { draft_id: this.configuration.draftId, payload: this.shown() });
      if (this.destroyed) throw new DOMException('Disposed detection', 'AbortError');
      if (result.conflict && revision === this.revision && !this.inFlight && !this.failed && !this.blocked) {
        this.blocked = true;
        this.status('conflict');
      } else if (this.state === 'detecting') {
        this.status('clean');
      }
      return result;
    } catch (error) {
      if (!this.destroyed && this.state === 'detecting') {
        this.status(RETRYABLE.includes(error.code) ? 'offline' : 'unavailable', error.code);
      }
      throw error;
    }
  }

  /**
   * Read the values of a draft as it was listed. A draft that changed since is not read, with the error draft_changed.
   *
   * @param {string} id        The draft.
   * @param {number} revision  The revision of the draft that was listed.
   */
  async read(id, revision) {
    return this.request('read', { draft_id: this.configuration.draftId, source_id: id, client_revision: revision });
  }

  /**
   * Discard a draft as it was read or listed. A draft that changed since is kept, with the error draft_changed.
   *
   * @param {string} id        The draft.
   * @param {number} revision  The revision of the draft that was read or listed.
   */
  async discard(id, revision) {
    try {
      await this.request('discard', { draft_id: this.configuration.draftId, source_id: id, client_revision: revision });
    } catch (error) {
      // Missing and foreign IDs have the same response, and a draft that is not stored needs no removal.
      if (error.code !== 'draft_not_found') throw error;
    }
  }

  /**
   * Close the draft of the page that this form continues: the server deletes it, as a save does, so that an autosave
   * of that page that arrives later cannot store it again. It does so only when it belongs to the item of this form.
   *
   * @param {string} id  The draft of the previous page.
   */
  async close(id) {
    try {
      await this.request('close', { draft_id: this.configuration.draftId, source_id: id });
    } catch (error) {
      // A draft that is gone or has expired cannot be stored again either.
      if (!['draft_not_found', 'draft_expired'].includes(error.code)) throw error;
    }
  }

  /**
   * Try a failed autosave again. Only a failure to reach the server is tried again, never while the form is saved.
   *
   * @returns {Promise<boolean>} Whether the values were autosaved.
   */
  retry() {
    if (this.destroyed || this.submitting || this.state !== 'offline' || !this.failed) return Promise.resolve(false);
    this.blocked = false;
    return this.flush(true);
  }

  destroy() {
    if (this.destroyed) return;
    this.destroyed = true;
    this.stopTimers();
    this.requests.forEach((controller) => controller.abort());
    this.requests.clear();
  }
}
