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
 * Bildverstaendnis-Check: trigger AI diagnosis and apply suggestions (Issue #11, V1.x).
 *
 * The fresh-run result renders through the local_ai_task_guide/image_check_result
 * template (issue #147) instead of imperative element construction; the
 * suggestions are applied to the Aufgabenprompt field via its explicit
 * data-region marker owned by the Aufgabenprofil form. The diagnosis call goes
 * through the callExternalFunction adapter (Issue #152).
 *
 * @module     local_ai_task_guide/image_check
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {exception as displayException} from 'core/notification';
import {get_string as getString} from 'core/str';
import Templates from 'core/templates';
import {notifyFilterContentUpdated} from 'core_filters/events';
import {callExternalFunction} from 'local_ai_task_guide/utils';

const SELECTORS = {
    ROOT: '[data-region="imagecheck"]',
    RUN: '[data-action="imagecheck-run"]',
    RESULT: '[data-region="imagecheck-result"]',
    SUGGESTION: '[data-region="imagecheck-suggestion"]',
    APPLY: '[data-action="imagecheck-apply"]',
    PROMPT_FIELD: '[data-region="imagecheck-prompt-target"]',
};

const RESULT_TEMPLATE = 'local_ai_task_guide/image_check_result';

const runCheck = async(cmid, resultEl, runBtn) => {
    const loadingText = await getString('imagecheck_loading', 'local_ai_task_guide');
    runBtn.disabled = true;
    resultEl.textContent = loadingText;

    try {
        // Webservice failures surface through the adapter's exception display
        // (Issue #152); this catch only covers the template rendering path.
        const result = await callExternalFunction('local_ai_task_guide_generate_image_check', {cmid});
        if (result === null) {
            resultEl.textContent = '';
            return;
        }
        const {html, js} = await Templates.renderForPromise(RESULT_TEMPLATE, {
            diagnosis: result.diagnosis,
            hassuggestions: result.suggestions.length > 0,
            suggestions: result.suggestions.map((text) => ({text})),
        });
        const nodes = Templates.replaceNodeContents(resultEl, html, js);
        notifyFilterContentUpdated(nodes);
    } catch (e) {
        resultEl.textContent = '';
        displayException(e);
    } finally {
        runBtn.disabled = false;
    }
};

const applySuggestions = (root) => {
    const selected = [...root.querySelectorAll(SELECTORS.SUGGESTION + ':checked')].map((el) => el.value);
    if (selected.length === 0) {
        return;
    }

    const promptField = document.querySelector(SELECTORS.PROMPT_FIELD);
    if (!promptField) {
        return;
    }

    const addition = '\n\n' + selected.map((s) => '- ' + s).join('\n');
    promptField.value = promptField.value.trimEnd() + addition;
};

export const init = () => {
    document.querySelectorAll(SELECTORS.ROOT).forEach((root) => {
        if (root.dataset.imagecheckInitialised === '1') {
            return;
        }
        root.dataset.imagecheckInitialised = '1';

        const cmid = parseInt(root.dataset.cmid, 10);
        const runBtn = root.querySelector(SELECTORS.RUN);
        const resultEl = root.querySelector(SELECTORS.RESULT);

        if (runBtn && resultEl) {
            runBtn.addEventListener('click', () => runCheck(cmid, resultEl, runBtn));
        }

        root.addEventListener('click', (e) => {
            if (e.target.closest(SELECTORS.APPLY)) {
                applySuggestions(root);
            }
        });
    });
};
