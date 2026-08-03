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
 * Exportable template data for the Aufgabenbot launcher/chat widget.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use context_module;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\local\avatar_library;
use local_ai_task_guide\message;
use renderable;
use templatable;
use stdClass;

/**
 * aufgabenbot_widget: exportable template data for the Aufgabenbot launcher/chat widget.
 *
 * Eigene visuelle Identitaet aus dem Aufgabenprofil (Titel/Icon/Hinweiszeile),
 * "visuell unterscheidbar von block_ai_chat" — Issue #3 acceptance criteria and
 * PRD user story 12. Falls back to plugin defaults when the teacher left
 * title/opener empty, since both fields are optional even on an active profile.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aufgabenbot_widget implements renderable, templatable {
    /**
     * Create the widget.
     *
     * @param int $cmid The course module id.
     * @param aufgabenprofil $profile The active Aufgabenprofil.
     */
    public function __construct(
        /** @var int The course module id this widget belongs to. */
        private readonly int $cmid,
        /** @var aufgabenprofil The active Aufgabenprofil providing display identity. */
        private readonly aufgabenprofil $profile
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): stdClass {
        global $DB, $USER;

        $title = trim((string) $this->profile->get('title'));
        $hint = trim((string) $this->profile->get('opener'));
        $icon = trim((string) $this->profile->get('icon'));
        $uploadmode = (string) $this->profile->get('uploadmode');

        $data = new stdClass();
        $data->cmid = $this->cmid;
        $data->title = $title !== '' ? $title : get_string('aufgabenbot_defaulttitle', 'local_ai_task_guide');
        $data->hint = $hint !== '' ? $hint : get_string('aufgabenbot_defaulthint', 'local_ai_task_guide');
        $data->icon = $icon !== '' ? $icon : null;
        $data->iconurl = avatar_library::get_url($icon, $output)->out(false);
        $data->opentitle = get_string('aufgabenbot_opentitle', 'local_ai_task_guide');
        $data->closetitle = get_string('aufgabenbot_close', 'local_ai_task_guide');
        $data->sendtitle = get_string('aufgabenbot_send', 'local_ai_task_guide');
        $data->copytitle = get_string('aufgabenbot_copy', 'local_ai_task_guide');
        $data->actionstitle = get_string('aufgabenbot_actions', 'local_ai_task_guide');
        $data->newchat = get_string('aufgabenbot_newchat', 'local_ai_task_guide');
        $data->history = get_string('aufgabenbot_history', 'local_ai_task_guide');
        $data->contextlengthtitle = get_string('aufgabenbot_contextlength', 'local_ai_task_guide');
        $data->contextlengthhelp = get_string('aufgabenbot_contextlength_help', 'local_ai_task_guide');
        $data->contextlengthmessages = get_string('aufgabenbot_contextlength_messages', 'local_ai_task_guide');
        $data->canmanagecontext = $DB->record_exists('course_modules', ['id' => $this->cmid])
            && has_capability('local/ai_task_guide:manageprofile', context_module::instance($this->cmid));
        $data->contextlength = 8;
        $data->viewstitle = get_string('aufgabenbot_views', 'local_ai_task_guide');
        $data->viewwindow = get_string('aufgabenbot_view_window', 'local_ai_task_guide');
        $data->viewopenfull = get_string('aufgabenbot_view_openfull', 'local_ai_task_guide');
        $data->viewdockright = get_string('aufgabenbot_view_dockright', 'local_ai_task_guide');
        $data->viewdockleft = get_string('aufgabenbot_view_dockleft', 'local_ai_task_guide');
        $data->messageplaceholder = get_string('aufgabenbot_messageplaceholder', 'local_ai_task_guide');
        $data->uploadmode = $uploadmode;
        $data->showupload = $uploadmode !== aufgabenprofil::UPLOADMODE_OFF;
        $data->uploadaccept = $uploadmode === aufgabenprofil::UPLOADMODE_FILES ? 'image/*,application/pdf' : 'image/*';
        $data->uploadtitle = $uploadmode === aufgabenprofil::UPLOADMODE_FILES
            ? get_string('aufgabenbot_upload_title_files', 'local_ai_task_guide')
            : get_string('aufgabenbot_upload_title_images', 'local_ai_task_guide');
        $data->uploadallowspdf = $uploadmode === aufgabenprofil::UPLOADMODE_FILES;
        $data->attachmentremovetitle = get_string('aufgabenbot_attachment_remove', 'local_ai_task_guide');
        $data->messages = $this->export_messages((int) $USER->id);

        // Plenumsphase (issue #7): "Chat-Oberflaeche vollstaendig verdeckt, wie in
        // moo-gpt, kein Teil-Zugriff" — the template covers the whole panel with
        // an overlay carrying these texts, concealing any messages already
        // rendered into it during this session, not just blocking new input.
        $data->locked = $this->profile->is_locked();
        $data->lockedtitle = get_string('aufgabenbot_locked_title', 'local_ai_task_guide');
        $data->lockedmessage = get_string('aufgabenbot_locked_message', 'local_ai_task_guide');

        // Daily usage counter (issue #96, #95 follow-up): originally students only;
        // now also shown for teachers so they see the same footer info as aichat.
        $context = context_module::instance($this->cmid);
        $data->showusageinfo = has_capability('local/ai_task_guide:use', $context)
            || has_capability('local/ai_task_guide:manageprofile', $context);
        if ($data->showusageinfo) {
            $midnight = usergetmidnight(time());
            $dailylimit = (int) (get_config('local_ai_task_guide', 'daily_limit') ?: 10);
            $dailyused = (int) $DB->count_records_sql(
                "SELECT COUNT(*)
                   FROM {local_ai_task_guide_msg} m
                   JOIN {local_ai_task_guide_conv} c ON c.id = m.conversationid
                  WHERE c.userid = :userid
                    AND m.sender = :sender
                    AND m.timecreated >= :midnight",
                ['userid' => $USER->id, 'sender' => \local_ai_task_guide\message::SENDER_STUDENT, 'midnight' => $midnight]
            );
            $data->dailyused = $dailyused;
            $data->dailylimit = $dailylimit;
            $data->usageinfo = get_string(
                'aufgabenbot_usage_info',
                'local_ai_task_guide',
                (object) ['used' => $dailyused, 'limit' => $dailylimit]
            );
        } else {
            $data->dailyused = 0;
            $data->dailylimit = 0;
            $data->usageinfo = '';
        }

        return $data;
    }

    /**
     * Export persisted messages for the current user's conversation, oldest first.
     *
     * The conversion comes from the canonical exporter {@see message::export()}
     * (issue #142); mapping it into the widget's own template data shape
     * (hasattachment/isstudent/isbot projection flags) stays the widget's
     * responsibility at its own boundary.
     *
     * @param int $userid The current Moodle user id.
     * @return stdClass[] Message template data.
     */
    private function export_messages(int $userid): array {
        $conversation = conversation::get_for_cmid_and_user($this->cmid, $userid);
        if ($conversation === null) {
            return [];
        }

        $context = context_module::instance($this->cmid);

        return array_map(function (message $message) use ($context): stdClass {
            $exported = $message->export($context);

            $data = new stdClass();
            $data->id = $exported['id'];
            $data->sender = $exported['sender'];
            $data->message = $exported['message'];
            $data->attachment = $exported['attachment'];
            $data->hasattachment = $exported['attachment'] !== '';
            $data->isstudent = $exported['sender'] === message::SENDER_STUDENT;
            $data->isbot = $exported['sender'] === message::SENDER_BOT;

            return $data;
        }, message::get_for_conversation((int) $conversation->get('id')));
    }
}
