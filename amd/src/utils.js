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
 * Webservice adapter of the plugin frontend: the single core/ajax seam — all
 * external-function calls of the AMD modules go through
 * {@see callExternalFunction} (Issue #152). The adapter owns the error
 * display so the callers only fold successful results into their state;
 * pattern of block_ai_chat's utils callExternalFunction (ADR 0009: Chat-UI →
 * block_ai_chat-Muster). Unlike block_ai_chat the plugin's external functions
 * return their data directly (no code/message/content envelope).
 *
 * @module     local_ai_task_guide/utils
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {exception as displayException} from 'core/notification';

/**
 * Call a webservice external function and handle errors: on failure the
 * adapter shows the exception and returns null (block_ai_chat pattern), so
 * callers can early-return on null without any error handling of their own.
 *
 * @param {string} methodname The name of the external function to call.
 * @param {object} args The arguments for the external function.
 * @param {object} [options] Error-handling variations for calls that must not
 *      surface an exception dialog.
 * @param {boolean} [options.silent] Suppress the exception display entirely
 *      (background calls that degrade invisibly: initial state load, lock poll).
 * @param {function} [options.onError] Receives the error before any display;
 *      returning a truthy value marks the error handled and suppresses the
 *      exception dialog (business error the caller folds into state, e.g. the
 *      Plenumsphase lock errorcode of {@see send_message::execute()}).
 * @returns {Promise<object|null>} The external function result or null on error.
 */
export const callExternalFunction = async(methodname, args, {silent = false, onError = null} = {}) => {
    let result = null;
    let error = null;
    try {
        result = await fetchMany([{
            methodname: methodname,
            args: args,
        }])[0];
    } catch (ex) {
        error = ex;
    }
    if (error !== null) {
        const handled = onError !== null && await onError(error);
        if (!handled && !silent) {
            await displayException(error);
        }
        return null;
    }
    return result;
};
