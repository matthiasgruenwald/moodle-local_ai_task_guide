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
 * Chat component: owns the form, keyboard and auto-resize interaction of the
 * Aufgabenchat (Issue #121). Since Issue #166 the attachment affordances
 * (upload button/file input, remove, paste/drop, preview) live in the
 * attachment component and the context-length setting in the context-length
 * component. User actions dispatch mutations; the message projection
 * (Issue #146, components/message) renders the resulting state changes. The
 * send guard reads the reactive sending state alone — there is no parallel
 * send flag outside the state (Issue #146).
 *
 * @module     local_ai_task_guide/components/chat
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';
import {SELECTORS} from 'local_ai_task_guide/constants';

export default class extends BaseComponent {

    create() {
        this.name = 'aufgabenbot_chat';
        this.selectors = SELECTORS;
    }

    getWatchers() {
        return [
            {watch: 'sending:updated', handler: this._restoreInputOnFailure},
        ];
    }

    stateReady() {
        this._wireInteraction();
    }

    /**
     * Wire the input interaction: form submit, Enter/Shift+Enter and textarea
     * auto-resize.
     */
    _wireInteraction() {
        const form = this.getElement(this.selectors.FORM);
        const input = this.getElement(this.selectors.INPUT);
        this.addEventListener(form, 'submit', this._submitForm);
        this.addEventListener(input, 'keydown', this._inputKeydown);
        this.addEventListener(input, 'input', this._autoResize);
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
}
