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
 * message limit not reached, no send in flight and no degraded fallback state.
 * No other component writes the disabled state (the chat component only renders
 * the send/loading flow, the lockoverlay component only the overlay, the
 * usageinfo component only the counter), so the result cannot depend on the
 * component registration order.
 *
 * Since Issue #153 the component watches the fine config properties it reads —
 * the lock state, the derived limit value (config.limitreached, maintained once
 * by the mutations) and the sending state — instead of the whole config object.
 * Since Issue #200 config.degraded (set once when the initial-state webservice
 * fails, no watcher needed) is one more term of the same rule: the fallback
 * state keeps every control locked so nobody types into the void.
 *
 * @module     local_ai_task_guide/components/inputgate
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';
import {SELECTORS} from 'local_ai_task_guide/constants';

export default class extends BaseComponent {

    create() {
        this.name = 'aufgabenbot_inputgate';
        this.selectors = SELECTORS;
    }

    getWatchers() {
        return [
            {watch: 'config.locked:updated', handler: this._refreshControls},
            {watch: 'config.limitreached:updated', handler: this._refreshControls},
            {watch: 'sending:updated', handler: this._refreshControls},
        ];
    }

    stateReady() {
        this._refreshControls();
    }

    /**
     * Derive the controls' disabled state from the single rule (Plenumsphase
     * lock, daily limit, in-flight send, degraded fallback state) — the only
     * place in the frontend that writes it. The daily-limit part reads the
     * derived config.limitreached value (Issue #153) instead of re-deriving it.
     */
    _refreshControls() {
        const config = this.reactive.state.config;
        const sending = this.reactive.state.sending;
        const disabled = config.locked || config.limitreached || sending.active || config.degraded;
        [this.selectors.INPUT, this.selectors.SEND, this.selectors.UPLOAD_BUTTON].forEach((selector) => {
            const control = this.getElement(selector);
            if (control) {
                control.disabled = disabled;
            }
        });
    }
}
