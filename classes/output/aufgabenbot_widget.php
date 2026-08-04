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
use local_ai_task_guide\local\avatar_library;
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
 * The widget exports static chrome only (issue #151): identity, lang strings,
 * icon/avatar, upload-mode flags and the session-stable capability flags.
 * Nachrichten, Tageslimit, Plenumsphase-Lock und Kontextlänge kommen
 * ausschließlich aus dem Startzustand-Webservice {@see \local_ai_task_guide\external\get_initial_state}.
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
        global $DB;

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

        // Plenumsphase (issue #7): "Chat-Oberflaeche vollstaendig verdeckt, wie in
        // moo-gpt, kein Teil-Zugriff" — the template covers the whole panel with
        // an overlay carrying these texts; whether it is shown decides the
        // start-state webservice's lock status (issue #151).
        $data->lockedtitle = get_string('aufgabenbot_locked_title', 'local_ai_task_guide');
        $data->lockedmessage = get_string('aufgabenbot_locked_message', 'local_ai_task_guide');

        // Daily usage counter (issue #96, #95 follow-up): originally students only;
        // now also shown for teachers so they see the same footer info as aichat.
        // The element renders only for users allowed to chat; the values themselves
        // come from the start-state webservice (issue #151).
        $context = context_module::instance($this->cmid);
        $data->showusageinfo = has_capability('local/ai_task_guide:use', $context)
            || has_capability('local/ai_task_guide:manageprofile', $context);

        return $data;
    }
}
