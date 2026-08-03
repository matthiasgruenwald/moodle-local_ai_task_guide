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
 * Message renderer: renders a single Aufgabenchat message through the shared
 * Mustache projection local_ai_task_guide/aufgabenbot_message.
 *
 * @module     local_ai_task_guide/components/message
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import 'core/copy_to_clipboard';
import Templates from 'core/templates';
import {notifyFilterContentUpdated} from 'core_filters/events';

const MESSAGE_TEMPLATE = 'local_ai_task_guide/aufgabenbot_message';

/**
 * Render a single message and append it to the given container.
 *
 * @param {Element} container The message list element to append to.
 * @param {object} message The message data ({id, sender, message, attachment}).
 * @param {string} copytitle Accessible label for the copy button.
 * @param {Element} [referenceNode] Optional node the message is inserted before (keeps a
 *        transient loading indicator at the bottom of the list).
 * @returns {Promise<void>}
 */
export const renderMessage = async(container, message, copytitle, referenceNode = null) => {
    const attachment = message.attachment ?? '';
    const context = {
        id: message.id ?? `${Date.now()}-${container.children.length}`,
        sender: message.sender,
        message: message.message,
        attachment,
        hasattachment: attachment !== '',
        isstudent: message.sender === 'student',
        isbot: message.sender === 'bot',
        copytitle,
    };
    const {html, js} = await Templates.renderForPromise(MESSAGE_TEMPLATE, context);
    const nodes = Templates.appendNodeContents(container, html, js);
    if (referenceNode !== null) {
        nodes.forEach((node) => container.insertBefore(node, referenceNode));
    }
    notifyFilterContentUpdated(nodes);
};
