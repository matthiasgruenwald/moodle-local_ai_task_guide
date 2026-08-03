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
 * the resulting state changes into DOM updates via their watchers.
 *
 * The upload pipeline (image compression, single-page PDF rendering via bundled
 * pdf.js, data-URI conversion) and the send/error/lock handling are ported 1:1
 * from the legacy local_ai_task_guide/aufgabenbot module so the behaviour and the
 * "lebende Referenz" moo-bot.js algorithms stay identical.
 *
 * @module     local_ai_task_guide/mutations
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {addNotification} from 'core/notification';
import {get_string as getString} from 'core/str';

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

/** Upload-Modus value allowing PDF attachments, mirroring {@see \local_ai_task_guide\aufgabenprofil}. */
const UPLOADMODE_FILES = 'files';

/** View modes intentionally scoped to this widget (mirror of the legacy aufgabenbot module). */
const VIEW_MODES = ['window', 'openfull', 'dockright', 'dockleft'];

/** Attachment type values, mirroring {@see \local_ai_task_guide\message}. */
const ATTACHMENTTYPE_IMAGE = 'image';
const ATTACHMENTTYPE_PDF = 'pdf';

/** Images and rendered PDF pages are downscaled to at most this many pixels per side. */
const MAX_IMAGE_DIMENSION_PX = 1920;

/** JPEG re-encoding quality used for both compressed images and rendered PDF pages. */
const IMAGE_JPEG_QUALITY = 0.85;

/** PDF.js is shipped with the plugin so PDF uploads work without external CDN access. */
const PDFJS_BASE_PATH = '/local/ai_task_guide/thirdparty/pdfjs';

/** Maps {@see UploadError} kinds to their localized message string identifiers. */
const UPLOAD_ERROR_STRINGKEYS = {
    unsupportedtype: 'aufgabenbot_upload_error_unsupportedtype',
    uploadnotallowed: 'aufgabenbot_upload_error_uploadnotallowed',
    pdfnotallowed: 'aufgabenbot_upload_error_pdfnotallowed',
    multipage: 'aufgabenbot_upload_error_multipage',
    library: 'aufgabenbot_upload_error_pdflibrary',
    processing: 'aufgabenbot_upload_error_processing',
};

/**
 * A typed, user-facing upload validation/processing error — mapped to a localized
 * message via {@see uploadErrorMessage} instead of carrying raw English text.
 */
class UploadError extends Error {
    /**
     * @param {string} kind One of the keys of {@see UPLOAD_ERROR_STRINGKEYS}.
     * @param {*} [data] Optional `{$a}` placeholder data for the localized message (e.g. page count).
     */
    constructor(kind, data = null) {
        super(kind);
        this.kind = kind;
        this.data = data;
    }
}

let pdfjsLoadPromise = null;

/** Sequence counter for client-side placeholder message ids (unique per session). */
let clientSeq = 0;

/**
 * Load a classic script once.
 *
 * @param {string} url The script URL.
 * @returns {Promise<void>} resolves once the script has loaded.
 */
const loadScript = (url) => new Promise((resolve, reject) => {
    const script = document.createElement('script');
    const define = window.define;
    script.src = url;
    script.async = true;
    script.onload = () => {
        window.define = define;
        resolve();
    };
    script.onerror = () => {
        window.define = define;
        reject(new UploadError('library'));
    };
    window.define = undefined;
    document.head.appendChild(script);
});

/**
 * Load the bundled pdf.js build and configure its bundled worker.
 *
 * @returns {Promise<object>} the pdf.js global object
 */
const loadPdfJs = async() => {
    if (window.pdfjsLib) {
        return window.pdfjsLib;
    }

    if (!pdfjsLoadPromise) {
        const baseUrl = PDFJS_BASE_PATH;
        pdfjsLoadPromise = loadScript(`${baseUrl}/pdf.min.js`).then(() => {
            if (!window.pdfjsLib) {
                throw new UploadError('library');
            }
            window.pdfjsLib.GlobalWorkerOptions.workerSrc = `${baseUrl}/pdf.worker.min.js`;
            return window.pdfjsLib;
        });
    }

    return pdfjsLoadPromise;
};

/**
 * Resolve the localized message for an upload error.
 *
 * @param {UploadError} error The typed upload error.
 * @returns {Promise<string>} the localized message
 */
const uploadErrorMessage = (error) => getString(UPLOAD_ERROR_STRINGKEYS[error.kind], 'local_ai_task_guide', error.data);

/**
 * Convert a Blob into a `data:<mimetype>;base64,...` URI.
 *
 * @param {Blob} blob The blob to encode.
 * @returns {Promise<string>} the data URI
 */
const blobToDataUri = (blob) => new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onloadend = () => resolve(reader.result);
    reader.onerror = () => reject(reader.error);
    reader.readAsDataURL(blob);
});

