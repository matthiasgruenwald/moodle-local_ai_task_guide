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
 * Phase 9; Issue #163; Issue #92).
 *
 * Der Button neben dem Aufgabenprompt-Feld soll verfuegbar sein, sobald das Feld
 * Text enthaelt — unabhaengig davon, ob die Aenderung schon gespeichert wurde.
 * Ein Klick speichert das Formular (Submit) und leitet serverseitig zum
 * Prompt-Werkzeug weiter; bis zum Seitenwechsel zeigt der Button einen
 * Lade-Indikator, damit klar ist, dass die KI-Anfrage laeuft.
 *
 * Der Lade-Indikator wird nur gesetzt, wenn der Submit tatsaechlich laeuft:
 * Ist event.defaultPrevented bereits gesetzt (die formslib-Clientvalidierung
 * aus lib/formslib.php, getValidationScript(), ruft bei Regelverstoessen vor
 * uns preventDefault auf) oder scheitert form.checkValidity() (HTML5-Regeln),
 * bleibt der Indikator aus. Ein Timeout-Fallback entfernt ihn zusaetzlich,
 * falls der Submit dennoch blockiert wurde und keine Navigation stattfindet
 * (Issue #92 BUG3); vor einer begonnenen Navigation (beforeunload) entfernt
 * der Fallback nichts, damit der Indikator bis zum Seitenwechsel sichtbar bleibt.
 *
 * Annahme zur Listener-Reihenfolge: manage_profile.php registriert dieses Modul
 * per js_call_amd vor $form->display(), aber beide Listener entstehen in
 * asynchronen require()-Callbacks — formslib verlangt nur die vorgeladenen
 * core_form/events und jquery (lib/formslib.php:2645), unser Plugin-Modul laedt
 * typischerweise spaeter, sodass der formslib-Listener meist zuerst registriert
 * ist und defaultPrevented greift. Die umgekehrte Reihenfolge ist nicht
 * ausgeschlossen; dafuer existiert der Timeout-Fallback.
 *
 * @module     local_ai_task_guide/improve_button_gating
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTORS = {
    // Moodle moves a custom "class" attribute from createElement() onto this
    // wrapping fitem div, not onto the <input> itself.
    WRAPPER: '.local-ai-task-guide-improve-button',
    BUTTON: 'input[type="submit"], button[type="submit"]',
    PROMPT: '#id_prompt',
};

const LOADING_FALLBACK_TIMEOUT_MS = 1500;

let navigationStarted = false;
let navigationObserved = false;

/**
 * Remember once per page that the browser started leaving the document.
 */
const observeNavigation = () => {
    if (navigationObserved) {
        return;
    }
    navigationObserved = true;
    window.addEventListener('beforeunload', () => {
        navigationStarted = true;
    });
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
    observeNavigation();

    document.querySelectorAll(SELECTORS.WRAPPER).forEach((wrapper) => {
        if (wrapper.dataset.improveButtonInitialised === '1') {
            return;
        }
        wrapper.dataset.improveButtonInitialised = '1';

        const button = wrapper.querySelector(SELECTORS.BUTTON);
        const form = wrapper.closest('form');
        const prompt = form ? form.querySelector(SELECTORS.PROMPT) : null;
        if (!button || !prompt) {
            return;
        }

        syncButtonState(prompt, button);
        prompt.addEventListener('input', () => syncButtonState(prompt, button));

        if (form) {
            let loadingFallbackTimer = null;
            form.addEventListener('submit', (event) => {
                if (event.defaultPrevented) {
                    return;
                }
                if (form.checkValidity && !form.checkValidity()) {
                    return;
                }
                wrapper.classList.add('is-loading');
                if (loadingFallbackTimer !== null) {
                    window.clearTimeout(loadingFallbackTimer);
                }
                loadingFallbackTimer = window.setTimeout(() => {
                    loadingFallbackTimer = null;
                    if (!navigationStarted) {
                        wrapper.classList.remove('is-loading');
                    }
                }, LOADING_FALLBACK_TIMEOUT_MS);
            });
        }
    });
};
