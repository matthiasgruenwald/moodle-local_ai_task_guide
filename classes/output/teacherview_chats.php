<?php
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
 * Exportable template data for the Lehreransicht's Schuelerchats tab.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\message;
use renderable;
use templatable;
use stdClass;

defined('MOODLE_INTERNAL') || die();

/**
 * teacherview_chats: exportable template data for "Schuelerchats gruppiert nach Schueler".
 *
 * Renders the groups resolved by {@see \local_ai_task_guide\local\schuelerchat_overview}
 * for display — text, image and PDF-as-image messages alike (Issue #6 acceptance
 * criterion: "inkl. aller Nachrichtentypen").
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teacherview_chats implements renderable, templatable {

    /**
     * Create the exportable.
     *
     * @param stdClass[] $groups Schuelerchat groups, see {@see schuelerchat_overview::for_cmid()}.
     */
    public function __construct(
        /** @var stdClass[] The Schuelerchat groups to display. */
        private readonly array $groups
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): stdClass {
        $data = new stdClass();
        $data->hasgroups = !empty($this->groups);
        $data->emptylabel = get_string('teacherview_chats_empty', 'local_ai_task_guide');
        $data->groups = array_map([$this, 'export_group'], $this->groups);

        return $data;
    }

    /**
     * Export a single Schuelerchat group (one student's conversation).
     *
     * @param stdClass $group `{user, conversation, messages}`, see {@see schuelerchat_overview::for_cmid()}.
     * @return stdClass The exported group.
     */
    private function export_group(stdClass $group): stdClass {
        $data = new stdClass();
        $data->studentname = fullname($group->user);
        $data->messagecount = get_string('teacherview_chats_messagecount', 'local_ai_task_guide', count($group->messages));
        $data->messages = array_map([$this, 'export_message'], $group->messages);

        return $data;
    }

    /**
     * Export a single message, including its attachment if present.
     *
     * @param message $message The message to export.
     * @return stdClass The exported message.
     */
    private function export_message(message $message): stdClass {
        $isbot = $message->get('sender') === message::SENDER_BOT;

        $data = new stdClass();
        $data->isbot = $isbot;
        $data->senderlabel = $isbot
            ? get_string('aufgabenbot_turnlabel_bot', 'local_ai_task_guide')
            : get_string('aufgabenbot_turnlabel_student', 'local_ai_task_guide');
        $data->text = $message->get('message');

        $attachmenttype = (string) $message->get('attachmenttype');
        $data->hasattachment = $attachmenttype !== '';
        if ($data->hasattachment) {
            $data->attachment = (string) $message->get('attachment');
            $data->attachmentlabel = $attachmenttype === message::ATTACHMENTTYPE_PDF
                ? get_string('aufgabenbot_attachment_label_pdf', 'local_ai_task_guide')
                : get_string('aufgabenbot_attachment_label_image', 'local_ai_task_guide');
        }

        return $data;
    }
}
