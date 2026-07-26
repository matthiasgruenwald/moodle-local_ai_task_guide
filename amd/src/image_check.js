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
 * @module     local_ai_task_guide/image_check
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {exception as displayException} from 'core/notification';
import {get_string as getString} from 'core/str';

const SELECTORS = {
    ROOT: '[data-region="imagecheck"]',
    RUN: '[data-action="imagecheck-run"]',
    RESULT: '[data-region="imagecheck-result"]',
    SUGGESTION: '[data-region="imagecheck-suggestion"]',
    APPLY: '[data-action="imagecheck-apply"]',
};

const runCheck = async(cmid, resultEl, runBtn) => {
    const loadingText = await getString('imagecheck_loading', 'local_ai_task_guide');
    runBtn.disabled = true;
    resultEl.innerHTML = '';
    resultEl.textContent = loadingText;

    try {
        const [result] = await fetchMany([{
            methodname: 'local_ai_task_guide_generate_image_check',
            args: {cmid},
        }]);

        resultEl.innerHTML = '';

        const diagDiv = document.createElement('div');
        diagDiv.className = 'alert alert-info';
        diagDiv.textContent = result.diagnosis;
        resultEl.appendChild(diagDiv);

        if (result.suggestions.length > 0) {
            const suggTitle = document.createElement('p');
            suggTitle.className = 'fw-bold';
            suggTitle.textContent = await getString('imagecheck_suggestions', 'local_ai_task_guide');
            resultEl.appendChild(suggTitle);

            result.suggestions.forEach((suggestion) => {
                const wrapper = document.createElement('div');
                wrapper.className = 'form-check';
                const input = document.createElement('input');
                input.type = 'checkbox';
                input.className = 'form-check-input';
                input.dataset.region = 'imagecheck-suggestion';
                input.value = suggestion;
                const label = document.createElement('label');
                label.className = 'form-check-label';
                label.textContent = suggestion;
                wrapper.appendChild(input);
                wrapper.appendChild(label);
                resultEl.appendChild(wrapper);
            });

            const applyBtn = document.createElement('button');
            applyBtn.type = 'button';
            applyBtn.className = 'btn btn-primary mt-2';
            applyBtn.dataset.action = 'imagecheck-apply';
            applyBtn.textContent = await getString('imagecheck_apply', 'local_ai_task_guide');
            resultEl.appendChild(applyBtn);
        }
    } catch (e) {
        resultEl.innerHTML = '';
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

    const promptField = document.querySelector('[name="prompt"]');
    if (!promptField) {
        return;
    }

    const addition = '\n\n' + selected.map((s) => '- ' + s).join('\n');
    promptField.value = promptField.value.trimEnd() + addition;
};

export const init = () => {
    document.querySelectorAll(SELECTORS.ROOT).forEach((root) => {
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
