// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Reactive mutations for the Aufgabenchat widget: the complete send/upload loop
 * (Issue #121). All state changes go through these mutations; the components turn
 * the resulting state changes into DOM updates via their watchers. This module
 * holds only state transitions — the upload pipeline (script loading, PDF-to-JPEG
 * rendering, image compression, data-URI conversion, error class) lives in
 * {@see module:local_ai_task_guide/upload} (Issue #145).
 *
 * @module     local_ai_task_guide/mutations
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {addNotification} from 'core/notification';
import {get_string as getString} from 'core/str';
import {VIEW_MODES} from 'local_ai_task_guide/constants';
import {processUploadFile, uploadErrorMessage} from 'local_ai_task_guide/upload';

/**
 * Errorcode {@see send_message::execute()} throws while the Plenumsphase locks the
 * Aufgabenbot — distinguished from other failures so the mutation can update the
 * lock state instead of showing a generic error message.
 */
const LOCKED_ERRORCODE = 'aufgabenbot_error_locked';

/**
 * How often (ms) {@see mutations.refreshLockStatus} polls
 * local_ai_task_guide_get_plenumsphase_status for lock/unlock changes started
 * elsewhere — ported 1:1 from the legacy local_ai_task_guide/aufgabenbot module.
 */
const PLENUMSPHASE_POLL_INTERVAL_MS = 5000;

/**
 * Course module ids a refreshLockStatus poll is already running for — keeps the
 * periodic poll a singleton per widget even if the mutation is dispatched again.
 */
const lockPollCmids = new Set();

/** Sequence counter for client-side placeholder message ids (unique per session). */
let clientSeq = 0;

/**
 * The Aufgabenchat mutations. Registered on the Reactive instance; dispatched by the
 * chat component. Each mutation unlocks the state, applies its changes and relocks it
 * so the state manager publishes the watcher events.
 */
const mutations = {

    /**
     * Send a message — optionally with the pending attachment — to the Aufgabenbot and
     * fold the response into the message state.
     *
     * Phase 1 appends the student's message immediately (optimistic, client-side id) and
     * switches the transient loading state on; phase 2 does the server round trip; phase 3
     * appends the bot reply and switches loading off. The daily counter rises through
     * {@see mutations.incrementUsage} on the success path. The context length comes from
     * config.contextlength (Issue #123), not from the caller. On a lock error the lock
     * state is updated; on any other failure a generic error message is appended as a
     * bot message.
     *
     * @param {StateManager} stateManager The current state manager.
     * @param {string} message The trimmed text message to send.
     */
    sendMessage: async function(stateManager, message) {
        const state = stateManager.state;
        const attachment = state.attachment.datauri;
        const attachmenttype = state.attachment.attachmenttype;

        stateManager.setReadOnly(false);
        state.messages.add({
            id: `student-${++clientSeq}`,
            sender: 'student',
            message,
            attachment,
        });
        state.sending.active = true;
        state.sending.lastMessage = message;
        state.attachment.datauri = '';
        state.attachment.attachmenttype = '';
        stateManager.setReadOnly(true);

        let result;
        try {
            result = await fetchMany([{
                methodname: 'local_ai_task_guide_send_message',
                args: {
                    cmid: state.config.cmid,
                    message,
                    attachment,
                    attachmenttype,
                    contextlength: state.config.contextlength,
                },
            }])[0];
        } catch (error) {
            stateManager.setReadOnly(false);
            state.sending.active = false;
            if (error?.errorcode === LOCKED_ERRORCODE) {
                state.config.locked = true;
            } else {
                const errorText = await getString('aufgabenbot_error_generic', 'local_ai_task_guide');
                state.messages.add({
                    id: `error-${++clientSeq}`,
                    sender: 'bot',
                    message: errorText,
                });
            }
            stateManager.setReadOnly(true);
            return;
        }

        stateManager.setReadOnly(false);
        state.sending.active = false;
        state.sending.lastMessage = '';
        state.messages.add(result.botmessage);
        stateManager.setReadOnly(true);
        mutations.incrementUsage(stateManager);
    },

    /**
     * Increment the daily usage counter by one — dispatched on the sendMessage success
     * path (Issue #123). The usageinfo component's watcher turns the new value into the
     * displayed counter; the inputgate component (single owner of the controls'
     * disabled state, Issue #141) re-derives it from the same config change.
     *
     * @param {StateManager} stateManager The current state manager.
     */
    incrementUsage: function(stateManager) {
        const state = stateManager.state;
        stateManager.setReadOnly(false);
        state.config.dailyused = state.config.dailyused + 1;
        stateManager.setReadOnly(true);
    },

    /**
     * Set the display mode (Issue #123): validates against the four supported view modes
     * and stores the selection in config.viewmode; the viewmode component's watcher maps
     * it onto the body classes and the views dropdown.
     *
     * @param {StateManager} stateManager The current state manager.
     * @param {string} mode The requested view mode.
     */
    setViewMode: function(stateManager, mode) {
        const state = stateManager.state;
        const viewmode = VIEW_MODES.includes(mode) ? mode : VIEW_MODES[0];
        if (state.config.viewmode === viewmode) {
            return;
        }
        stateManager.setReadOnly(false);
        state.config.viewmode = viewmode;
        stateManager.setReadOnly(true);
    },

    /**
     * Store the context length the sendMessage mutation reads (Issue #123). Only users
     * with the manageprofile capability see the setting input (template gating); the
     * minimum of one mirrors {@see send_message::execute()}.
     *
     * @param {StateManager} stateManager The current state manager.
     * @param {number|string} contextlength The new context length.
     */
    setContextLength: function(stateManager, contextlength) {
        const state = stateManager.state;
        const value = Math.max(1, Number.parseInt(contextlength, 10) || 1);
        if (state.config.contextlength === value) {
            return;
        }
        stateManager.setReadOnly(false);
        state.config.contextlength = value;
        stateManager.setReadOnly(true);
    },

    /**
     * Turn an uploaded/pasted/dropped file into the pending attachment state
     * (compressed image or rendered single-page PDF as a data URI) via the upload
     * pipeline module (Issue #145). Processing failures surface as a localized
     * notification; the attachment state stays untouched.
     *
     * @param {StateManager} stateManager The current state manager.
     * @param {File} file The selected file.
     */
    uploadAttachment: async function(stateManager, file) {
        const state = stateManager.state;
        try {
            const attachment = await processUploadFile(file, state.config.uploadmode);
            stateManager.setReadOnly(false);
            state.attachment.datauri = attachment.datauri;
            state.attachment.attachmenttype = attachment.attachmenttype;
            stateManager.setReadOnly(true);
        } catch (error) {
            const message = await uploadErrorMessage(error);
            addNotification({message, type: 'error'});
        }
    },

    /**
     * Clear the pending attachment (attachment-remove affordance).
     *
     * @param {StateManager} stateManager The current state manager.
     */
    clearAttachment: function(stateManager) {
        const state = stateManager.state;
        stateManager.setReadOnly(false);
        state.attachment.datauri = '';
        state.attachment.attachmenttype = '';
        stateManager.setReadOnly(true);
    },

    /**
     * Periodically poll local_ai_task_guide_get_plenumsphase_status and fold any
     * lock/unlock change started elsewhere (activity-page shortcut or
     * Aufgabenchatbot-Dashboard) into the config state, so the lock overlay and the
     * chat controls react on their own instead of only on the next send attempt or a
     * page reload. The lock path is already covered immediately by {@see sendMessage}
     * (aufgabenbot_error_locked); this poll drives the unlock path. Ported 1:1 from the
     * legacy local_ai_task_guide/aufgabenbot watchPlenumsphaseStatus.
     *
     * @param {StateManager} stateManager The current state manager.
     */
    refreshLockStatus: function(stateManager) {
        const state = stateManager.state;
        const cmid = state.config.cmid;
        if (lockPollCmids.has(cmid)) {
            return;
        }
        lockPollCmids.add(cmid);

        setInterval(async() => {
            let status;
            try {
                status = await fetchMany([{
                    methodname: 'local_ai_task_guide_get_plenumsphase_status',
                    args: {cmid},
                }])[0];
            } catch {
                return;
            }
            const lockeduntil = status.lockeduntil;
            if (status.locked === state.config.locked && lockeduntil === state.config.lockeduntil) {
                return;
            }
            stateManager.setReadOnly(false);
            state.config.locked = status.locked;
            state.config.lockeduntil = lockeduntil;
            stateManager.setReadOnly(true);
        }, PLENUMSPHASE_POLL_INTERVAL_MS);
    },
};

export default mutations;
