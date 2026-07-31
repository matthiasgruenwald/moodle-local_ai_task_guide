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
 * Aufgabenbot: textbasierter Chat-Flow (Issue #3) inkl. Schueler-Uploads (Issue #5).
 *
 * Bewusst klein und ohne Reactive-State-Framework gehalten — V1 ist
 * textbasiert, ein Verlauf pro Schueler/Aktivitaet, kein geteilter Zustand mit
 * dem allgemeinen Kursbot-Block (PRD: "fachlich getrennt vom allgemeinen
 * Kursbot"). Issue #5
 * erweitert das Modul um einen optionalen Bild- bzw. PDF-als-Bild-Anhang pro
 * Nachricht — Validierung gegen den Upload-Modus erfolgt clientseitig (UX) und
 * serverseitig (defense in depth, siehe send_message::validate_attachment()).
 *
 * Bilder werden vor dem Versand komprimiert (max. 1920px, JPEG 0.85), PDFs werden
 * per mitgeliefertem pdf.js zu einem JPEG der ersten Seite gerendert; mehrseitige
 * PDFs werden abgelehnt. Beides spiegelt die "lebende Referenz"
 * `moo-bot.js::handleFileUpload/_pdfToJpeg/_compressImage`.
 *
 * Issue #102 etabliert die lokale Aufgabenchat-UI-Naht: Ankommende Nachrichten
 * werden ueber dieselbe Mustache-Projektion gerendert wie gespeicherte beim
 * Reload (local_ai_task_guide/aufgabenbot_message, dort die GPL-Provenance der
 * informierten Vorlage). Launcher, Header und Aufgabenprofil-Identitaet bleiben
 * lokal; das Modul hat keine Laufzeitabhaengigkeit auf den Kursbot-Block.
 *
 * @module     local_ai_task_guide/aufgabenbot
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {notifyFilterContentUpdated} from 'core_filters/events';
import {addNotification, exception as displayException} from 'core/notification';
import {get_string as getString} from 'core/str';
import Templates from 'core/templates';
import 'core/copy_to_clipboard';

/**
 * The single Aufgabenchat message projection (issue #102): arriving messages are
 * rendered through the same template the server uses for persisted messages on
 * reload, so both displays agree. See the template for its GPL provenance; this
 * module has no runtime dependency on the general Kursbot block.
 */
const MESSAGE_TEMPLATE = 'local_ai_task_guide/aufgabenbot_message';

const SELECTORS = {
    ROOT: '[data-region="aufgabenbot"]',
    LAUNCHER: '[data-action="aufgabenbot-toggle"]',
    PANEL: '[data-region="aufgabenbot-panel"]',
    CLOSE: '[data-action="aufgabenbot-close"]',
    CONTEXT_LENGTH: '[data-region="aufgabenbot-context-length"]',
    VIEW: '[data-action="aufgabenbot-view"]',
    FORM: '[data-region="aufgabenbot-form"]',
    INPUT: '[data-region="aufgabenbot-input"]',
    MESSAGES: '[data-region="aufgabenbot-messages"]',
    SEND: '[data-action="aufgabenbot-send"]',
    UPLOAD_BUTTON: '[data-action="aufgabenbot-upload"]',
    UPLOAD_INPUT: '[data-region="aufgabenbot-upload-input"]',
    ATTACHMENT_PREVIEW: '[data-region="aufgabenbot-attachment-preview"]',
    ATTACHMENT_THUMB: '[data-region="aufgabenbot-attachment-thumb"]',
    ATTACHMENT_LABEL: '[data-region="aufgabenbot-attachment-label"]',
    ATTACHMENT_REMOVE: '[data-action="aufgabenbot-attachment-remove"]',
    LOCK_OVERLAY: '[data-region="aufgabenbot-lock-overlay"]',
    USAGE_INFO: '[data-region="aufgabenbot-usage-info"]',
    LOADING: '[data-region="aufgabenbot-loading"]',
};

/**
 * Errorcode {@see send_message::execute()} throws while the Plenumsphase locks
 * the Aufgabenbot — distinguished from other failures so the widget can show
 * the lock overlay (issue #7) instead of a generic error notification.
 */
const LOCKED_ERRORCODE = 'aufgabenbot_error_locked';

/**
 * How often (ms) the widget polls local_ai_task_guide_get_plenumsphase_status
 * for lock/unlock changes started elsewhere (issue #19 UAT, Phase 6).
 */
const PLENUMSPHASE_POLL_INTERVAL_MS = 5000;

/** Upload-Modus values, mirroring {@see \local_ai_task_guide\aufgabenprofil}. */
const UPLOADMODE_OFF = 'off';
const UPLOADMODE_FILES = 'files';

/** Attachment type values, mirroring {@see \local_ai_task_guide\message}. */
const ATTACHMENTTYPE_IMAGE = 'image';
const ATTACHMENTTYPE_PDF = 'pdf';

/** Images and rendered PDF pages are downscaled to at most this many pixels per side. */
const MAX_IMAGE_DIMENSION_PX = 1920;

/** JPEG re-encoding quality used for both compressed images and rendered PDF pages. */
const IMAGE_JPEG_QUALITY = 0.85;

/** View modes intentionally scoped to this widget. */
const VIEW_MODES = ['window', 'openfull', 'dockright', 'dockleft'];
const VIEW_MODE_STORAGE_KEY = 'local_ai_task_guide_aufgabenbot_view_mode';
const VIEW_MODE_BODY_CLASSES = {
    window: 'local-ai-task-guide-aufgabenbot-window',
    openfull: 'local-ai-task-guide-aufgabenbot-openfull',
    dockright: 'local-ai-task-guide-aufgabenbot-dockright',
    dockleft: 'local-ai-task-guide-aufgabenbot-dockleft',
};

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

/** Maps attachment types to their localized display label string identifiers. */
const ATTACHMENT_LABEL_STRINGKEYS = {
    [ATTACHMENTTYPE_IMAGE]: 'aufgabenbot_attachment_label_image',
    [ATTACHMENTTYPE_PDF]: 'aufgabenbot_attachment_label_pdf',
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
 * "lebende Referenz" `moo-bot.js::_compressImage` (Issue #5 handoff).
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
 * bundled pdf.js. Mirrors the "lebende Referenz" `moo-bot.js::_pdfToJpeg`.
 * Multi-page PDFs are rejected outright.
 *
 * @param {File} file The PDF file to render.
 * @returns {Promise<Blob>} the rendered JPEG blob of the (single) page
 * @throws {UploadError} 'library' if pdf.js could not be loaded, 'multipage' if the PDF has
 *                       more than one page (with the page count as `{$a}`), or 'processing'
 *                       if the rendered canvas could not be encoded.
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
 * Send a message — optionally with an attachment — to the Aufgabenbot via the
 * local_ai_task_guide_send_message external function.
 *
 * @param {number} cmid The course module id of the activity.
 * @param {string} message The text message to send.
 * @param {string} [attachment] Optional attachment as a data URI, or '' for none.
 * @param {string} [attachmenttype] Optional attachment type ('image'/'pdf'), or '' for none.
 * @param {number} [contextlength] Maximum number of prior messages sent as context.
 * @returns {Promise<{studentmessage: object, botmessage: object}|null>} the stored exchange, or null on error
 */
export const sendMessage = async(cmid, message, attachment = '', attachmenttype = '', contextlength = 8) => {
    try {
        return await fetchMany([{
            methodname: 'local_ai_task_guide_send_message',
            args: {cmid, message, attachment, attachmenttype, contextlength},
        }])[0];
    } catch (error) {
        if (error?.errorcode === LOCKED_ERRORCODE) {
            // Plenumsphase started while the chat was open and the student tried
            // to send anyway — surface this as a lock signal, not a generic error
            // notification, so the caller can show the lock overlay instead.
            return {locked: true};
        }
        await displayException(error);
        return null;
    }
};

/**
 * Fetch the current Plenumsphase lock status via the
 * local_ai_task_guide_get_plenumsphase_status external function.
 *
 * @param {number} cmid The course module id of the activity.
 * @returns {Promise<{locked: boolean}|null>} the status, or null on error
 */
export const getPlenumsphaseStatus = async(cmid) => {
    try {
        return await fetchMany([{
            methodname: 'local_ai_task_guide_get_plenumsphase_status',
            args: {cmid},
        }])[0];
    } catch (error) {
        return null;
    }
};

/**
 * Build the message projection context for an arriving message — the same shape
 * the server exports for persisted messages, so both render identically through
 * {@see MESSAGE_TEMPLATE}. Bot messages already carry display HTML from PHP
 * (format_for_display); the template renders them unescaped and escapes student
 * input itself. filter_mathjaxloader_equation on the text container triggers
 * MathJax via notifyFilterContentUpdated after insertion.
 *
 * @param {Element} messagesEl The message list container.
 * @param {object} message The arriving message ({sender, message, attachment?} — bot replies carry their persisted shape).
 * @returns {object} The template context for the message projection.
 */
const messageTemplateContext = (messagesEl, message) => {
    const root = messagesEl.closest(SELECTORS.ROOT);
    const attachment = message.attachment ?? '';

    return {
        id: message.id ?? `${root?.dataset.cmid ?? 'chat'}-new-${messagesEl.children.length}`,
        sender: message.sender,
        message: message.message,
        attachment,
        hasattachment: attachment !== '',
        isstudent: message.sender === 'student',
        isbot: message.sender === 'bot',
        copytitle: root?.dataset.copyTitle ?? '',
    };
};

/**
 * Append an arriving message to the message list through the single message
 * projection (issue #102) — reload and live display use one template.
 *
 * @param {Element} messagesEl The message list container.
 * @param {object} message The arriving message ({sender, message, attachment?} — bot replies carry their persisted shape).
 */
const appendMessage = async(messagesEl, message) => {
    const {html, js} = await Templates.renderForPromise(MESSAGE_TEMPLATE, messageTemplateContext(messagesEl, message));
    const nodes = Templates.appendNodeContents(messagesEl, html, js);
    notifyFilterContentUpdated(nodes);
    messagesEl.scrollTop = messagesEl.scrollHeight;
};

/**
 * Append a transient loading indicator to the message list while the local
 * Aufgabenbot send request is in flight — mirrors block_ai_chat's loading
 * spinner message shown between the student prompt and the AI answer.
 *
 * @param {Element} messagesEl The message list container.
 */
const appendLoadingIndicator = (messagesEl) => {
    const li = document.createElement('li');
    li.className = 'aufgabenbot-message alert mb-2 alert-light aufgabenbot-message-bot';
    li.setAttribute('data-region', 'aufgabenbot-loading');
    li.innerHTML = '<div class="aufgabenbot-message-content">'
        + '<div class="spinner-border spinner-border-sm text-secondary" role="status"></div>'
        + '</div>';
    messagesEl.appendChild(li);
    messagesEl.scrollTop = messagesEl.scrollHeight;
};

/**
 * Remove the transient loading indicator from the message list.
 *
 * @param {Element} messagesEl The message list container.
 */
const removeLoadingIndicator = (messagesEl) => {
    messagesEl.querySelector(SELECTORS.LOADING)?.remove();
};

/**
 * Increment the daily usage counter by one and disable sending when the limit is reached.
 *
 * @param {Element} root The widget root element.
 */
// ponytail: async because getString (already imported) needs await; was hardcoded English.
const incrementUsageCounter = async(root) => {
    const usageEl = root.querySelector(SELECTORS.USAGE_INFO);
    if (!usageEl) {
        return;
    }

    const limit = parseInt(usageEl.dataset.limit, 10);
    const used = parseInt(usageEl.dataset.used, 10) + 1;
    usageEl.dataset.used = used;
    usageEl.textContent = await getString('aufgabenbot_usage_info', 'local_ai_task_guide', {used, limit});

    if (limit > 0 && used >= limit) {
        usageEl.classList.add('text-danger');
        usageEl.classList.remove('text-muted');
        const sendButton = root.querySelector(SELECTORS.SEND);
        const input = root.querySelector(SELECTORS.INPUT);
        if (sendButton) {
            sendButton.disabled = true;
        }
        if (input) {
            input.disabled = true;
        }
    }
};

/**
 * Show or hide the Plenumsphase lock overlay and (de)activate the chat controls.
 *
 * 1:1 aus moo-gpts `_showLockOverlay`/`_hideLockOverlay` uebernommen: das Overlay
 * verdeckt das gesamte Panel — inklusive bereits angezeigter Nachrichten dieser
 * Sitzung — statt nur die Eingabe zu deaktivieren ("kein Teil-Zugriff").
 *
 * @param {Element} root The widget root element.
 * @param {boolean} locked Whether the Plenumsphase currently locks the Aufgabenbot.
 */
const setLocked = (root, locked) => {
    const panel = root.querySelector(SELECTORS.PANEL);
    const overlay = root.querySelector(SELECTORS.LOCK_OVERLAY);
    const input = root.querySelector(SELECTORS.INPUT);
    const sendButton = root.querySelector(SELECTORS.SEND);
    const uploadButton = root.querySelector(SELECTORS.UPLOAD_BUTTON);

    if (panel) {
        panel.dataset.locked = locked ? '1' : '0';
    }
    if (overlay) {
        overlay.toggleAttribute('hidden', !locked);
    }
    [input, sendButton, uploadButton].forEach((control) => {
        if (control) {
            control.disabled = locked;
        }
    });
};

/**
 * Periodically poll for Plenumsphase lock/unlock changes started elsewhere — the
 * activity-page shortcut or the Aufgabenchatbot-Dashboard — so the widget reacts on its own
 * instead of only on the next send attempt or page reload (issue #19 UAT, Phase 6:
 * the lock overlay didn't appear until the student tried to send, and auto-unlock
 * never restored access without a manual reload).
 *
 * Both directions are applied in place via {@see setLocked} — neither needs a
 * page reload, so an open chat panel and its messages stay visible/usable.
 *
 * @param {Element} root The widget root element.
 * @param {number} cmid The course module id of the activity.
 * @param {boolean} initiallyLocked The server-rendered initial lock state.
 */
const watchPlenumsphaseStatus = (root, cmid, initiallyLocked) => {
    let locked = initiallyLocked;

    const intervalId = setInterval(async() => {
        // The Reactive lockoverlay component owns lock polling once it is ready
        // (Issue #122) — stop this legacy poll so the two don't double-poll or
        // fight over the overlay DOM. Until then it covers the pre-Reactive window.
        if (root.dataset.reactiveReady === '1') {
            clearInterval(intervalId);
            return;
        }

        const status = await getPlenumsphaseStatus(cmid);
        if (!status || status.locked === locked) {
            return;
        }

        locked = status.locked;
        setLocked(root, locked);
    }, PLENUMSPHASE_POLL_INTERVAL_MS);
};

/**
 * Toggle the visibility of the chat panel.
 *
 * @param {Element} root The widget root element.
 */
const togglePanel = (root) => {
    const launcher = root.querySelector(SELECTORS.LAUNCHER);
    const panel = root.querySelector(SELECTORS.PANEL);
    const isHidden = panel.hasAttribute('hidden');

    if (isHidden) {
        panel.removeAttribute('hidden');
        launcher.setAttribute('aria-expanded', 'true');
        document.body.classList.add('local-ai-task-guide-aufgabenbot-open');
        applyViewMode(root);
        const input = root.querySelector(SELECTORS.INPUT);
        if (input) {
            input.focus();
        }
    } else {
        panel.setAttribute('hidden', '');
        launcher.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('local-ai-task-guide-aufgabenbot-open');
        Object.values(VIEW_MODE_BODY_CLASSES).forEach((classname) => document.body.classList.remove(classname));
    }
};

/**
 * Apply the selected display mode using the same body-class pattern as block_ai_chat.
 *
 * @param {Element} root The widget root element.
 */
const applyViewMode = (root) => {
    Object.values(VIEW_MODE_BODY_CLASSES).forEach((classname) => document.body.classList.remove(classname));
    document.body.classList.add(VIEW_MODE_BODY_CLASSES[root.dataset.viewMode]);
    root.querySelectorAll(SELECTORS.VIEW).forEach((button) => {
        button.hidden = button.dataset.viewMode === root.dataset.viewMode
            && ['dockright', 'dockleft'].includes(root.dataset.viewMode);
    });
};

/**
 * Set the display mode.
 *
 * @param {Element} root The widget root element.
 * @param {string} mode One of the four supported view modes.
 */
const setViewMode = (root, mode) => {
    const selectedMode = VIEW_MODES.includes(mode) ? mode : 'window';
    root.dataset.viewMode = selectedMode;
    if (!root.querySelector(SELECTORS.PANEL).hasAttribute('hidden')) {
        applyViewMode(root);
    }
};

/**
 * Show the attachment-preview region with the given attachment's thumbnail and label.
 *
 * @param {Element} root The widget root element.
 * @param {string} dataUri The attachment data URI to preview.
 * @param {string} attachmenttype The attachment type ('image'/'pdf'), driving the display label.
 */
const showAttachmentPreview = async(root, dataUri, attachmenttype) => {
    const preview = root.querySelector(SELECTORS.ATTACHMENT_PREVIEW);
    const thumb = root.querySelector(SELECTORS.ATTACHMENT_THUMB);
    const label = root.querySelector(SELECTORS.ATTACHMENT_LABEL);
    if (!preview || !thumb || !label) {
        return;
    }

    thumb.src = dataUri;
    label.textContent = await getString(ATTACHMENT_LABEL_STRINGKEYS[attachmenttype], 'local_ai_task_guide');
    preview.removeAttribute('hidden');
};

/**
 * Hide the attachment-preview region and reset the upload input so the same file can be
 * re-selected.
 *
 * @param {Element} root The widget root element.
 */
const clearAttachmentPreview = (root) => {
    const preview = root.querySelector(SELECTORS.ATTACHMENT_PREVIEW);
    const thumb = root.querySelector(SELECTORS.ATTACHMENT_THUMB);
    const label = root.querySelector(SELECTORS.ATTACHMENT_LABEL);
    const uploadInput = root.querySelector(SELECTORS.UPLOAD_INPUT);

    preview?.setAttribute('hidden', '');
    if (thumb) {
        thumb.removeAttribute('src');
    }
    if (label) {
        label.textContent = '';
    }
    if (uploadInput) {
        uploadInput.value = '';
    }
};

/**
 * Wire up the upload affordances (button, clipboard paste, drag&drop) for a single widget.
 *
 * Validates each dropped/pasted/selected file against its MIME type and the active Upload-Modus
 * (Issue #5 acceptance criteria), processes it client-side (compress image / render single-page
 * PDF to image — see {@see compressImage}/{@see pdfToJpeg}) and stores the resulting data URI
 * as the widget's pending attachment, ready to be sent alongside the next text message.
 *
 * @param {Element} root The widget root element.
 * @param {string} uploadMode The active Aufgabenprofil's Upload-Modus ('off'/'images'/'files').
 * @returns {{getAttachment: function(): ({dataUri: string, attachmenttype: string}|null), reset: function(): void}}
 *          accessors the form submit handler uses to read and clear the pending attachment
 */
const initUpload = (root, uploadMode) => {
    const uploadButton = root.querySelector(SELECTORS.UPLOAD_BUTTON);
    const uploadInput = root.querySelector(SELECTORS.UPLOAD_INPUT);
    const attachmentRemove = root.querySelector(SELECTORS.ATTACHMENT_REMOVE);

    let pending = null;

    const reset = () => {
        pending = null;
        clearAttachmentPreview(root);
    };

    if (uploadMode === UPLOADMODE_OFF || !uploadButton || !uploadInput) {
        return {getAttachment: () => null, reset};
    }

    const processFile = async(file) => {
        // Send/upload loop is owned by the Reactive widget once it initialised (#121).
        if (root.dataset.reactiveInitialised === '1') {
            return;
        }
        try {
            const isImage = file.type.startsWith('image/');
            const isPdf = file.type === 'application/pdf';

            if (!isImage && !isPdf) {
                throw new UploadError('unsupportedtype');
            }
            if (isPdf && uploadMode !== UPLOADMODE_FILES) {
                throw new UploadError('pdfnotallowed');
            }

            const blob = isPdf ? await pdfToJpeg(file) : await compressImage(file);
            const dataUri = await blobToDataUri(blob);
            const attachmenttype = isPdf ? ATTACHMENTTYPE_PDF : ATTACHMENTTYPE_IMAGE;

            pending = {dataUri, attachmenttype};
            await showAttachmentPreview(root, dataUri, attachmenttype);
        } catch (error) {
            const message = error instanceof UploadError
                ? await uploadErrorMessage(error)
                : await getString('aufgabenbot_upload_error_processing', 'local_ai_task_guide');
            addNotification({message, type: 'error'});
        } finally {
            uploadInput.value = '';
        }
    };

    uploadButton.addEventListener('click', () => {
        if (root.dataset.reactiveInitialised === '1') {
            return;
        }
        uploadInput.click();
    });
    uploadInput.addEventListener('change', () => {
        const file = uploadInput.files[0];
        if (file) {
            processFile(file);
        }
    });
    attachmentRemove?.addEventListener('click', () => {
        if (root.dataset.reactiveInitialised === '1') {
            return;
        }
        reset();
    });

    root.addEventListener('dragover', (event) => {
        event.preventDefault();
    });
    root.addEventListener('drop', (event) => {
        event.preventDefault();
        const file = event.dataTransfer?.files?.[0];
        if (file) {
            processFile(file);
        }
    });
    root.addEventListener('paste', (event) => {
        const items = event.clipboardData?.items;
        if (!items) {
            return;
        }
        for (const item of items) {
            if (item.kind === 'file') {
                const file = item.getAsFile();
                if (file) {
                    event.preventDefault();
                    processFile(file);
                    break;
                }
            }
        }
    });

    return {
        getAttachment: () => pending,
        reset,
    };
};

/**
 * Wire up a single Aufgabenbot widget instance.
 *
 * @param {Element} root The widget root element (data-region="aufgabenbot").
 */
const initWidget = (root) => {
    const cmid = parseInt(root.dataset.cmid, 10);
    const launcher = root.querySelector(SELECTORS.LAUNCHER);
    const closeButton = root.querySelector(SELECTORS.CLOSE);
    const contextLengthInput = root.querySelector(SELECTORS.CONTEXT_LENGTH);
    const viewButtons = root.querySelectorAll(SELECTORS.VIEW);
    const form = root.querySelector(SELECTORS.FORM);
    const input = root.querySelector(SELECTORS.INPUT);
    const messagesEl = root.querySelector(SELECTORS.MESSAGES);
    const sendButton = root.querySelector(SELECTORS.SEND);
    const uploadButton = root.querySelector(SELECTORS.UPLOAD_BUTTON);

    const upload = initUpload(root, root.dataset.uploadmode || UPLOADMODE_OFF);

    // Plenumsphase (issue #7): server-rendered initial state covers the common
    // case (page load/reload while locked) without any extra request.
    const initiallyLocked = root.querySelector(SELECTORS.PANEL)?.dataset.locked === '1';
    if (initiallyLocked) {
        setLocked(root, true);
    }
    watchPlenumsphaseStatus(root, cmid, initiallyLocked);

    // Daily limit (issue #96): disable send on page load if already at limit.
    const usageEl = root.querySelector(SELECTORS.USAGE_INFO);
    if (usageEl) {
        const limit = parseInt(usageEl.dataset.limit, 10);
        const used = parseInt(usageEl.dataset.used, 10);
        if (limit > 0 && used >= limit) {
            usageEl.classList.add('text-danger');
            usageEl.classList.remove('text-muted');
            if (sendButton) {
                sendButton.disabled = true;
            }
            if (input) {
                input.disabled = true;
            }
        }
    }

    launcher.addEventListener('click', () => togglePanel(root));
    closeButton.addEventListener('click', () => togglePanel(root));
    viewButtons.forEach((button) => {
        button.addEventListener('click', () => {
            // View-Modus-Auswahl ist reaktiv, sobald das Widget bereit ist (#123).
            if (root.dataset.reactiveReady === '1') {
                return;
            }
            setViewMode(root, button.dataset.viewMode);
        });
    });
    window.localStorage.removeItem(VIEW_MODE_STORAGE_KEY);
    setViewMode(root, 'window');

    input.addEventListener('keydown', (event) => {
        // Enter/auto-resize are owned by the Reactive widget once it initialised (#121).
        if (root.dataset.reactiveInitialised === '1') {
            return;
        }
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            form.requestSubmit();
        }
    });

    input.addEventListener('input', () => {
        if (root.dataset.reactiveInitialised === '1') {
            return;
        }
        input.style.height = 'auto';
        const computedStyles = window.getComputedStyle(input);
        const lineHeight = parseFloat(computedStyles.lineHeight);
        const paddingTop = parseFloat(computedStyles.paddingTop);
        const paddingBottom = parseFloat(computedStyles.paddingBottom);
        const borderTop = parseFloat(computedStyles.borderTopWidth);
        const borderBottom = parseFloat(computedStyles.borderBottomWidth);
        const maxHeight = (lineHeight * 4) + paddingTop + paddingBottom + borderTop + borderBottom;
        input.style.height = Math.min(input.scrollHeight + borderTop + borderBottom, maxHeight) + 'px';
    });

    form.addEventListener('submit', async(event) => {
        event.preventDefault();

        // The send loop is owned by the Reactive widget once it initialised (#121).
        if (root.dataset.reactiveInitialised === '1') {
            return;
        }

        const message = input.value.trim();
        const attachment = upload.getAttachment();
        if (message === '' && !attachment) {
            return;
        }

        input.value = '';
        input.dispatchEvent(new Event('input'));
        input.disabled = true;
        sendButton.disabled = true;
        if (uploadButton) {
            uploadButton.disabled = true;
        }

        await appendMessage(messagesEl, {sender: 'student', message, attachment: attachment?.dataUri ?? ''});
        appendLoadingIndicator(messagesEl);
        upload.reset();

        const contextlength = Number.parseInt(contextLengthInput?.value, 10) || 8;
        const result = await sendMessage(
            cmid,
            message,
            attachment?.dataUri ?? '',
            attachment?.attachmenttype ?? '',
            contextlength
        );
        removeLoadingIndicator(messagesEl);

        if (result && result.locked) {
            // The Plenumsphase started while the chat was open — conceal it now,
            // reactively, exactly as the overlay would have on a fresh page load.
            setLocked(root, true);
            return;
        }

        if (result && result.botmessage) {
            await appendMessage(messagesEl, result.botmessage);
            await incrementUsageCounter(root);
        } else {
            const errorText = await getString('aufgabenbot_error_generic', 'local_ai_task_guide');
            await appendMessage(messagesEl, {sender: 'bot', message: errorText});
        }

        // Re-enable controls only if the usage counter hasn't hit the limit.
        const usageEl = root.querySelector(SELECTORS.USAGE_INFO);
        const atLimit = usageEl
            && parseInt(usageEl.dataset.limit, 10) > 0
            && parseInt(usageEl.dataset.used, 10) >= parseInt(usageEl.dataset.limit, 10);
        if (!atLimit) {
            input.disabled = false;
            sendButton.disabled = false;
            if (uploadButton) {
                uploadButton.disabled = false;
            }
            input.focus();
        }
    });
};

/**
 * Initialise all Aufgabenbot widgets currently present on the page.
 */
export const init = () => {
    document.querySelectorAll(SELECTORS.ROOT).forEach((root) => {
        if (root.dataset.aufgabenbotInitialised === '1') {
            return;
        }
        root.dataset.aufgabenbotInitialised = '1';
        document.body.classList.add('local-ai-task-guide-aufgabenbot-active');
        initWidget(root);
    });
};
