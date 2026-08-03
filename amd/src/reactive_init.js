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
 * Reactive initialization for the Aufgabenchat widget: loads the initial state
 * via AJAX and creates the Reactive instance with the chat, lock-overlay,
 * input-gate, usage-info and view-mode components.
 *
 * @module     local_ai_task_guide/reactive_init
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {Reactive} from 'core/reactive';
import {call as fetchMany} from 'core/ajax';
import {dispatchEvent} from 'core/event_dispatcher';
import Chat from 'local_ai_task_guide/components/chat';
import Inputgate from 'local_ai_task_guide/components/inputgate';
import LockOverlay from 'local_ai_task_guide/components/lockoverlay';
import Usageinfo from 'local_ai_task_guide/components/usageinfo';
import Viewmode from 'local_ai_task_guide/components/viewmode';
import mutations from 'local_ai_task_guide/mutations';

const EVENT_NAME = 'local_ai_task_guide/stateUpdated';

const VIEW_MODE_BODY_CLASSES = {
    window: 'local-ai-task-guide-aufgabenbot-window',
    openfull: 'local-ai-task-guide-aufgabenbot-openfull',
    dockright: 'local-ai-task-guide-aufgabenbot-dockright',
    dockleft: 'local-ai-task-guide-aufgabenbot-dockleft',
};

const eventDispatch = (detail, container) => {
    return dispatchEvent(EVENT_NAME, detail, container);
};

/**
 * Toggle the visibility of the chat panel (launcher open/close).
 *
 * @param {Element} root The widget root element.
 */
const togglePanel = (root) => {
    const launcher = root.querySelector('[data-action="aufgabenbot-toggle"]');
    const panel = root.querySelector('[data-region="aufgabenbot-panel"]');
    const isHidden = panel.hasAttribute('hidden');

    if (isHidden) {
        panel.removeAttribute('hidden');
        launcher.setAttribute('aria-expanded', 'true');
        document.body.classList.add('local-ai-task-guide-aufgabenbot-open');
        Object.values(VIEW_MODE_BODY_CLASSES).forEach((classname) => document.body.classList.remove(classname));
        document.body.classList.add(VIEW_MODE_BODY_CLASSES[root.dataset.viewMode] || VIEW_MODE_BODY_CLASSES.window);
        const input = root.querySelector('[data-region="aufgabenbot-input"]');
        if (input) {
            input.focus();
        }
    } else {
        panel.setAttribute('hidden', '');
        launcher.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('local-ai-task-guide-aufgabenbot-open');
        Object.values(VIEW_MODE_BODY_CLASSES).forEach((classname) => document.body.classList.remove(classname));
    }
};

/**
 * Initialize the reactive Aufgabenchat widget.
 *
 * @param {number} cmid The course module id of the activity.
 */
export const init = async(cmid) => {
    const root = document.querySelector(`[data-region="aufgabenbot"][data-cmid="${cmid}"]`);
    if (!root || root.dataset.reactiveInitialised === '1') {
        return;
    }
    root.dataset.reactiveInitialised = '1';

    document.body.classList.add('local-ai-task-guide-aufgabenbot-active');
    window.localStorage.removeItem('local_ai_task_guide_aufgabenbot_view_mode');
    root.dataset.viewMode = 'window';

    const launcher = root.querySelector('[data-action="aufgabenbot-toggle"]');
    const closeButton = root.querySelector('[data-action="aufgabenbot-close"]');
    if (launcher) {
        launcher.addEventListener('click', () => togglePanel(root));
    }
    if (closeButton) {
        closeButton.addEventListener('click', () => togglePanel(root));
    }

    let state;
    try {
        state = await fetchMany([{
            methodname: 'local_ai_task_guide_get_initial_state',
            args: {cmid},
        }])[0];
    } catch {
        return;
    }

    const reactive = new Reactive({
        name: `local_ai_task_guide_reactive_${cmid}`,
        eventName: EVENT_NAME,
        eventDispatch,
        target: root,
        mutations,
        state: {
            config: {
                cmid,
                locked: state.locked,
                lockeduntil: state.lockeduntil,
                uploadmode: state.uploadmode,
                dailylimit: state.dailylimit,
                dailyused: state.dailyused,
                contextlength: state.contextlength,
                viewmode: root.dataset.viewMode || 'window',
            },
            messages: state.messages,
            sending: {active: false, lastMessage: ''},
            attachment: {datauri: '', attachmenttype: ''},
        },
    });

    new Chat({
        element: root,
        reactive,
    });

    new LockOverlay({
        element: root,
        reactive,
    });

    new Inputgate({
        element: root,
        reactive,
    });

    new Usageinfo({
        element: root,
        reactive,
    });

    new Viewmode({
        element: root,
        reactive,
    });
};
