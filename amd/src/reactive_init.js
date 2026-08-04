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
 * through the callExternalFunction adapter (Issue #152) and creates the
 * Reactive instance with the chat, lock-overlay, input-gate, usage-info,
 * view-mode and messages components. The messages component is registered
 * last: its stateReady renders the initial messages and then marks the widget
 * ready (Issue #146).
 *
 * @module     local_ai_task_guide/reactive_init
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {Reactive} from 'core/reactive';
import {dispatchEvent} from 'core/event_dispatcher';
import Chat from 'local_ai_task_guide/components/chat';
import Inputgate from 'local_ai_task_guide/components/inputgate';
import LockOverlay from 'local_ai_task_guide/components/lockoverlay';
import Message from 'local_ai_task_guide/components/message';
import Usageinfo from 'local_ai_task_guide/components/usageinfo';
import Viewmode from 'local_ai_task_guide/components/viewmode';
import mutations from 'local_ai_task_guide/mutations';
import {EVENT_NAME, SELECTORS, VIEW_MODE_BODY_CLASSES} from 'local_ai_task_guide/constants';
import {togglePanelVisibility} from 'local_ai_task_guide/panel_toggle';
import {callExternalFunction} from 'local_ai_task_guide/utils';

const eventDispatch = (detail, container) => {
    return dispatchEvent(EVENT_NAME, detail, container);
};

/**
 * Toggle the visibility of the chat panel (launcher open/close) via the shared
 * panel-toggle mechanism, plus the widget's body classes and input focus.
 *
 * @param {Element} root The widget root element.
 */
const togglePanel = (root) => {
    const launcher = root.querySelector(SELECTORS.TOGGLE);
    const panel = root.querySelector(SELECTORS.PANEL);
    const nowOpen = togglePanelVisibility(launcher, panel);

    if (nowOpen) {
        document.body.classList.add('local-ai-task-guide-aufgabenbot-open');
        Object.values(VIEW_MODE_BODY_CLASSES).forEach((classname) => document.body.classList.remove(classname));
        document.body.classList.add(VIEW_MODE_BODY_CLASSES[root.dataset.viewMode]);
        const input = root.querySelector(SELECTORS.INPUT);
        if (input) {
            input.focus();
        }
    } else {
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
    const root = document.querySelector(`${SELECTORS.ROOT}[data-cmid="${cmid}"]`);
    if (!root || root.dataset.reactiveInitialised === '1') {
        return;
    }
    root.dataset.reactiveInitialised = '1';

    document.body.classList.add('local-ai-task-guide-aufgabenbot-active');
    root.dataset.viewMode = 'window';

    const launcher = root.querySelector(SELECTORS.TOGGLE);
    const closeButton = root.querySelector(SELECTORS.CLOSE);
    if (launcher) {
        launcher.addEventListener('click', () => togglePanel(root));
    }
    if (closeButton) {
        closeButton.addEventListener('click', () => togglePanel(root));
    }

    // Silent error handling: without the initial state the widget degrades
    // invisibly — the page renders without the Aufgabenbot (Issue #152).
    const state = await callExternalFunction(
        'local_ai_task_guide_get_initial_state',
        {cmid},
        {silent: true}
    );
    if (state === null) {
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
                viewmode: root.dataset.viewMode,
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

    new Message({
        element: root,
        reactive,
    });
};
