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
 * Messages component (Issue #146): the reactive message projection of the
 * Aufgabenchat, replacing the former plain projection function. It owns the
 * live projection (messages:created watcher), the reload projection (initial
 * render in stateReady) and the state-driven transient loading message
 * (sending:updated watcher) — the loading message renders through the shared
 * message template and is removed via watcher, so the message markup has
 * exactly one owner. Loads core/copy_to_clipboard so the copy buttons of all
 * rendered messages work (Issue #139).
 *
 * @module     local_ai_task_guide/components/message
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import 'core/copy_to_clipboard';
import {BaseComponent} from 'core/reactive';
import Templates from 'core/templates';
import {notifyFilterContentUpdated} from 'core_filters/events';
import {SELECTORS, SENDERS} from 'local_ai_task_guide/constants';

const MESSAGE_TEMPLATE = 'local_ai_task_guide/aufgabenbot_message';

export default class extends BaseComponent {

    create(descriptor) {
        this.name = 'aufgabenbot_messages';
        this.selectors = SELECTORS;
        this.copytitle = descriptor.element.closest(SELECTORS.ROOT)?.dataset.copyTitle ?? '';
    }

    getWatchers() {
        return [
            {watch: 'messages:created', handler: this._addMessage},
            {watch: 'sending:updated', handler: this._updateLoadingMessage},
        ];
    }

    /**
     * Reload projection: render the persisted messages of the initial state
     * through the shared projection (replacing the widget template's
     * server-side render so reload and live display agree), then mark the
     * widget ready — this component is registered last, so the other
     * components are already initialised.
     */
    async stateReady() {
        const container = this.getElement(this.selectors.MESSAGES);
        container.innerHTML = '';
        for (const message of this.reactive.state.messages.values()) {
            await this._appendMessage(container, this._messageContext(message, container));
        }
        this._scrollToBottom();
        this.element.dataset.reactiveReady = '1';
    }

    /**
     * Live projection: append an arriving message, keeping a visible transient
     * loading message at the bottom of the list.
     *
     * @param {object} args The watcher arguments.
     * @param {object} args.element The created message state.
     */
    async _addMessage({element}) {
        const container = this.getElement(this.selectors.MESSAGES);
        const loading = container.querySelector(this.selectors.LOADING);
        await this._appendMessage(container, this._messageContext(element, container), loading);
        this._scrollToBottom();
    }

    /**
     * Show or remove the transient loading message — a state-driven temporary
     * message rendered through the message template while sending is active
     * and removed by this watcher once the send ends.
     *
     * @param {object} args The watcher arguments.
     * @param {object} args.element The sending state ({active, lastMessage}).
     */
    async _updateLoadingMessage({element}) {
        const container = this.getElement(this.selectors.MESSAGES);
        const existing = container.querySelector(this.selectors.LOADING);
        if (!element.active) {
            existing?.remove();
            this._scrollToBottom();
            return;
        }
        if (existing) {
            return;
        }
        const {html, js} = await Templates.renderForPromise(MESSAGE_TEMPLATE, {loading: true, isbot: true});
        // The render is asynchronous; a fast send completion must not leave a
        // stale loading message behind.
        if (!this.reactive.state.sending.active) {
            return;
        }
        const nodes = Templates.appendNodeContents(container, html, js);
        notifyFilterContentUpdated(nodes);
        this._scrollToBottom();
    }

    /**
     * Build the shared projection context for a message of the reactive state.
     *
     * @param {object} message The message state ({id, sender, message, attachment, orphanednote}).
     * @param {Element} container The message list element (placeholder-id fallback).
     * @returns {object} The template context.
     */
    _messageContext(message, container) {
        const attachment = message.attachment ?? '';
        return {
            id: message.id ?? `${Date.now()}-${container.children.length}`,
            sender: message.sender,
            message: message.message,
            attachment,
            hasattachment: attachment !== '',
            // The orphaned note (Issue #169) only ever arrives with the reload
            // projection (start-state messages); optimistic live messages and
            // live bot replies carry no such field, so the live path stays clean.
            orphanednote: message.orphanednote ?? '',
            isstudent: message.sender === SENDERS.STUDENT,
            isbot: message.sender === SENDERS.BOT,
            copytitle: this.copytitle,
        };
    }

    /**
     * Render the shared message projection and append it to the list; when a
     * reference node is given and still in the list, insert before it (keeps
     * the transient loading message at the bottom).
     *
     * @param {Element} container The message list element to append to.
     * @param {object} context The projection template context.
     * @param {Element} [referenceNode] Optional node the message is inserted before.
     * @returns {Promise<void>}
     */
    async _appendMessage(container, context, referenceNode = null) {
        const {html, js} = await Templates.renderForPromise(MESSAGE_TEMPLATE, context);
        const nodes = Templates.appendNodeContents(container, html, js);
        if (referenceNode !== null && referenceNode.parentNode === container) {
            nodes.forEach((node) => container.insertBefore(node, referenceNode));
        }
        notifyFilterContentUpdated(nodes);
    }

    _scrollToBottom() {
        const container = this.getElement(this.selectors.MESSAGES);
        container.scrollTop = container.scrollHeight;
    }
}
