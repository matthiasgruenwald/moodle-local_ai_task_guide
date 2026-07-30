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
 * Restore support for local_ai_task_guide (Issue #116).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restore the KI-Aufgabenhilfe data into the new course and its new course modules.
 *
 * Die Neuzuordnung der Kursmodul-Kennung und der Personen läuft ausschließlich
 * über die Moodle-Restore-Zuordnung (mapping/ids), kein eigener Zuordnungscode.
 * Findet sich zu einer Person keine Zuordnung, wird ihr Aufgabenchat übersprungen
 * (nicht einer falschen Person zugeordnet). Ein wiederhergestelltes Aufgabenprofil
 * startet immer entsperrt — die Plenumsphase wurde nicht gesichert.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_ai_task_guide_plugin extends restore_local_plugin {
    /**
     * Define the course-level restore paths.
     *
     * @return restore_path_element[] The paths handled at course level.
     */
    protected function define_course_plugin_structure() {
        $paths = [];
        $paths[] = new restore_path_element(
            $this->get_namefor('coursesetting'),
            $this->get_pathfor('/coursesetting')
        );

        return $paths;
    }

    /**
     * Define the activity-level restore paths.
     *
     * @return restore_path_element[] The paths handled at module level.
     */
    protected function define_module_plugin_structure() {
        $paths = [];
        $paths[] = new restore_path_element(
            $this->get_namefor('profile'),
            $this->get_pathfor('/profile')
        );
        $paths[] = new restore_path_element(
            $this->get_namefor('summary'),
            $this->get_pathfor('/summary')
        );
        $paths[] = new restore_path_element(
            $this->get_namefor('imagecheck'),
            $this->get_pathfor('/imagechecks/imagecheck')
        );
        $paths[] = new restore_path_element(
            $this->get_namefor('conversation'),
            $this->get_pathfor('/conversations/conversation')
        );
        $paths[] = new restore_path_element(
            $this->get_namefor('message'),
            $this->get_pathfor('/conversations/conversation/messages/message')
        );

        return $paths;
    }

    /**
     * Restore the Kurseinstellung into the new course.
     *
     * @param array|object $data The backed-up coursesetting record.
     * @return void
     */
    public function process_local_ai_task_guide_coursesetting($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;

        $data->courseid = $this->get_task()->get_courseid();
        if ($DB->record_exists('local_ai_task_guide_course', ['courseid' => $data->courseid])) {
            return;
        }

        $data->usermodified = $this->get_mappingid('user', $data->usermodified, $data->usermodified);

        $newitemid = $DB->insert_record('local_ai_task_guide_course', $data);
        $this->set_mapping($this->get_namefor('coursesetting'), $oldid, $newitemid);
    }

    /**
     * Restore the Aufgabenprofil onto the new course module, always unlocked.
     *
     * @param array|object $data The backed-up profile record (without Plenumsphase).
     * @return void
     */
    public function process_local_ai_task_guide_profile($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;

        $data->cmid = $this->get_task()->get_moduleid();
        if ($DB->record_exists('local_ai_task_guide_profile', ['cmid' => $data->cmid])) {
            return;
        }

        $data->usermodified = $this->get_mappingid('user', $data->usermodified, $data->usermodified);

        $newitemid = $DB->insert_record('local_ai_task_guide_profile', $data);
        $this->set_mapping($this->get_namefor('profile'), $oldid, $newitemid);
    }

    /**
     * Restore the Unterrichts-Zusammenfassung onto the new course module.
     *
     * @param array|object $data The backed-up summary record.
     * @return void
     */
    public function process_local_ai_task_guide_summary($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;

        $data->cmid = $this->get_task()->get_moduleid();
        if ($DB->record_exists('local_ai_task_guide_summary', ['cmid' => $data->cmid])) {
            return;
        }

        $data->usermodified = $this->get_mappingid('user', $data->usermodified, $data->usermodified);

        $newitemid = $DB->insert_record('local_ai_task_guide_summary', $data);
        $this->set_mapping($this->get_namefor('summary'), $oldid, $newitemid);
    }

    /**
     * Restore a Bildverständnis-Check onto the new course module.
     *
     * @param array|object $data The backed-up image check record.
     * @return void
     */
    public function process_local_ai_task_guide_imagecheck($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;

        $data->cmid = $this->get_task()->get_moduleid();
        $data->userid = $this->get_mappingid('user', $data->userid, $data->userid);
        if (!empty($data->revalidatedby)) {
            $data->revalidatedby = $this->get_mappingid('user', $data->revalidatedby, $data->revalidatedby);
        }
        $data->usermodified = $this->get_mappingid('user', $data->usermodified, $data->usermodified);

        $newitemid = $DB->insert_record('local_ai_task_guide_imgcheck', $data);
        $this->set_mapping($this->get_namefor('imagecheck'), $oldid, $newitemid);
    }

    /**
     * Restore one Aufgabenchat onto the new course module.
     *
     * A person without a restore mapping is skipped entirely — the chat is never
     * attributed to a wrong person. Skipping here also cascades to the messages,
     * whose parent mapping then resolves to nothing.
     *
     * @param array|object $data The backed-up conversation record.
     * @return void
     */
    public function process_local_ai_task_guide_conversation($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;

        $newuserid = $this->get_mappingid('user', $data->userid);
        if (!$newuserid) {
            return;
        }

        $data->cmid = $this->get_task()->get_moduleid();
        $data->userid = $newuserid;
        $data->usermodified = $this->get_mappingid('user', $data->usermodified, $data->usermodified);

        $newitemid = $DB->insert_record('local_ai_task_guide_conv', $data);
        $this->set_mapping($this->get_namefor('conversation'), $oldid, $newitemid);
    }

    /**
     * Restore one message into its (already restored) conversation.
     *
     * Messages of a skipped conversation are skipped too: the conversation mapping is
     * keyed by the old conversation id, so a conversation that was never inserted (no
     * person mapping) resolves to nothing here. get_mappingid (nicht get_new_parentid)
     * ist entscheidend, da es nach der alten ID fragt und nicht nach dem zuletzt
     * wiederhergestellten Datensatz.
     *
     * @param array|object $data The backed-up message record.
     * @return void
     */
    public function process_local_ai_task_guide_message($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;

        $newconversationid = $this->get_mappingid($this->get_namefor('conversation'), $data->conversationid);
        if (!$newconversationid) {
            return;
        }

        $data->conversationid = $newconversationid;
        $data->usermodified = $this->get_mappingid('user', $data->usermodified, $data->usermodified);

        $newitemid = $DB->insert_record('local_ai_task_guide_msg', $data);
        $this->set_mapping($this->get_namefor('message'), $oldid, $newitemid, true);
    }

    /**
     * Restore the attachment files of the messages once the whole activity is in place.
     *
     * Läuft als after_restore (nicht after_execute): Das Plugin hängt am Module-Step
     * (module.xml), aber die alte Kontext-ID des Moduls setzt Moodle erst im darauf
     * folgenden Activity-Step. Erst hier sind daher sowohl die alte Kontext-ID als auch
     * das Kontext-Mapping bekannt, die add_related_files braucht. Die Nachrichten-Mappings
     * entstanden bereits im Module-Step (ohne bekannte alte Kontext-ID), deshalb wird ihr
     * parentitemid hier auf die alte Kontext-ID nachgezogen, damit das Datei-Matching greift.
     *
     * @return void
     */
    protected function after_restore_module() {
        global $DB;

        $oldcontextid = $this->get_task()->get_old_contextid();
        if ($oldcontextid) {
            $DB->set_field('backup_ids_temp', 'parentitemid', $oldcontextid, [
                'backupid' => $this->get_restoreid(),
                'itemname' => $this->get_namefor('message'),
            ]);
        }

        $this->add_related_files('local_ai_task_guide', 'attachment', $this->get_namefor('message'));
    }
}
