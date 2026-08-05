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
 * Prompt-Werkzeug page: „Pruefen & verbessern" comparison view (Issue #155;
 * Issue #163).
 *
 * The generation runs client-side through the generate_prompt_improvement
 * external function via the callExternalFunction adapter (Issue #152), so a
 * mere page view causes no AI cost. The result renders through the
 * local_ai_task_guide/prompt_improvement template into the page's result
 * region; the sesskey-guarded accept flow stays with the improve_prompt.php
 * page script.
 *
 * @module     local_ai_task_guide/improvement_comparison
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {exception as displayException} from 'core/notification';
import {get_string as getString} from 'core/str';
import Templates from 'core/templates';
import {callExternalFunction} from 'local_ai_task_guide/utils';

const SELECTOR_RESULT = '[data-region="prompt-improvement-result"]';

const RESULT_TEMPLATE = 'local_ai_task_guide/prompt_improvement';

/**
 * Fetch the label strings the comparison template expects.
 *
 * @returns {Promise<object>} The template context labels.
 */
const fetchLabels = async() => {
    const [title, originallabel, improvedlabel, acceptlabel, cancellabel] = await Promise.all([
        getString('improve_prompt_title', 'local_ai_task_guide'),
        getString('improve_prompt_original', 'local_ai_task_guide'),
        getString('improve_prompt_suggestion', 'local_ai_task_guide'),
        getString('improve_prompt_accept', 'local_ai_task_guide'),
        getString('improve_prompt_cancel', 'local_ai_task_guide'),
    ]);

    return {title, originallabel, improvedlabel, acceptlabel, cancellabel};
};

/**
 * Generate the improvement suggestion and render the side-by-side comparison.
 *
 * @param {object} config The page config (cmid, accepturl, cancelurl, sesskey).
 * @param {HTMLElement} resultEl The region the comparison is rendered into.
 */
const generateAndRender = async(config, resultEl) => {
    const result = await callExternalFunction('local_ai_task_guide_generate_prompt_improvement', {cmid: config.cmid});
    if (result === null) {
        resultEl.textContent = '';
        return;
    }

    try {
        // Webservice failures surface through the adapter's exception display
        // (Issue #152); this catch only covers the template rendering path.
        const labels = await fetchLabels();
        const {html, js} = await Templates.renderForPromise(RESULT_TEMPLATE, {
            ...labels,
            originalprompt: result.originalprompt,
            improvedprompt: result.improvedprompt,
            accepturl: config.accepturl,
            cancelurl: config.cancelurl,
            sesskey: config.sesskey,
        });
        Templates.replaceNodeContents(resultEl, html, js);
    } catch (e) {
        resultEl.textContent = '';
        displayException(e);
    }
};

/**
 * Initialise the page: trigger the generation once and render the comparison.
 *
 * @param {object} config The page config (cmid, accepturl, cancelurl, sesskey).
 */
export const init = (config) => {
    const resultEl = document.querySelector(SELECTOR_RESULT);
    if (!resultEl) {
        return;
    }

    generateAndRender(config, resultEl);
};
