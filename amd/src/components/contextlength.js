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
 * Context-length component (Issue #123, Issue #166): owns the context-length
 * setting input, detached from the chat component. Only rendered for
 * manageprofile users (template gating); the sendMessage mutation reads
 * config.contextlength. The input's initial value comes from the start-state
 * webservice's context-length default (Issue #151), not from server-rendered
 * markup.
 *
 * @module     local_ai_task_guide/components/contextlength
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';
import {SELECTORS} from 'local_ai_task_guide/constants';

export default class extends BaseComponent {

    create() {
        this.name = 'aufgabenbot_contextlength';
        this.selectors = SELECTORS;
    }

    stateReady() {
        const contextLengthInput = this.getElement(this.selectors.CONTEXT_LENGTH);
        if (!contextLengthInput) {
            return;
        }
        contextLengthInput.value = this.reactive.state.config.contextlength;
        this.addEventListener(contextLengthInput, 'change', () => {
            this.reactive.dispatch('setContextLength', contextLengthInput.value);
        });
    }
}
