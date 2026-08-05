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
 * The static Viewmode.applyPanelBodyClasses is the one implementation behind both
 * watchers (view-mode switch and panel open/close delegate to it, Issue #166) and
 * the degraded launcher toggle (initial-state failure: no Reactive instance exists).
 *
 * @module     local_ai_task_guide/components/viewmode
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';
import {BODY_CLASS_OPEN, DOCK_MODES, SELECTORS, VIEW_MODE_BODY_CLASSES, VIEW_MODES} from 'local_ai_task_guide/constants';

export default class Viewmode extends BaseComponent {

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
     * Reflect a view-mode change: sync the root marker, delegate the body
     * classes to the single panel-body-class implementation (which keeps them
     * off while the panel is closed) and update the dropdown entry visibility.
     * The fine watcher only fires on actual view-mode changes, so no change
     * guard is needed (Issue #153).
     *
     * @param {object} args The watcher arguments.
     * @param {object} args.element The config state.
     */
    _updateViewMode({element}) {
        this.element.dataset.viewMode = element.viewmode;

        Viewmode.applyPanelBodyClasses(element.panelopen, element.viewmode);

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
        Viewmode.applyPanelBodyClasses(element.panelopen, element.viewmode);
    }

    /**
     * Apply the panel-open body classes: the open marker plus exactly one
     * view-mode class while the panel is open. The single implementation
     * behind the panelopen watcher and the degraded launcher toggle of
     * reactive_init (initial-state webservice failure: no Reactive instance,
     * the panel is toggled purely through the DOM). Lives as a static member
     * of the default export because the Moodle AMD factory returns the default
     * export only — named exports would be invisible to RequireJS consumers.
     *
     * @param {boolean} open Whether the panel is open.
     * @param {string} [viewmode] The active view mode (defaults to the first).
     */
    static applyPanelBodyClasses(open, viewmode = VIEW_MODES[0]) {
        document.body.classList.toggle(BODY_CLASS_OPEN, open);
        Object.values(VIEW_MODE_BODY_CLASSES).forEach((classname) => document.body.classList.remove(classname));
        if (open) {
            document.body.classList.add(VIEW_MODE_BODY_CLASSES[viewmode]);
        }
    }
}
