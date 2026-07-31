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
 * Chat component: renders the message list from reactive state.
 *
 * @module     local_ai_task_guide/components/chat
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';
import {renderMessage} from 'local_ai_task_guide/components/message';

export default class extends BaseComponent {

    create(descriptor) {
        this.name = 'aufgabenbot_chat';
        this.selectors = {
            MESSAGES: '[data-region="aufgabenbot-messages"]',
        };
        this.copytitle = descriptor.element.closest('[data-region="aufgabenbot"]')?.dataset.copyTitle ?? '';
    }

    getWatchers() {
        return [
            {watch: 'messages:created', handler: this._addMessage},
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
    }

    async _addMessage({element}) {
        const container = this.getElement(this.selectors.MESSAGES);
        await renderMessage(container, element, this.copytitle);
        this._scrollToBottom();
    }

    _scrollToBottom() {
        const container = this.getElement(this.selectors.MESSAGES);
        container.scrollTop = container.scrollHeight;
    }
}
