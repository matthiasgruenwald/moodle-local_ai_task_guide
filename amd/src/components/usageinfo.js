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
 * the displayed Tageszähler and locks input/send once the daily limit is reached.
 * Ported 1:1 from the legacy local_ai_task_guide/aufgabenbot incrementUsageCounter.
 *
 * The counter rises through the incrementUsage mutation on the sendMessage success
 * path; the authoritative enabled/disabled state of the controls (lock, limit and
 * in-flight send combined) stays with the lockoverlay component, so this watcher
 * only ever disables at the limit and never re-enables on its own.
 *
 * @module     local_ai_task_guide/components/usageinfo
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';
import {get_string as getString} from 'core/str';

export default class extends BaseComponent {

    create() {
        this.name = 'aufgabenbot_usageinfo';
        this.selectors = {
            USAGE_INFO: '[data-region="aufgabenbot-usage-info"]',
            INPUT: '[data-region="aufgabenbot-input"]',
            SEND: '[data-action="aufgabenbot-send"]',
        };
    }

    getWatchers() {
        return [
            {watch: 'config:updated', handler: this._updateUsage},
        ];
    }

    /**
     * Reflect a config change: render the counter and lock the controls at the limit.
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
        usageEl.textContent = await getString('aufgabenbot_usage_info', 'local_ai_task_guide', {used, limit});
        usageEl.classList.toggle('text-danger', atLimit);
        usageEl.classList.toggle('text-muted', !atLimit);

        if (atLimit) {
            const input = this.getElement(this.selectors.INPUT);
            const send = this.getElement(this.selectors.SEND);
            if (input) {
                input.disabled = true;
            }
            if (send) {
                send.disabled = true;
            }
        }
    }
}
