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
 * Input-gate component (Issue #141): the single owner of the chat controls'
 * disabled state. Exactly one rule derives it — no Plenumsphase lock, the daily
 * message limit not reached and no send in flight. No other component writes the
 * disabled state (the chat component only renders the send/loading flow, the
 * lockoverlay component only the overlay, the usageinfo component only the
 * counter), so the result cannot depend on the component registration order.
 *
 * @module     local_ai_task_guide/components/inputgate
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';

export default class extends BaseComponent {

    create() {
        this.name = 'aufgabenbot_inputgate';
        this.selectors = {
            INPUT: '[data-region="aufgabenbot-input"]',
            SEND: '[data-action="aufgabenbot-send"]',
            UPLOAD_BUTTON: '[data-action="aufgabenbot-upload"]',
        };
    }

    getWatchers() {
        return [
            {watch: 'config:updated', handler: this._refreshControls},
            {watch: 'sending:updated', handler: this._refreshControls},
        ];
    }

    stateReady() {
        this._refreshControls();
    }

    /**
     * Derive the controls' disabled state from the single rule (Plenumsphase
     * lock, daily limit, in-flight send) — the only place in the frontend that
     * writes it.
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
}
