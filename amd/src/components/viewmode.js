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
 * View-mode component (Issue #123): holds the display mode in config.viewmode and maps
 * it onto the body classes (local-ai-task-guide-aufgabenbot-*) and the views dropdown,
 * preserving the legacy behaviour 1:1 — the body classes are only applied while the
 * panel is open, and the matching menu item stays hidden while a dock mode is active.
 * The launcher toggle (open/close) remains with the legacy module until #124.
 *
 * @module     local_ai_task_guide/components/viewmode
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';

/** Maps the four view modes to their body classes (mirror of the legacy aufgabenbot module). */
const VIEW_MODE_BODY_CLASSES = {
    window: 'local-ai-task-guide-aufgabenbot-window',
    openfull: 'local-ai-task-guide-aufgabenbot-openfull',
    dockright: 'local-ai-task-guide-aufgabenbot-dockright',
    dockleft: 'local-ai-task-guide-aufgabenbot-dockleft',
};

/** Dock modes hide their own dropdown entry while active. */
const DOCK_MODES = ['dockright', 'dockleft'];

export default class extends BaseComponent {

    create() {
        this.name = 'aufgabenbot_viewmode';
        this.selectors = {
            PANEL: '[data-region="aufgabenbot-panel"]',
            VIEW: '[data-action="aufgabenbot-view"]',
        };
    }

    getWatchers() {
        return [
            {watch: 'config:updated', handler: this._updateViewMode},
        ];
    }

    stateReady() {
        this.element.dataset.viewMode = this.reactive.state.config.viewmode;
        this.getElements(this.selectors.VIEW).forEach((button) => {
            this.addEventListener(button, 'click', () => {
                this.reactive.dispatch('setViewMode', button.dataset.viewMode);
            });
        });
    }

    /**
     * Reflect a config change: sync the root marker, the body classes (open panel only)
     * and the dropdown entry visibility.
     *
     * @param {object} args The watcher arguments.
     * @param {object} args.element The config state.
     */
    _updateViewMode({element}) {
        if (element.viewmode === this.element.dataset.viewMode) {
            return;
        }
        this.element.dataset.viewMode = element.viewmode;

        const panel = this.getElement(this.selectors.PANEL);
        if (panel && !panel.hasAttribute('hidden')) {
            Object.values(VIEW_MODE_BODY_CLASSES).forEach((classname) => document.body.classList.remove(classname));
            document.body.classList.add(VIEW_MODE_BODY_CLASSES[element.viewmode]);
        }

        this.getElements(this.selectors.VIEW).forEach((button) => {
            button.hidden = button.dataset.viewMode === element.viewmode && DOCK_MODES.includes(element.viewmode);
        });
    }
}
