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
 * holds only state transitions — free of error display and runtime state (Issue
 * #152): webservice calls go through the callExternalFunction adapter
 * {@see module:local_ai_task_guide/utils}, the upload pipeline error display
 * lives in {@see module:local_ai_task_guide/upload} (Issue #145), and the lock
 * poll's interval lifecycle is owned by the lock-overlay component.
 *
 * @module     local_ai_task_guide/mutations
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {SENDERS, VIEW_MODES} from 'local_ai_task_guide/constants';
import {isLimitReached} from 'local_ai_task_guide/limit';
import {callExternalFunction} from 'local_ai_task_guide/utils';
import {processUploadFile} from 'local_ai_task_guide/upload';

/**
 * Errorcode {@see send_message::execute()} throws while the Plenumsphase locks the
 * Aufgabenbot — a business error folded into the lock state (no error display),
 * unlike any other failure which the adapter surfaces as an exception dialog.
 */
const LOCKED_ERRORCODE = 'aufgabenbot_error_locked';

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
     * config.contextlength (Issue #123), not from the caller. A Plenumsphase lock error is
     * folded into the lock state (the overlay reacts immediately); any other failure
     * surfaces through the adapter's exception display, so the mutation stays a pure
     * state transition.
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
            sender: SENDERS.STUDENT,
            message,
            attachment,
        });
        state.sending.active = true;
        state.sending.lastMessage = message;
        state.attachment.datauri = '';
        state.attachment.attachmenttype = '';
        stateManager.setReadOnly(true);

        let locked = false;
        const result = await callExternalFunction('local_ai_task_guide_send_message', {
            cmid: state.config.cmid,
            message,
            attachment,
            attachmenttype,
            contextlength: state.config.contextlength,
        }, {
            onError: (error) => {
                locked = error?.errorcode === LOCKED_ERRORCODE;
                return locked;
            },
        });

        stateManager.setReadOnly(false);
        state.sending.active = false;
        if (result === null) {
            if (locked) {
                state.config.locked = true;
            }
            stateManager.setReadOnly(true);
            return;
        }
        state.sending.lastMessage = '';
        state.messages.add(result.botmessage);
        stateManager.setReadOnly(true);
        mutations.incrementUsage(stateManager);
    },

    /**
     * Increment the daily usage counter by one and maintain the derived
     * config.limitreached value — dispatched on the sendMessage success path
     * (Issue #123). The usageinfo component's watchers turn the new values into
     * the displayed counter; the inputgate component (single owner of the
     * controls' disabled state, Issue #141) reads the same derived value.
     *
     * @param {StateManager} stateManager The current state manager.
     */
    incrementUsage: function(stateManager) {
        const state = stateManager.state;
        stateManager.setReadOnly(false);
        state.config.dailyused = state.config.dailyused + 1;
        state.config.limitreached = isLimitReached(state.config.dailyused, state.config.dailylimit);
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
     * Track the panel visibility (launcher open/close) in the reactive state
     * (Issue #153): the viewmode component's watcher owns all body-class
     * transitions derived from it, so the reactive state is the single truth
     * about the open panel.
     *
     * @param {StateManager} stateManager The current state manager.
     * @param {boolean} open Whether the panel is now visible.
     */
    setPanelOpen: function(stateManager, open) {
        const state = stateManager.state;
        if (state.config.panelopen === open) {
            return;
        }
        stateManager.setReadOnly(false);
        state.config.panelopen = open;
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
     * notification owned by the pipeline itself (Issue #152); the attachment
     * state stays untouched.
     *
     * @param {StateManager} stateManager The current state manager.
     * @param {File} file The selected file.
     */
    uploadAttachment: async function(stateManager, file) {
        const state = stateManager.state;
        const attachment = await processUploadFile(file, state.config.uploadmode);
        if (attachment === null) {
            return;
        }
        stateManager.setReadOnly(false);
        state.attachment.datauri = attachment.datauri;
        state.attachment.attachmenttype = attachment.attachmenttype;
        stateManager.setReadOnly(true);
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
     * One Plenumsphase status tick: fetch local_ai_task_guide_get_plenumsphase_status
     * and fold any lock/unlock change started elsewhere (activity-page shortcut or
     * Aufgabenchatbot-Dashboard) into the config state, so the lock overlay and the
     * chat controls react on their own instead of only on the next send attempt or a
     * page reload. The lock path is already covered immediately by {@see sendMessage}
     * (aufgabenbot_error_locked); this poll drives the unlock path. The periodic
     * schedule itself — start, stop and cleanup — is owned by the lock-overlay
     * component which dispatches this mutation (Issue #152). Ported 1:1 from the
     * legacy local_ai_task_guide/aufgabenbot watchPlenumsphaseStatus.
     *
     * @param {StateManager} stateManager The current state manager.
     */
    refreshLockStatus: async function(stateManager) {
        const state = stateManager.state;
        const status = await callExternalFunction(
            'local_ai_task_guide_get_plenumsphase_status',
            {cmid: state.config.cmid},
            {silent: true}
        );
        if (status === null) {
            return;
        }
        if (status.locked === state.config.locked && status.lockeduntil === state.config.lockeduntil) {
            return;
        }
        stateManager.setReadOnly(false);
        state.config.locked = status.locked;
        state.config.lockeduntil = status.lockeduntil;
        stateManager.setReadOnly(true);
    },
};

export default mutations;
