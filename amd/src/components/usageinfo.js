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
 * path. Since Issue #153 the component watches the fine config properties it reads
 * and takes the limit styling from the derived config.limitreached value — the same
 * value the inputgate reads, maintained once by the mutations.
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
            {watch: 'config.dailyused:updated', handler: this._updateUsage},
            {watch: 'config.limitreached:updated', handler: this._updateUsage},
        ];
    }

    stateReady() {
        this._updateUsage();
    }

    /**
     * Render the counter from the reactive state. Also renders the start-state
     * values on initialisation (issue #151) — the daily used/limit come from the
     * start-state webservice, not from server-rendered template data.
     */
    async _updateUsage() {
        const usageEl = this.getElement(this.selectors.USAGE_INFO);
        if (!usageEl) {
            return;
        }

        const config = this.reactive.state.config;
        const used = config.dailyused;
        const limit = config.dailylimit;
        usageEl.dataset.used = used;
        usageEl.dataset.limit = limit;
        usageEl.textContent = await getString('aufgabenbot_usage_info', 'local_ai_task_guide', {used, limit});
        usageEl.classList.toggle('text-danger', config.limitreached);
        usageEl.classList.toggle('text-muted', !config.limitreached);
    }
}
