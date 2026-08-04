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
 * Lock-overlay component (Issue #122): turns the reactive config.locked state into
 * the Plenumsphase lock overlay. Since Issue #141 it stays a pure overlay — the
 * enabled/disabled state of the chat controls is owned solely by the inputgate
 * component.
 *
 * The overlay covers the whole panel — including the messages already rendered into
 * it this session — instead of merely disabling the input ("kein Teil-Zugriff", 1:1
 * aus dem Legacy-aufgabenbot-Modul uebernommen). The lock path reacts immediately to
 * a sendMessage lock error (config.locked flips right away); the unlock path is
 * driven by the periodic Plenumsphase status poll whose lifecycle this component
 * owns (Issue #152): started with the widget, dispatched one tick per interval,
 * cleared when the component is torn down.
 *
 * @module     local_ai_task_guide/components/lockoverlay
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';
import {SELECTORS} from 'local_ai_task_guide/constants';

/**
 * How often (ms) the component dispatches a refreshLockStatus tick for
 * lock/unlock changes started elsewhere — ported 1:1 from the legacy
 * local_ai_task_guide/aufgabenbot module.
 */
const LOCK_POLL_INTERVAL_MS = 5000;

export default class extends BaseComponent {

    create() {
        this.name = 'aufgabenbot_lockoverlay';
        this.selectors = SELECTORS;
        this.lockPollInterval = null;
    }

    getWatchers() {
        return [
            {watch: 'config.locked:updated', handler: this._applyOverlay},
        ];
    }

    stateReady() {
        this._applyOverlay();
        this.startLockPoll();
    }

    destroy() {
        this.stopLockPoll();
    }

    /**
     * Start the periodic Plenumsphase status poll (one refreshLockStatus tick
     * per interval); already running polls are not started twice.
     */
    startLockPoll() {
        if (this.lockPollInterval !== null) {
            return;
        }
        this.lockPollInterval = setInterval(
            () => this.reactive.dispatch('refreshLockStatus'),
            LOCK_POLL_INTERVAL_MS
        );
    }

    /**
     * Stop the periodic Plenumsphase status poll and release the interval.
     */
    stopLockPoll() {
        if (this.lockPollInterval === null) {
            return;
        }
        clearInterval(this.lockPollInterval);
        this.lockPollInterval = null;
    }

    /**
     * Show or hide the lock overlay and mark the panel's lock state.
     */
    _applyOverlay() {
        const locked = this.reactive.state.config.locked;
        const overlay = this.getElement(this.selectors.LOCK_OVERLAY);
        if (overlay) {
            overlay.toggleAttribute('hidden', !locked);
        }
        const panel = this.getElement(this.selectors.PANEL);
        if (panel) {
            panel.dataset.locked = locked ? '1' : '0';
        }
    }
}
