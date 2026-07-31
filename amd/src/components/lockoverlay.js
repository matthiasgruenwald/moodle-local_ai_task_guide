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
 * the Plenumsphase lock overlay and the enabled/disabled state of the chat controls.
 *
 * The overlay covers the whole panel — including the messages already rendered into
 * it this session — instead of merely disabling the input ("kein Teil-Zugriff", 1:1
 * aus dem Legacy-aufgabenbot-Modul uebernommen). The lock path reacts immediately to
 * a sendMessage lock error (config.locked flips right away); the periodic
 * refreshLockStatus mutation drives the unlock path.
 *
 * @module     local_ai_task_guide/components/lockoverlay
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';

export default class extends BaseComponent {

    create() {
        this.name = 'aufgabenbot_lockoverlay';
        this.selectors = {
            PANEL: '[data-region="aufgabenbot-panel"]',
            INPUT: '[data-region="aufgabenbot-input"]',
            SEND: '[data-action="aufgabenbot-send"]',
            UPLOAD_BUTTON: '[data-action="aufgabenbot-upload"]',
            LOCK_OVERLAY: '[data-region="aufgabenbot-lock-overlay"]',
        };
    }

    getWatchers() {
        return [
            {watch: 'config:updated', handler: this._updateLock},
            {watch: 'sending:updated', handler: this._refreshControls},
        ];
    }

    stateReady() {
        this._applyOverlay();
        this._refreshControls();
        this.reactive.dispatch('refreshLockStatus');
    }

    /**
     * Reflect a config change: overlay visibility, panel lock marker and control state.
     */
    _updateLock() {
        this._applyOverlay();
        this._refreshControls();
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
}
