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
 * Aufgabenbot: textbasierter Chat-Flow (Issue #3).
 *
 * Bewusst klein und ohne Reactive-State-Framework gehalten — V1 ist
 * textbasiert, ein Verlauf pro Schueler/Aktivitaet, kein geteilter Zustand mit
 * block_ai_chat (PRD: "fachlich getrennt vom allgemeinen Kursbot"). Das Modul
 * kapselt Senden/Anzeigen so, dass es fuer #4/#5 (multimodale Anhaenge) erweitert
 * werden kann, ohne den bestehenden Textpfad umzubauen.
 *
 * @module     local_ai_task_guide/aufgabenbot
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {exception as displayException} from 'core/notification';
import {get_string as getString} from 'core/str';

const SELECTORS = {
    ROOT: '[data-region="aufgabenbot"]',
    LAUNCHER: '[data-action="aufgabenbot-toggle"]',
    PANEL: '[data-region="aufgabenbot-panel"]',
    CLOSE: '[data-action="aufgabenbot-close"]',
    FORM: '[data-region="aufgabenbot-form"]',
    INPUT: '[data-region="aufgabenbot-input"]',
    MESSAGES: '[data-region="aufgabenbot-messages"]',
    SEND: '[data-action="aufgabenbot-send"]',
};

/**
 * Send a message to the Aufgabenbot via the local_ai_task_guide_send_message external function.
 *
 * @param {number} cmid The course module id of the activity.
 * @param {string} message The text message to send.
 * @returns {Promise<{studentmessage: object, botmessage: object}|null>} the stored exchange, or null on error
 */
export const sendMessage = async(cmid, message) => {
    try {
        return await fetchMany([{
            methodname: 'local_ai_task_guide_send_message',
            args: {cmid, message},
        }])[0];
    } catch (error) {
        await displayException(error);
        return null;
    }
};

/**
 * Append a message bubble to the message list.
 *
 * @param {Element} messagesEl The message list container.
 * @param {string} sender 'student' or 'bot'.
 * @param {string} text The message text.
 */
const appendMessage = (messagesEl, sender, text) => {
    const item = document.createElement('li');
    item.className = `aufgabenbot-message aufgabenbot-message-${sender}`;
    item.textContent = text;
    messagesEl.appendChild(item);
    messagesEl.scrollTop = messagesEl.scrollHeight;
};

/**
 * Toggle the visibility of the chat panel.
 *
 * @param {Element} root The widget root element.
 */
const togglePanel = (root) => {
    const launcher = root.querySelector(SELECTORS.LAUNCHER);
    const panel = root.querySelector(SELECTORS.PANEL);
    const isHidden = panel.hasAttribute('hidden');

    if (isHidden) {
        panel.removeAttribute('hidden');
        launcher.setAttribute('aria-expanded', 'true');
        const input = root.querySelector(SELECTORS.INPUT);
        if (input) {
            input.focus();
        }
    } else {
        panel.setAttribute('hidden', '');
        launcher.setAttribute('aria-expanded', 'false');
    }
};

/**
 * Wire up a single Aufgabenbot widget instance.
 *
 * @param {Element} root The widget root element (data-region="aufgabenbot").
 */
const initWidget = (root) => {
    const cmid = parseInt(root.dataset.cmid, 10);
    const launcher = root.querySelector(SELECTORS.LAUNCHER);
    const closeButton = root.querySelector(SELECTORS.CLOSE);
    const form = root.querySelector(SELECTORS.FORM);
    const input = root.querySelector(SELECTORS.INPUT);
    const messagesEl = root.querySelector(SELECTORS.MESSAGES);
    const sendButton = root.querySelector(SELECTORS.SEND);

    launcher.addEventListener('click', () => togglePanel(root));
    closeButton.addEventListener('click', () => togglePanel(root));

    form.addEventListener('submit', async(event) => {
        event.preventDefault();

        const message = input.value.trim();
        if (message === '') {
            return;
        }

        input.value = '';
        input.disabled = true;
        sendButton.disabled = true;

        appendMessage(messagesEl, 'student', message);

        const result = await sendMessage(cmid, message);

        if (result && result.botmessage) {
            appendMessage(messagesEl, 'bot', result.botmessage.message);
        } else {
            const errorText = await getString('aufgabenbot_error_generic', 'local_ai_task_guide');
            appendMessage(messagesEl, 'bot', errorText);
        }

        input.disabled = false;
        sendButton.disabled = false;
        input.focus();
    });
};

/**
 * Initialise all Aufgabenbot widgets currently present on the page.
 */
export const init = () => {
    document.querySelectorAll(SELECTORS.ROOT).forEach((root) => {
        if (root.dataset.aufgabenbotInitialised === '1') {
            return;
        }
        root.dataset.aufgabenbotInitialised = '1';
        initWidget(root);
    });
};
