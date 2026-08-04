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
 * Usage-info component (Issue #123): turns the reactive config.dailyused state into
 * the displayed Tageszähler. Since Issue #141 it is display-only — the
 * enabled/disabled state of the controls (lock, limit and in-flight send combined)
 * is owned solely by the inputgate component.
 *
 * The counter rises through the incrementUsage mutation on the sendMessage success
 * path.
 *
 * @module     local_ai_task_guide/components/usageinfo
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';
import {get_string as getString} from 'core/str';
import {SELECTORS} from 'local_ai_task_guide/constants';

export default class extends BaseComponent {

    create() {
        this.name = 'aufgabenbot_usageinfo';
        this.selectors = SELECTORS;
    }

    getWatchers() {
        return [
            {watch: 'config:updated', handler: this._updateUsage},
        ];
    }

    stateReady() {
        this._updateUsage({element: this.reactive.state.config});
    }

    /**
     * Reflect a config change: render the counter. Also renders the start-state
     * values on initialisation (issue #151) — the daily used/limit come from the
     * start-state webservice, not from server-rendered template data.
     *
     * @param {object} args The watcher arguments.
     * @param {object} args.element The config state.
     */
    async _updateUsage({element}) {
        const usageEl = this.getElement(this.selectors.USAGE_INFO);
        if (!usageEl) {
            return;
        }

        const used = element.dailyused;
        const limit = element.dailylimit;
        const atLimit = limit > 0 && used >= limit;
        usageEl.dataset.used = used;
        usageEl.dataset.limit = limit;
        usageEl.textContent = await getString('aufgabenbot_usage_info', 'local_ai_task_guide', {used, limit});
        usageEl.classList.toggle('text-danger', atLimit);
        usageEl.classList.toggle('text-muted', !atLimit);
    }
}
