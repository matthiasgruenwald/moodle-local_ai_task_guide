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
 * Plenumsphase activity-page shortcut: toggles the collapsible panel
 * (issue #46 HITL finding) — mirrors aufgabenbot.js's togglePanel for the
 * Aufgabenbot-Avatar's launcher/panel pattern.
 *
 * @module     local_ai_task_guide/plenumsphase_shortcut
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTORS = {
    ROOT: '[data-region="plenumsphase-shortcut"]',
    TOGGLE: '[data-action="plenumsphase-shortcut-toggle"]',
    PANEL: '[data-region="plenumsphase-shortcut-panel"]',
};

/**
 * Toggle the visibility of the Plenumsphase panel.
 *
 * @param {Element} root The widget root element.
 */
const togglePanel = (root) => {
    const toggle = root.querySelector(SELECTORS.TOGGLE);
    const panel = root.querySelector(SELECTORS.PANEL);
    const isHidden = panel.hasAttribute('hidden');

    if (isHidden) {
        panel.removeAttribute('hidden');
        toggle.setAttribute('aria-expanded', 'true');
    } else {
        panel.setAttribute('hidden', '');
        toggle.setAttribute('aria-expanded', 'false');
    }
};

/**
 * Wire up a single Plenumsphase shortcut instance.
 *
 * @param {Element} root The widget root element (data-region="plenumsphase-shortcut").
 */
const initWidget = (root) => {
    const toggle = root.querySelector(SELECTORS.TOGGLE);
    toggle.addEventListener('click', () => togglePanel(root));
};

/**
 * Initialise all Plenumsphase shortcuts currently present on the page.
 */
export const init = () => {
    document.querySelectorAll(SELECTORS.ROOT).forEach((root) => {
        if (root.dataset.plenumsphaseShortcutInitialised === '1') {
            return;
        }
        root.dataset.plenumsphaseShortcutInitialised = '1';
        initWidget(root);
    });
};
