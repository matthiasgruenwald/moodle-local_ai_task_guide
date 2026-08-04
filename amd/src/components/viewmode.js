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
 *
 * Since Issue #153 this component is the single owner of all body-class transitions:
 * it watches the fine config.viewmode and config.panelopen properties and derives the
 * open/close and view-mode classes from the reactive state alone — the launcher toggle
 * (reactive_init) only flips the panel's hidden state and dispatches setPanelOpen.
 *
 * @module     local_ai_task_guide/components/viewmode
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';
import {BODY_CLASS_OPEN, DOCK_MODES, SELECTORS, VIEW_MODE_BODY_CLASSES} from 'local_ai_task_guide/constants';

export default class extends BaseComponent {

    create() {
        this.name = 'aufgabenbot_viewmode';
        this.selectors = SELECTORS;
    }

    getWatchers() {
        return [
            {watch: 'config.viewmode:updated', handler: this._updateViewMode},
            {watch: 'config.panelopen:updated', handler: this._updateBodyClasses},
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
     * Reflect a view-mode change: sync the root marker, the body classes (open
     * panel only) and the dropdown entry visibility. The fine watcher only fires
     * on actual view-mode changes, so no change guard is needed (Issue #153).
     *
     * @param {object} args The watcher arguments.
     * @param {object} args.element The config state.
     */
    _updateViewMode({element}) {
        this.element.dataset.viewMode = element.viewmode;

        if (element.panelopen) {
            Object.values(VIEW_MODE_BODY_CLASSES).forEach((classname) => document.body.classList.remove(classname));
            document.body.classList.add(VIEW_MODE_BODY_CLASSES[element.viewmode]);
        }

        this.getElements(this.selectors.VIEW).forEach((button) => {
            button.hidden = button.dataset.viewMode === element.viewmode && DOCK_MODES.includes(element.viewmode);
        });
    }

    /**
     * Reflect a panel open/close change: toggle the open marker and the current
     * view-mode class (view-mode classes live only while the panel is open).
     *
     * @param {object} args The watcher arguments.
     * @param {object} args.element The config state.
     */
    _updateBodyClasses({element}) {
        document.body.classList.toggle(BODY_CLASS_OPEN, element.panelopen);
        Object.values(VIEW_MODE_BODY_CLASSES).forEach((classname) => document.body.classList.remove(classname));
        if (element.panelopen) {
            document.body.classList.add(VIEW_MODE_BODY_CLASSES[element.viewmode]);
        }
    }
}
