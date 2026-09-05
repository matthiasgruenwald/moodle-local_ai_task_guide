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
 * Upload pipeline of the Aufgabenchat widget: script loading (bundled pdf.js),
 * PDF-to-JPEG rendering, image compression, data-URI conversion, the typed
 * upload error and its localized error display. The uploadAttachment mutation
 * consumes this module; all behaviour is ported 1:1 from the legacy
 * local_ai_task_guide/aufgabenbot module so the "lebende Referenz" moo-bot.js
 * algorithms stay identical (Issue #145). Since Issue #166 the module exports
 * only the pipeline entry point processUploadFile — the typed error and the
 * localized message stay module-internal.
 *
 * @module     local_ai_task_guide/upload
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {addNotification} from 'core/notification';
import config from 'core/config';
import {get_string as getString} from 'core/str';
import {ATTACHMENT_TYPES, UPLOAD_MODES} from 'local_ai_task_guide/constants';

/** Images and rendered PDF pages are downscaled to at most this many pixels per side. */
const MAX_IMAGE_DIMENSION_PX = 1920;

/** JPEG re-encoding quality used for both compressed images and rendered PDF pages. */
const IMAGE_JPEG_QUALITY = 0.85;

/**
 * PDF.js is shipped with the plugin so PDF uploads work without external CDN access.
 * Derived from the Moodle root at runtime so the path also resolves on instances
 * installed into a subdirectory.
 */
const PDFJS_BASE_PATH = `${config.wwwroot}/local/ai_task_guide/thirdparty/pdfjs`;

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

/**
 * Import an ES module and resolve with its namespace object. A plain dynamic
 * `import()` on a runtime URL cannot be used here: Moodle's Grunt/Babel build
 * rewrites it into an AMD `require()` call keyed off the global AMD definition
 * function, which is exactly the global-mutation hazard this module must not
 * reintroduce. Injecting a `<script type="module">` whose body performs the
 * import and hands the result back through a one-off callback avoids the
 * rewrite while still patching no global state.
 *
 * @param {string} url The module URL.
 * @returns {Promise<object>} the imported module's namespace object
 */
const importModule = (url) => new Promise((resolve, reject) => {
    const callbackName = `pdfjsModuleLoad_${Date.now()}_${Math.floor(Math.random() * 1e9)}`;
    window[callbackName] = (moduleNamespace) => {
        delete window[callbackName];
        resolve(moduleNamespace);
    };
    const script = document.createElement('script');
    script.type = 'module';
    script.textContent = `import * as m from '${url}'; window.${callbackName}(m);`;
    script.onerror = () => {
        delete window[callbackName];
        reject(new UploadError('library'));
    };
    document.head.appendChild(script);
});

/**
 * Load the bundled pdf.js build and configure its bundled worker.
 *
 * @returns {Promise<object>} the pdf.js module namespace
 */
const loadPdfJs = async() => {
    if (!pdfjsLoadPromise) {
        pdfjsLoadPromise = importModule(`${PDFJS_BASE_PATH}/pdf.min.mjs`)
            .then((pdfjsLib) => {
                pdfjsLib.GlobalWorkerOptions.workerSrc = `${PDFJS_BASE_PATH}/pdf.worker.min.mjs`;
                return pdfjsLib;
            })
            .catch((error) => {
                pdfjsLoadPromise = null;
                throw error instanceof UploadError ? error : new UploadError('library');
            });
    }

    return pdfjsLoadPromise;
};

/**
 * Resolve the localized message for an upload error: the typed message for a
 * {@see UploadError}, the generic processing message for any other failure.
 *
 * @param {Error} error The error thrown while validating/processing the upload.
 * @returns {Promise<string>} the localized message
 */
const uploadErrorMessage = (error) => {
    if (error instanceof UploadError) {
        return getString(UPLOAD_ERROR_STRINGKEYS[error.kind], 'local_ai_task_guide', error.data);
    }
    return getString('aufgabenbot_upload_error_processing', 'local_ai_task_guide');
};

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
    const pdfjsLib = await loadPdfJs();

    const arrayBuffer = await file.arrayBuffer();
    // Eval-based code generation stays off (defense in depth) regardless of pdf.js version.
    const pdf = await pdfjsLib.getDocument({data: arrayBuffer, isEvalSupported: false}).promise;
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
 * Validate and process an uploaded/pasted/dropped file into the pending
 * attachment payload: images are compressed, single-page PDFs are rendered to
 * JPEG (PDFs require the `files` upload mode), both end up as a data URI plus
 * the attachment type. Failures (typed {@see UploadError} or raw processing
 * error) surface as a localized notification right here — the callers receive
 * null and keep their hands off error display (Issue #152).
 *
 * @param {File} file The selected file.
 * @param {string} uploadmode The active Upload-Modus of the Aufgabenprofil.
 * @returns {Promise<{datauri: string, attachmenttype: string}|null>} the pending
 *      attachment payload or null on a displayed failure
 */
export const processUploadFile = async(file, uploadmode) => {
    try {
        const isImage = file.type.startsWith('image/');
        const isPdf = file.type === 'application/pdf';

        if (!isImage && !isPdf) {
            throw new UploadError('unsupportedtype');
        }
        if (isPdf && uploadmode !== UPLOAD_MODES.FILES) {
            throw new UploadError('pdfnotallowed');
        }

        const blob = isPdf ? await pdfToJpeg(file) : await compressImage(file);
        return {
            datauri: await blobToDataUri(blob),
            attachmenttype: isPdf ? ATTACHMENT_TYPES.PDF : ATTACHMENT_TYPES.IMAGE,
        };
    } catch (error) {
        const message = await uploadErrorMessage(error);
        addNotification({message, type: 'error'});
        return null;
    }
};
