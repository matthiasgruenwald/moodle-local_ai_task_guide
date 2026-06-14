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
 * Aufgabenprofil-Editor: live "Pruefen & verbessern"-Button (Issue #10, Issue #19 UAT
 * Phase 9).
 *
 * Der Button neben dem Aufgabenprompt-Feld soll verfuegbar sein, sobald das Feld
 * Text enthaelt — unabhaengig davon, ob die Aenderung schon gespeichert wurde.
 * Ein Klick speichert das Formular (Submit) und leitet serverseitig zum
 * Prompt-Werkzeug weiter; bis zum Seitenwechsel zeigt der Button einen
 * Lade-Indikator, damit klar ist, dass die KI-Anfrage laeuft.
 *
 * @module     local_ai_task_guide/promptimprove
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTORS = {
    BUTTON: '.local-ai-task-guide-promptimprove-button',
    PROMPT: '#id_prompt',
};

/**
 * Enable the improve-button only while the Aufgabenprompt textarea has content.
 *
 * @param {HTMLTextAreaElement} prompt
 * @param {HTMLButtonElement} button
 */
const syncButtonState = (prompt, button) => {
    button.disabled = prompt.value.trim() === '';
};

/**
 * Initialise all "Pruefen & verbessern" buttons currently present on the page.
 */
export const init = () => {
    document.querySelectorAll(SELECTORS.BUTTON).forEach((button) => {
        if (button.dataset.promptimproveInitialised === '1') {
            return;
        }
        button.dataset.promptimproveInitialised = '1';

        const form = button.closest('form');
        const prompt = form ? form.querySelector(SELECTORS.PROMPT) : null;
        if (!prompt) {
            return;
        }

        syncButtonState(prompt, button);
        prompt.addEventListener('input', () => syncButtonState(prompt, button));

        button.addEventListener('click', () => {
            button.classList.add('is-loading');
        });
    });
};
