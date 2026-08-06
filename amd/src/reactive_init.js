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
 * Reactive instance with the chat, attachment, context-length, lock-overlay,
 * input-gate, usage-info, view-mode and messages components (Issue #166). The
 * messages component is registered last: its stateReady renders the initial
 * messages and then marks the widget ready (Issue #146).
 *
 * The reactive state is the single truth of the widget (Issue #153): the panel
 * visibility is tracked in config.panelopen and the derived config.limitreached
 * is seeded once here; the launcher toggle only flips the panel's hidden state
 * and dispatches the setPanelOpen mutation, all body-class transitions are
 * owned by the viewmode component. The modal keyboard contract (focus trap,
 * Escape and focus restore) stays here with its launcher/panel lifecycle.
 *
 * Degraded path: when the initial-state webservice fails no Reactive instance
 * exists, but the launcher and close handlers are registered anyway — they
 * operate the (empty) panel purely through the DOM so the widget stays usable.
 *
 * @module     local_ai_task_guide/reactive_init
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {Reactive} from 'core/reactive';
import {dispatchEvent} from 'core/event_dispatcher';
import Attachment from 'local_ai_task_guide/components/attachment';
import Chat from 'local_ai_task_guide/components/chat';
import Contextlength from 'local_ai_task_guide/components/contextlength';
import Inputgate from 'local_ai_task_guide/components/inputgate';
import LockOverlay from 'local_ai_task_guide/components/lockoverlay';
import Message from 'local_ai_task_guide/components/message';
import Usageinfo from 'local_ai_task_guide/components/usageinfo';
import Viewmode from 'local_ai_task_guide/components/viewmode';
import mutations from 'local_ai_task_guide/mutations';
import {BODY_CLASS_ACTIVE, EVENT_NAME, SELECTORS, VIEW_MODES} from 'local_ai_task_guide/constants';
import {isLimitReached} from 'local_ai_task_guide/limit';
import {togglePanelVisibility} from 'local_ai_task_guide/panel_toggle';
import {callExternalFunction} from 'local_ai_task_guide/utils';

const eventDispatch = (detail, container) => {
    return dispatchEvent(EVENT_NAME, detail, container);
};

/**
 * Keep keyboard focus inside the open modal panel. The panel is rendered
 * statically, so this also covers the degraded path without a Reactive state.
 * Listen in window capture so Bootstrap's document-capture handler cannot stop
 * Escape before this panel's handler receives it. Escape closes every open
 * panel even when focus was moved outside it; Tab remains scoped to the panel.
 *
 * @param {Element} root The widget root element.
 * @param {Function} closePanel Closes the panel and restores launcher focus.
 */
const wireModalKeyboard = (root, closePanel) => {
    const panel = root.querySelector(SELECTORS.PANEL);
    const ownerDocument = panel.ownerDocument;
    const ownerWindow = ownerDocument.defaultView;
    if (!ownerWindow) {
        return;
    }
    ownerWindow.addEventListener('keydown', event => {
        if (panel.hasAttribute('hidden')) {
            return;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            closePanel();
            return;
        }
        if (!panel.contains(event.target)) {
            return;
        }
        if (event.key !== 'Tab') {
            return;
        }
        const selector = [
            'a[href]', 'button:not([disabled])', 'input:not([disabled])',
            'select:not([disabled])', 'textarea:not([disabled])', '[tabindex]:not([tabindex="-1"])',
        ].join(', ');
        const focusable = Array.from(panel.querySelectorAll(selector)).filter(
            element => element.getClientRects().length > 0
        );
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (!first) {
            return;
        }
        if (event.shiftKey && ownerDocument.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && ownerDocument.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }, true);
};

/**
 * Toggle the visibility of the chat panel (launcher open/close) via the shared
 * panel-toggle mechanism, track it in the reactive state and focus the input on
 * open, or restore it to the launcher on close. The body classes follow
 * through the viewmode component's panelopen watcher (Issue #153).
 *
 * @param {Element} root The widget root element.
 * @param {Reactive} reactive The widget's Reactive instance.
 */
const togglePanel = (root, reactive) => {
    const launcher = root.querySelector(SELECTORS.TOGGLE);
    const panel = root.querySelector(SELECTORS.PANEL);
    const nowOpen = togglePanelVisibility(launcher, panel);
    reactive.dispatch('setPanelOpen', nowOpen);

    if (nowOpen) {
        const input = root.querySelector(SELECTORS.INPUT);
        if (input) {
            input.focus();
        }
    } else {
        launcher.focus();
    }
};

/**
 * Close the reactive panel deterministically instead of deriving its next state
 * from the DOM. This is required for Escape, whose event can follow another
 * panel interaction.
 *
 * @param {Element} root The widget root element.
 * @param {Reactive} reactive The widget's Reactive instance.
 */
const closePanel = (root, reactive) => {
    const launcher = root.querySelector(SELECTORS.TOGGLE);
    const panel = root.querySelector(SELECTORS.PANEL);
    panel.setAttribute('hidden', '');
    launcher.setAttribute('aria-expanded', 'false');
    reactive.dispatch('setPanelOpen', false);
    launcher.focus();
};

/**
 * Toggle the panel on the degraded path (initial-state webservice failure):
 * no Reactive instance exists, so the toggle stays purely DOM-based — the
 * shared panel-toggle mechanism flips hidden/aria-expanded and the viewmode
 * module's body-class helper keeps the panel positioned. Without the state
 * there is no input gate either, but the modal keyboard contract remains.
 *
 * @param {Element} root The widget root element.
 */
const togglePanelDegraded = (root) => {
    const launcher = root.querySelector(SELECTORS.TOGGLE);
    const panel = root.querySelector(SELECTORS.PANEL);
    const nowOpen = togglePanelVisibility(launcher, panel);
    Viewmode.applyPanelBodyClasses(nowOpen);
    if (nowOpen) {
        const input = root.querySelector(SELECTORS.INPUT);
        if (input) {
            input.focus();
        }
    } else {
        launcher.focus();
    }
};

/**
 * Close the degraded panel deterministically while preserving its local body
 * class projection.
 *
 * @param {Element} root The widget root element.
 */
const closePanelDegraded = (root) => {
    const launcher = root.querySelector(SELECTORS.TOGGLE);
    const panel = root.querySelector(SELECTORS.PANEL);
    panel.setAttribute('hidden', '');
    launcher.setAttribute('aria-expanded', 'false');
    Viewmode.applyPanelBodyClasses(false);
    launcher.focus();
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

    document.body.classList.add(BODY_CLASS_ACTIVE);

    // Silent error handling: without the initial state there is no AI chat,
    // but the launcher keeps working — the handler toggles the empty panel
    // purely through the DOM (Issue #152 degraded path).
    const state = await callExternalFunction(
        'local_ai_task_guide_get_initial_state',
        {cmid},
        {silent: true}
    );
    if (state === null) {
        const launcher = root.querySelector(SELECTORS.TOGGLE);
        const closeButton = root.querySelector(SELECTORS.CLOSE);
        if (launcher) {
            launcher.addEventListener('click', () => togglePanelDegraded(root));
        }
        if (closeButton) {
            closeButton.addEventListener('click', () => closePanelDegraded(root));
        }
        wireModalKeyboard(root, () => closePanelDegraded(root));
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
                limitreached: isLimitReached(state.dailyused, state.dailylimit),
                contextlength: state.contextlength,
                viewmode: VIEW_MODES[0],
                panelopen: false,
            },
            messages: state.messages,
            sending: {active: false, lastMessage: ''},
            attachment: {datauri: '', attachmenttype: ''},
        },
    });

    const launcher = root.querySelector(SELECTORS.TOGGLE);
    const closeButton = root.querySelector(SELECTORS.CLOSE);
    if (launcher) {
        launcher.addEventListener('click', () => togglePanel(root, reactive));
    }
    if (closeButton) {
        closeButton.addEventListener('click', () => closePanel(root, reactive));
    }
    wireModalKeyboard(root, () => closePanel(root, reactive));

    new Chat({
        element: root,
        reactive,
    });

    new Attachment({
        element: root,
        reactive,
    });

    new Contextlength({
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
