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
 * Chat component: owns the send/upload interaction of the Aufgabenchat
 * (Issue #121). User actions dispatch mutations; the message projection
 * (Issue #146, components/message) renders the resulting state changes. The
 * send guard reads the reactive sending state alone — there is no parallel
 * send flag outside the state (Issue #146).
 *
 * @module     local_ai_task_guide/components/chat
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';
import {get_string as getString} from 'core/str';
import {ATTACHMENT_TYPES, SELECTORS} from 'local_ai_task_guide/constants';

/** Maps attachment types to their localized display label string identifiers. */
const ATTACHMENT_LABEL_STRINGKEYS = {
    [ATTACHMENT_TYPES.IMAGE]: 'aufgabenbot_attachment_label_image',
    [ATTACHMENT_TYPES.PDF]: 'aufgabenbot_attachment_label_pdf',
};

export default class extends BaseComponent {

    create() {
        this.name = 'aufgabenbot_chat';
        this.selectors = SELECTORS;
    }

    getWatchers() {
        return [
            {watch: 'sending:updated', handler: this._restoreInputOnFailure},
            {watch: 'attachment:updated', handler: this._updateAttachment},
        ];
    }

    stateReady() {
        this._wireInteraction();
    }

    /**
     * Wire the send/upload interaction: form submit, Enter/Shift+Enter, textarea
     * auto-resize and the upload affordances (button, file input, remove, paste, drop).
     */
    _wireInteraction() {
        const form = this.getElement(this.selectors.FORM);
        const input = this.getElement(this.selectors.INPUT);
        this.addEventListener(form, 'submit', this._submitForm);
        this.addEventListener(input, 'keydown', this._inputKeydown);
        this.addEventListener(input, 'input', this._autoResize);

        const uploadButton = this.getElement(this.selectors.UPLOAD_BUTTON);
        const uploadInput = this.getElement(this.selectors.UPLOAD_INPUT);
        if (uploadButton && uploadInput) {
            this.addEventListener(uploadButton, 'click', () => uploadInput.click());
            this.addEventListener(uploadInput, 'change', () => {
                const file = uploadInput.files[0];
                if (file) {
                    this.reactive.dispatch('uploadAttachment', file);
                }
            });
        }

        const attachmentRemove = this.getElement(this.selectors.ATTACHMENT_REMOVE);
        if (attachmentRemove) {
            this.addEventListener(attachmentRemove, 'click', () => this.reactive.dispatch('clearAttachment'));
        }

        // Context-length setting (Issue #123): only rendered for manageprofile users
        // (template gating); the sendMessage mutation reads config.contextlength.
        // The input's initial value comes from the start-state webservice's
        // context-length default (Issue #151), not from server-rendered markup.
        const contextLengthInput = this.getElement(this.selectors.CONTEXT_LENGTH);
        if (contextLengthInput) {
            contextLengthInput.value = this.reactive.state.config.contextlength;
            this.addEventListener(contextLengthInput, 'change', () => {
                this.reactive.dispatch('setContextLength', contextLengthInput.value);
            });
        }

        this.addEventListener(this.element, 'dragover', (event) => event.preventDefault());
        this.addEventListener(this.element, 'drop', (event) => {
            event.preventDefault();
            const file = event.dataTransfer?.files?.[0];
            if (file) {
                this.reactive.dispatch('uploadAttachment', file);
            }
        });
        this.addEventListener(this.element, 'paste', (event) => {
            const items = event.clipboardData?.items;
            if (!items) {
                return;
            }
            for (const item of items) {
                if (item.kind === 'file') {
                    const file = item.getAsFile();
                    if (file) {
                        event.preventDefault();
                        this.reactive.dispatch('uploadAttachment', file);
                        break;
                    }
                }
            }
        });
    }

    /**
     * Submit handler: send the trimmed input (plus any pending attachment) through the
     * sendMessage mutation. Enter without Shift reaches this via requestSubmit; an empty
     * input without attachment is ignored. The send guard reads the reactive sending
     * state alone (Issue #146) — a dispatch runs the mutation's first phase
     * synchronously, so sending.active is true before the next event is handled.
     *
     * @param {Event} event The submit event.
     */
    _submitForm(event) {
        event.preventDefault();
        if (this.reactive.state.sending.active) {
            return;
        }
        const input = this.getElement(this.selectors.INPUT);
        const message = input.value.trim();
        const attachment = this.reactive.state.attachment;
        if (message === '' && attachment.datauri === '') {
            return;
        }
        input.value = '';
        input.dispatchEvent(new Event('input'));
        this.reactive.dispatch('sendMessage', message);
    }

    /**
     * Enter sends, Shift+Enter inserts a newline.
     *
     * @param {KeyboardEvent} event The keydown event.
     */
    _inputKeydown(event) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            if (this.reactive.state.sending.active) {
                return;
            }
            this.getElement(this.selectors.FORM).requestSubmit();
        }
    }

    /**
     * Grow the textarea with its content, capped at four lines (then it scrolls).
     */
    _autoResize() {
        const input = this.getElement(this.selectors.INPUT);
        input.style.height = 'auto';
        const computedStyles = window.getComputedStyle(input);
        const lineHeight = parseFloat(computedStyles.lineHeight);
        const paddingTop = parseFloat(computedStyles.paddingTop);
        const paddingBottom = parseFloat(computedStyles.paddingBottom);
        const borderTop = parseFloat(computedStyles.borderTopWidth);
        const borderBottom = parseFloat(computedStyles.borderBottomWidth);
        const maxHeight = (lineHeight * 4) + paddingTop + paddingBottom + borderTop + borderBottom;
        input.style.height = Math.min(input.scrollHeight + borderTop + borderBottom, maxHeight) + 'px';
    }

    /**
     * Restores the input text when a send failed (sending.lastMessage still
     * set) — the message projection owns the loading indicator now (Issue
     * #146); the send guard reads the reactive state, so no local flag is
     * reset here.
     *
     * @param {object} args The watcher arguments.
     * @param {object} args.element The sending state ({active, lastMessage}).
     */
    _restoreInputOnFailure({element}) {
        if (element.active) {
            return;
        }
        if (element.lastMessage !== '') {
            const input = this.getElement(this.selectors.INPUT);
            if (input.value === '') {
                input.value = element.lastMessage;
                input.dispatchEvent(new Event('input'));
            }
        }
    }

    /**
     * Render or hide the attachment preview from the pending attachment state.
     *
     * @param {object} args The watcher arguments.
     * @param {object} args.element The attachment state ({datauri, attachmenttype}).
     */
    async _updateAttachment({element}) {
        const preview = this.getElement(this.selectors.ATTACHMENT_PREVIEW);
        if (!preview) {
            return;
        }
        const thumb = this.getElement(this.selectors.ATTACHMENT_THUMB);
        const label = this.getElement(this.selectors.ATTACHMENT_LABEL);
        if (element.datauri !== '') {
            thumb.src = element.datauri;
            label.textContent = await getString(ATTACHMENT_LABEL_STRINGKEYS[element.attachmenttype], 'local_ai_task_guide');
            preview.removeAttribute('hidden');
        } else {
            preview.setAttribute('hidden', '');
            thumb.removeAttribute('src');
            label.textContent = '';
            const uploadInput = this.getElement(this.selectors.UPLOAD_INPUT);
            if (uploadInput) {
                uploadInput.value = '';
            }
        }
    }
}
