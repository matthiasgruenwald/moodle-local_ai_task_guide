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
 * Shared panel-toggle mechanism of the plugin's launcher/panel widgets: the
 * Aufgabenchat widget (reactive_init) and the Plenumsphase shortcut both
 * reveal/collapse their panel through this single hidden/aria-expanded core
 * (Issue #144). Widget-specific extras (body classes, focus) stay with the
 * caller.
 *
 * @module     local_ai_task_guide/panel_toggle
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Toggle a panel's visibility between `hidden` and shown, keeping the
 * triggering button's aria-expanded state in sync.
 *
 * @param {Element} toggleButton The button that triggered the toggle.
 * @param {Element} panel The panel element carrying the `hidden` attribute.
 * @returns {boolean} true when the panel is now visible.
 */
export const togglePanelVisibility = (toggleButton, panel) => {
    const wasHidden = panel.hasAttribute('hidden');
    if (wasHidden) {
        panel.removeAttribute('hidden');
        toggleButton.setAttribute('aria-expanded', 'true');
    } else {
        panel.setAttribute('hidden', '');
        toggleButton.setAttribute('aria-expanded', 'false');
    }
    return wasHidden;
};

/**
 * Close a panel explicitly, keeping its triggering button's aria-expanded
 * state in sync. This is idempotent for deterministic close actions.
 *
 * @param {Element} toggleButton The button associated with the panel.
 * @param {Element} panel The panel element carrying the `hidden` attribute.
 */
export const closePanelVisibility = (toggleButton, panel) => {
    panel.setAttribute('hidden', '');
    toggleButton.setAttribute('aria-expanded', 'false');
};
