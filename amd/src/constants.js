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
 * Shared constants of the Aufgabenchat widget frontend: view modes, dock
 * modes, the body classes, the widget selectors, the reactive event name and
 * the server contract vocabulary (sender/attachment-type, Upload-Modus values,
 * Plenumsphase lock errorcode). Exactly one place for these strings so the
 * consuming modules cannot drift (Issue #144, Issue #153, Issue #161).
 *
 * @module     local_ai_task_guide/constants
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** View modes supported by the widget; the default is the first entry. */
export const VIEW_MODES = ['window', 'openfull', 'dockright', 'dockleft'];

/** Dock modes hide their own dropdown entry while active. */
export const DOCK_MODES = ['dockright', 'dockleft'];

/** Maps the four view modes to their body classes (applied while the panel is open). */
export const VIEW_MODE_BODY_CLASSES = {
    window: 'local-ai-task-guide-aufgabenbot-window',
    openfull: 'local-ai-task-guide-aufgabenbot-openfull',
    dockright: 'local-ai-task-guide-aufgabenbot-dockright',
    dockleft: 'local-ai-task-guide-aufgabenbot-dockleft',
};

/** Body class marking the page as carrying an initialised Aufgabenchat widget. */
export const BODY_CLASS_ACTIVE = 'local-ai-task-guide-aufgabenbot-active';

/** Body class applied while the Aufgabenchat panel is open. */
export const BODY_CLASS_OPEN = 'local-ai-task-guide-aufgabenbot-open';

/** Sender roles of the Aufgabenchat messages (has to be in sync with \local_ai_task_guide\message). */
export const SENDERS = {
    STUDENT: 'student',
    BOT: 'bot',
};

/** Attachment types of the Aufgabenchat (has to be in sync with \local_ai_task_guide\message). */
export const ATTACHMENT_TYPES = {
    IMAGE: 'image',
    PDF: 'pdf',
};

/** Upload-Modus values of the Aufgabenprofil (has to be in sync with \local_ai_task_guide\aufgabenprofil). */
export const UPLOAD_MODES = {
    OFF: 'off',
    IMAGES: 'images',
    FILES: 'files',
};

/**
 * Errorcode {@see send_message::execute()} throws while the Plenumsphase locks the
 * Aufgabenbot — a business error folded into the lock state (no error display),
 * unlike any other failure which the adapter surfaces as an exception dialog.
 */
export const PLENUMSPHASE_LOCKED_ERRORCODE = 'aufgabenbot_error_locked';

/** DOM selectors of the Aufgabenchat widget (mirrored by the mustache templates). */
export const SELECTORS = {
    ROOT: '[data-region="aufgabenbot"]',
    TOGGLE: '[data-action="aufgabenbot-toggle"]',
    CLOSE: '[data-action="aufgabenbot-close"]',
    PANEL: '[data-region="aufgabenbot-panel"]',
    VIEW: '[data-action="aufgabenbot-view"]',
    INPUT: '[data-region="aufgabenbot-input"]',
    SEND: '[data-action="aufgabenbot-send"]',
    LOCK_OVERLAY: '[data-region="aufgabenbot-lock-overlay"]',
    USAGE_INFO: '[data-region="aufgabenbot-usage-info"]',
    MESSAGES: '[data-region="aufgabenbot-messages"]',
    LOADING: '[data-region="aufgabenbot-loading"]',
    FORM: '[data-region="aufgabenbot-form"]',
    CONTEXT_LENGTH: '[data-region="aufgabenbot-context-length"]',
    UPLOAD_BUTTON: '[data-action="aufgabenbot-upload"]',
    UPLOAD_INPUT: '[data-region="aufgabenbot-upload-input"]',
    ATTACHMENT_PREVIEW: '[data-region="aufgabenbot-attachment-preview"]',
    ATTACHMENT_THUMB: '[data-region="aufgabenbot-attachment-thumb"]',
    ATTACHMENT_LABEL: '[data-region="aufgabenbot-attachment-label"]',
    ATTACHMENT_REMOVE: '[data-action="aufgabenbot-attachment-remove"]',
};

/** Name of the reactive state-update event dispatched on the widget root. */
export const EVENT_NAME = 'local_ai_task_guide/stateUpdated';
