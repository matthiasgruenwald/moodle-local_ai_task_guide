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
 * Chat component: renders the message list from reactive state and owns the
 * send/upload interaction (Issue #121). User actions dispatch mutations; the
 * resulting state changes are turned into DOM updates by the watchers here.
 *
 * @module     local_ai_task_guide/components/chat
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';
import {get_string as getString} from 'core/str';
import {renderMessage} from 'local_ai_task_guide/components/message';

/** Maps attachment types to their localized display label string identifiers. */
const ATTACHMENT_LABEL_STRINGKEYS = {
    image: 'aufgabenbot_attachment_label_image',
    pdf: 'aufgabenbot_attachment_label_pdf',
};

export default class extends BaseComponent {

    create(descriptor) {
        this.name = 'aufgabenbot_chat';
        this.selectors = {
            PANEL: '[data-region="aufgabenbot-panel"]',
            MESSAGES: '[data-region="aufgabenbot-messages"]',
            LOADING: '[data-region="aufgabenbot-loading"]',
            FORM: '[data-region="aufgabenbot-form"]',
            INPUT: '[data-region="aufgabenbot-input"]',
            SEND: '[data-action="aufgabenbot-send"]',
            CONTEXT_LENGTH: '[data-region="aufgabenbot-context-length"]',
            UPLOAD_BUTTON: '[data-action="aufgabenbot-upload"]',
            UPLOAD_INPUT: '[data-region="aufgabenbot-upload-input"]',
            ATTACHMENT_PREVIEW: '[data-region="aufgabenbot-attachment-preview"]',
            ATTACHMENT_THUMB: '[data-region="aufgabenbot-attachment-thumb"]',
            ATTACHMENT_LABEL: '[data-region="aufgabenbot-attachment-label"]',
            ATTACHMENT_REMOVE: '[data-action="aufgabenbot-attachment-remove"]',
            LOCK_OVERLAY: '[data-region="aufgabenbot-lock-overlay"]',
            USAGE_INFO: '[data-region="aufgabenbot-usage-info"]',
        };
        this.copytitle = descriptor.element.closest('[data-region="aufgabenbot"]')?.dataset.copyTitle ?? '';
    }

    getWatchers() {
        return [
            {watch: 'messages:created', handler: this._addMessage},
            {watch: 'sending:updated', handler: this._updateSending},
            {watch: 'attachment:updated', handler: this._updateAttachment},
            {watch: 'config:updated', handler: this._updateConfig},
        ];
    }

    async stateReady() {
        const messages = this.reactive.state.messages;
        const container = this.getElement(this.selectors.MESSAGES);
        container.innerHTML = '';
        for (const message of messages.values()) {
            await renderMessage(container, message, this.copytitle);
        }
        this._scrollToBottom();
        this._wireInteraction();
        this._refreshControls();
        // Signal the Playwright helpers (and any other observer) that the Reactive
        // send/upload loop is wired and ready — the legacy module is gated from now on.
        this.element.dataset.reactiveReady = '1';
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
     * input without attachment is ignored.
     *
     * @param {Event} event The submit event.
     */
    _submitForm(event) {
        event.preventDefault();
        const input = this.getElement(this.selectors.INPUT);
        const message = input.value.trim();
        const attachment = this.reactive.state.attachment;
        if (message === '' && attachment.datauri === '') {
            return;
        }
        const contextLengthInput = this.getElement(this.selectors.CONTEXT_LENGTH);
        const contextlength = Number.parseInt(contextLengthInput?.value, 10)
            || this.reactive.state.config.contextlength
            || 8;
        input.value = '';
        input.dispatchEvent(new Event('input'));
        this.reactive.dispatch('sendMessage', message, contextlength);
    }

    /**
     * Enter sends, Shift+Enter inserts a newline.
     *
     * @param {KeyboardEvent} event The keydown event.
     */
    _inputKeydown(event) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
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

    async _addMessage({element}) {
        const container = this.getElement(this.selectors.MESSAGES);
        const loading = container.querySelector(this.selectors.LOADING);
        await renderMessage(container, element, this.copytitle, loading);
        this._scrollToBottom();
    }

    /**
     * Show or remove the transient loading indicator at the bottom of the message list.
     *
     * @param {object} args The watcher arguments.
     * @param {object} args.element The sending state ({active}).
     */
    _updateSending({element}) {
        const container = this.getElement(this.selectors.MESSAGES);
        const existing = container.querySelector(this.selectors.LOADING);
        if (element.active) {
            if (!existing) {
                const li = document.createElement('li');
                li.className = 'aufgabenbot-message aufgabenbot-message-bot';
                li.setAttribute('data-region', 'aufgabenbot-loading');
                li.innerHTML = '<div class="aufgabenbot-message-content">'
                    + '<span class="aufgabenbot-message-icon" aria-hidden="true">✦</span>'
                    + '<div class="aufgabenbot-message-body">'
                    + '<div class="spinner-border spinner-border-sm text-secondary" role="status"></div>'
                    + '</div></div>';
                container.appendChild(li);
            }
        } else {
            existing?.remove();
        }
        this._scrollToBottom();
        this._refreshControls();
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

    /**
     * Reflect config changes: daily-usage counter, Plenumsphase lock overlay and the
     * enabled/disabled state of the chat controls.
     *
     * @param {object} args The watcher arguments.
     * @param {object} args.element The config state.
     */
    async _updateConfig({element}) {
        const usageEl = this.getElement(this.selectors.USAGE_INFO);
        if (usageEl) {
            const used = element.dailyused;
            const limit = element.dailylimit;
            const atLimit = limit > 0 && used >= limit;
            usageEl.dataset.used = used;
            usageEl.textContent = await getString('aufgabenbot_usage_info', 'local_ai_task_guide', {used, limit});
            usageEl.classList.toggle('text-danger', atLimit);
            usageEl.classList.toggle('text-muted', !atLimit);
        }

        const overlay = this.getElement(this.selectors.LOCK_OVERLAY);
        if (overlay) {
            overlay.toggleAttribute('hidden', !element.locked);
        }
        const panel = this.getElement(this.selectors.PANEL);
        if (panel) {
            panel.dataset.locked = element.locked ? '1' : '0';
        }

        this._refreshControls();
    }

    /**
     * Enable/disable the chat controls based on lock, daily limit and in-flight send.
     */
    _refreshControls() {
        const config = this.reactive.state.config;
        const sending = this.reactive.state.sending;
        const atLimit = config.dailylimit > 0 && config.dailyused >= config.dailylimit;
        const disabled = config.locked || atLimit || sending.active;
        [this.selectors.INPUT, this.selectors.SEND, this.selectors.UPLOAD_BUTTON].forEach((selector) => {
            const control = this.getElement(selector);
            if (control) {
                control.disabled = disabled;
            }
        });
    }

    _scrollToBottom() {
        const container = this.getElement(this.selectors.MESSAGES);
        container.scrollTop = container.scrollHeight;
    }
}