/**
 * Downscale (max 1920px per side) and re-encode an image file as a JPEG blob — mirrors the
 * "lebende Referenz" `moo-bot.js::_compressImage`.
 *
 * @param {File} file The image file to compress.
 * @returns {Promise<Blob>} the compressed JPEG blob
 */
const compressImage = (file) => new Promise((resolve, reject) => {
    const img = new Image();
    const url = URL.createObjectURL(file);

    img.onload = () => {
        URL.revokeObjectURL(url);

        let width = img.naturalWidth;
        let height = img.naturalHeight;
        if (width > MAX_IMAGE_DIMENSION_PX || height > MAX_IMAGE_DIMENSION_PX) {
            if (width >= height) {
                height = Math.round(height * MAX_IMAGE_DIMENSION_PX / width);
                width = MAX_IMAGE_DIMENSION_PX;
            } else {
                width = Math.round(width * MAX_IMAGE_DIMENSION_PX / height);
                height = MAX_IMAGE_DIMENSION_PX;
            }
        }

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        canvas.getContext('2d').drawImage(img, 0, 0, width, height);
        canvas.toBlob((blob) => blob ? resolve(blob) : reject(new UploadError('processing')), 'image/jpeg', IMAGE_JPEG_QUALITY);
    };
    img.onerror = () => reject(new UploadError('processing'));
    img.src = url;
});

/**
 * Render the first page of a single-page PDF as a JPEG blob (max 1920px per side) via
 * bundled pdf.js. Mirrors the "lebende Referenz" `moo-bot.js::_pdfToJpeg`. Multi-page
 * PDFs are rejected outright.
 *
 * @param {File} file The PDF file to render.
 * @returns {Promise<Blob>} the rendered JPEG blob of the (single) page
 */
const pdfToJpeg = async(file) => {
    let pdfjsLib;
    try {
        pdfjsLib = await loadPdfJs();
    } catch (error) {
        throw new UploadError('library');
    }

    const arrayBuffer = await file.arrayBuffer();
    const pdf = await pdfjsLib.getDocument({data: arrayBuffer}).promise;
    if (pdf.numPages > 1) {
        throw new UploadError('multipage', pdf.numPages);
    }

    const page = await pdf.getPage(1);
    const baseViewport = page.getViewport({scale: 1.0});
    const scale = Math.min(MAX_IMAGE_DIMENSION_PX / baseViewport.width, MAX_IMAGE_DIMENSION_PX / baseViewport.height, 1.0);
    const viewport = page.getViewport({scale});

    const canvas = document.createElement('canvas');
    canvas.width = Math.round(viewport.width);
    canvas.height = Math.round(viewport.height);
    await page.render({canvasContext: canvas.getContext('2d'), viewport}).promise;

    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => blob ? resolve(blob) : reject(new UploadError('processing')), 'image/jpeg', IMAGE_JPEG_QUALITY);
    });
};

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
        const attachment = state.attachment.datauri ?? '';
        const attachmenttype = state.attachment.attachmenttype ?? '';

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
     * displayed counter and locks input/send once the limit is reached; the lockoverlay
     * component re-derives the control state from the same config change.
     *
     * @param {StateManager} stateManager The current state manager.
     */
    incrementUsage: function(stateManager) {
        const state = stateManager.state;
        stateManager.setReadOnly(false);
        state.config.dailyused = (state.config.dailyused ?? 0) + 1;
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
        const viewmode = VIEW_MODES.includes(mode) ? mode : 'window';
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
     * Validate and process an uploaded/pasted/dropped file into the pending attachment
     * state (compressed image or rendered single-page PDF as a data URI). Processing
     * failures surface as a localized notification; the attachment state stays untouched.
     *
     * @param {StateManager} stateManager The current state manager.
     * @param {File} file The selected file.
     */
    uploadAttachment: async function(stateManager, file) {
        const state = stateManager.state;
        try {
            const isImage = file.type.startsWith('image/');
            const isPdf = file.type === 'application/pdf';

            if (!isImage && !isPdf) {
                throw new UploadError('unsupportedtype');
            }
            if (isPdf && state.config.uploadmode !== UPLOADMODE_FILES) {
                throw new UploadError('pdfnotallowed');
            }

            const blob = isPdf ? await pdfToJpeg(file) : await compressImage(file);
            const datauri = await blobToDataUri(blob);

            stateManager.setReadOnly(false);
            state.attachment.datauri = datauri;
            state.attachment.attachmenttype = isPdf ? ATTACHMENTTYPE_PDF : ATTACHMENTTYPE_IMAGE;
            stateManager.setReadOnly(true);
        } catch (error) {
            const message = error instanceof UploadError
                ? await uploadErrorMessage(error)
                : await getString('aufgabenbot_upload_error_processing', 'local_ai_task_guide');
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
            const lockeduntil = status.lockeduntil ?? 0;
            if (status.locked === state.config.locked && lockeduntil === (state.config.lockeduntil ?? 0)) {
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
