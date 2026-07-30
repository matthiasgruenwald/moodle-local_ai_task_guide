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
 * Backup support for local_ai_task_guide (Issue #116).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backup the KI-Aufgabenhilfe data attached to a course (Kurseinstellung) and to
 * each activity (Aufgabenprofil, Unterrichts-Zusammenfassung, Bildverständnis-Check
 * and, with user data, the Aufgabenchats samt Nachrichten und Anhängen).
 *
 * Die Plenumsphase (locked/lockeduntil) wird bewusst nicht gesichert: ein
 * wiederhergestelltes Aufgabenprofil startet immer entsperrt. Der Profilstatus
 * (draft/active) wird gesichert. Anhänge leben im Dateibereich der Anhangablage
 * und werden über die Moodle-Backup-Mechanik mitgesichert, sobald die Nachricht,
 * zu der sie gehören, angemeldet ist.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_local_ai_task_guide_plugin extends backup_local_plugin {
    /**
     * Define the course-level structure: the Kurseinstellung.
     *
     * @return backup_plugin_element The plugin element attached to the course.
     */
    protected function define_course_plugin_structure() {
        $course = $this->get_plugin_element();
        $coursewrap = new backup_nested_element($this->get_recommended_name());
        $course->add_child($coursewrap);

        $coursesetting = new backup_nested_element('coursesetting', ['id'], [
            'courseid', 'enabled', 'usermodified', 'timecreated', 'timemodified',
        ]);
        $coursewrap->add_child($coursesetting);

        $coursesetting->set_source_table('local_ai_task_guide_course', ['courseid' => backup::VAR_COURSEID]);

        $coursesetting->annotate_ids('user', 'usermodified');

        return $course;
    }

    /**
     * Define the activity-level structure: Aufgabenprofil, Unterrichts-Zusammenfassung,
     * Bildverständnis-Check and (userinfo only) Aufgabenchats samt Nachrichten.
     *
     * @return backup_plugin_element The plugin element attached to the module.
     */
    protected function define_module_plugin_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $module = $this->get_plugin_element();
        $modulewrap = new backup_nested_element($this->get_recommended_name());
        $module->add_child($modulewrap);

        $profile = new backup_nested_element('profile', ['id'], [
            'cmid', 'status', 'prompt', 'title', 'icon', 'opener', 'summaryfocus',
            'uploadmode', 'usermodified', 'timecreated', 'timemodified',
        ]);
        $modulewrap->add_child($profile);

        $summary = new backup_nested_element('summary', ['id'], [
            'cmid', 'content', 'focus', 'usermodified', 'timecreated', 'timemodified',
        ]);
        $modulewrap->add_child($summary);

        $imagechecks = new backup_nested_element('imagechecks');
        $imagecheck = new backup_nested_element('imagecheck', ['id'], [
            'cmid', 'userid', 'texthash', 'imghashes', 'contexthash', 'diagnosis',
            'suggestions', 'status', 'revalidatedby', 'revalidatedtime', 'revalidatenote',
            'usermodified', 'timecreated', 'timemodified',
        ]);
        $modulewrap->add_child($imagechecks);
        $imagechecks->add_child($imagecheck);

        $conversations = new backup_nested_element('conversations');
        $conversation = new backup_nested_element('conversation', ['id'], [
            'cmid', 'userid', 'usermodified', 'timecreated', 'timemodified',
        ]);
        $messages = new backup_nested_element('messages');
        $message = new backup_nested_element('message', ['id'], [
            'conversationid', 'sender', 'message', 'attachment', 'attachmenttype',
            'usermodified', 'timecreated', 'timemodified',
        ]);
        $modulewrap->add_child($conversations);
        $conversations->add_child($conversation);
        $conversation->add_child($messages);
        $messages->add_child($message);

        $profile->set_source_table('local_ai_task_guide_profile', ['cmid' => backup::VAR_MODID]);
        $summary->set_source_table('local_ai_task_guide_summary', ['cmid' => backup::VAR_MODID]);
        $imagecheck->set_source_table('local_ai_task_guide_imgcheck', ['cmid' => backup::VAR_MODID]);

        if ($userinfo) {
            $conversation->set_source_table('local_ai_task_guide_conv', ['cmid' => backup::VAR_MODID]);
            $message->set_source_table('local_ai_task_guide_msg', ['conversationid' => backup::VAR_PARENTID], 'id ASC');
        }

        $profile->annotate_ids('user', 'usermodified');
        $summary->annotate_ids('user', 'usermodified');
        $imagecheck->annotate_ids('user', 'userid');
        $imagecheck->annotate_ids('user', 'revalidatedby');
        $imagecheck->annotate_ids('user', 'usermodified');
        $conversation->annotate_ids('user', 'userid');
        $conversation->annotate_ids('user', 'usermodified');
        $message->annotate_ids('user', 'usermodified');

        $message->annotate_files('local_ai_task_guide', 'attachment', 'id');

        return $module;
    }
}
