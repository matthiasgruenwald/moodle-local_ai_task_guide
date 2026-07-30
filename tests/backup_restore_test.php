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
 * Backup and restore tests for local_ai_task_guide (Issue #116).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

use backup;
use backup_controller;
use backup_setting;
use context_module;
use local_ai_task_guide\local\anhangablage;
use restore_controller;
use restore_dbops;

/**
 * Tests that the KI-Aufgabenhilfe data survives backup, restore, duplication and import.
 *
 * @covers \backup_local_ai_task_guide_plugin
 * @covers \restore_local_ai_task_guide_plugin
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Reset and act as admin for every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * A minimal PNG data URI used as the attachment payload.
     *
     * @return string
     */
    private function image_data_uri(): string {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgAAIAAAUAAen63NgAAAAASUVORK5CYII=';
    }

    /**
     * Create a course with one page activity and return both.
     *
     * @return array{course: \stdClass, page: \stdClass}
     */
    private function create_course_with_page(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        return ['course' => $course, 'page' => $page];
    }

    /**
     * Return the cmid of the (single) page activity in a course.
     *
     * @param int $courseid The course id.
     * @return int The page course module id.
     */
    private function page_cmid(int $courseid): int {
        global $DB;
        $modid = $DB->get_field('modules', 'id', ['name' => 'page']);
        $cm = $DB->get_record('course_modules', ['course' => $courseid, 'module' => $modid], '*', MUST_EXIST);

        return (int) $cm->id;
    }

    /**
     * Back a course up and restore it into a brand new course.
     *
     * @param \stdClass $srccourse The course to back up.
     * @param bool $users Whether to include user data (the Moodle "Nutzerdaten einbeziehen" switch).
     * @return int The id of the restored course.
     */
    private function backup_and_restore(\stdClass $srccourse, bool $users): int {
        global $USER, $CFG;

        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        $CFG->backup_file_logger_level = backup::LOG_NONE;

        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $srccourse->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id
        );
        $setting = $bc->get_plan()->get_setting('users');
        $setting->set_status(backup_setting::NOT_LOCKED);
        $setting->set_value($users);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourseid = restore_dbops::create_new_course(
            $srccourse->fullname,
            $srccourse->shortname . '_2',
            $srccourse->category
        );
        $rc = new restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $rsetting = $rc->get_plan()->get_setting('users');
        $rsetting->set_status(backup_setting::NOT_LOCKED);
        $rsetting->set_value($users);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        return $newcourseid;
    }

    /**
     * AC: Kurs sichern und in einen neuen Kurs wiederherstellen — Aufgabenprofil und
     * Kurseinstellung sind vorhanden und der neuen Kursmodul-Kennung zugeordnet.
     */
    public function test_profile_and_coursesetting_are_restored_onto_the_new_cmid(): void {
        ['course' => $course, 'page' => $page] = $this->create_course_with_page();
        $oldcmid = (int) $page->cmid;

        kurseinstellung::set_enabled_for_course((int) $course->id, true);
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $oldcmid,
            'status' => aufgabenprofil::STATUS_ACTIVE,
            'prompt' => 'Erklaere den Satz des Pythagoras.',
            'title' => 'Mathe-Bot',
            'uploadmode' => aufgabenprofil::UPLOADMODE_IMAGES,
        ]);
        $profile->create();

        $newcourseid = $this->backup_and_restore($course, true);
        $newcmid = $this->page_cmid($newcourseid);
        $this->assertNotSame($oldcmid, $newcmid);

        $this->assertTrue(kurseinstellung::is_enabled_for_course($newcourseid));

        $restored = aufgabenprofil::get_for_cmid($newcmid);
        $this->assertNotNull($restored);
        $this->assertSame($newcmid, (int) $restored->get('cmid'));
        $this->assertSame('Erklaere den Satz des Pythagoras.', $restored->get('prompt'));
        $this->assertSame('Mathe-Bot', $restored->get('title'));
        $this->assertSame(aufgabenprofil::UPLOADMODE_IMAGES, $restored->get('uploadmode'));
    }

    /**
     * AC: Ein aktives Aufgabenprofil ist nach dem Wiederherstellen weiterhin aktiv.
     */
    public function test_active_profile_stays_active_after_restore(): void {
        ['course' => $course, 'page' => $page] = $this->create_course_with_page();
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => (int) $page->cmid,
            'status' => aufgabenprofil::STATUS_ACTIVE,
            'prompt' => 'Ein nicht-leerer Prompt.',
        ]);
        $profile->create();

        $newcourseid = $this->backup_and_restore($course, true);
        $restored = aufgabenprofil::get_for_cmid($this->page_cmid($newcourseid));

        $this->assertNotNull($restored);
        $this->assertTrue($restored->is_active());
    }

    /**
     * AC: Eine wiederhergestellte Aktivität ist nie in Plenumsphase — die Plenumsphase
     * wird nicht gesichert, ein gesperrtes Profil startet entsperrt.
     */
    public function test_restored_profile_is_never_in_plenumsphase(): void {
        ['course' => $course, 'page' => $page] = $this->create_course_with_page();
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => (int) $page->cmid,
            'status' => aufgabenprofil::STATUS_ACTIVE,
            'prompt' => 'Ein nicht-leerer Prompt.',
        ]);
        $profile->create();
        $profile->lock(30);
        $this->assertTrue($profile->is_locked());

        $newcourseid = $this->backup_and_restore($course, true);
        $restored = aufgabenprofil::get_for_cmid($this->page_cmid($newcourseid));

        $this->assertNotNull($restored);
        $this->assertFalse((bool) $restored->get('locked'));
        $this->assertSame(0, (int) $restored->get('lockeduntil'));
        $this->assertFalse($restored->is_locked());
    }

    /**
     * AC: Wiederherstellen ohne Nutzerdaten — im Zielkurs existieren keine Aufgabenchats,
     * das Aufgabenprofil (Konfiguration) ist trotzdem vorhanden.
     */
    public function test_restore_without_userdata_has_no_conversations(): void {
        global $DB;
        ['course' => $course, 'page' => $page] = $this->create_course_with_page();
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid, 'status' => aufgabenprofil::STATUS_ACTIVE, 'prompt' => 'Prompt.',
        ]);
        $profile->create();
        $conv = conversation::get_or_create_for_cmid_and_user($cmid, (int) $student->id);
        $message = new message(0, (object) [
            'conversationid' => $conv->get('id'), 'sender' => message::SENDER_STUDENT, 'message' => 'Hallo?',
        ]);
        $message->create();

        $newcourseid = $this->backup_and_restore($course, false);
        $newcmid = $this->page_cmid($newcourseid);

        $this->assertSame(0, $DB->count_records('local_ai_task_guide_conv', ['cmid' => $newcmid]));
        $this->assertNotNull(aufgabenprofil::get_for_cmid($newcmid));
    }

    /**
     * AC: Wiederherstellen mit Nutzerdaten — Aufgabenchats samt Nachrichten sind vorhanden
     * und der richtigen Person zugeordnet.
     */
    public function test_restore_with_userdata_restores_conversations_and_messages_to_the_right_person(): void {
        global $DB;
        ['course' => $course, 'page' => $page] = $this->create_course_with_page();
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $conv = conversation::get_or_create_for_cmid_and_user($cmid, (int) $student->id);
        foreach (['Erste Frage.', 'Zweite Frage.'] as $text) {
            $message = new message(0, (object) [
                'conversationid' => $conv->get('id'), 'sender' => message::SENDER_STUDENT, 'message' => $text,
            ]);
            $message->create();
        }

        $newcourseid = $this->backup_and_restore($course, true);
        $newcmid = $this->page_cmid($newcourseid);

        $convs = $DB->get_records('local_ai_task_guide_conv', ['cmid' => $newcmid]);
        $this->assertCount(1, $convs);
        $restoredconv = reset($convs);
        $this->assertSame((int) $student->id, (int) $restoredconv->userid);

        $messages = $DB->get_records('local_ai_task_guide_msg', ['conversationid' => $restoredconv->id], 'id ASC');
        $this->assertCount(2, $messages);
        $this->assertSame(['Erste Frage.', 'Zweite Frage.'], array_values(array_column($messages, 'message')));
    }

    /**
     * AC: Der Anhang einer wiederhergestellten Nachricht ist abrufbar — bit-identisch über
     * den Dateibereich der Anhangablage im neuen Modul-Kontext.
     */
    public function test_restored_message_attachment_is_retrievable(): void {
        global $DB;
        ['course' => $course, 'page' => $page] = $this->create_course_with_page();
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $datauri = $this->image_data_uri();

        $conv = conversation::get_or_create_for_cmid_and_user($cmid, (int) $student->id);
        $message = new message(0, (object) [
            'conversationid' => $conv->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Was zeigt dieses Bild?',
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);
        $message->create();
        anhangablage::store($datauri, context_module::instance($cmid), (int) $message->get('id'));

        $newcourseid = $this->backup_and_restore($course, true);
        $newcmid = $this->page_cmid($newcourseid);

        $restoredconvs = $DB->get_records('local_ai_task_guide_conv', ['cmid' => $newcmid]);
        $restoredconv = reset($restoredconvs);
        $this->assertNotFalse($restoredconv);
        $restoredmessages = $DB->get_records('local_ai_task_guide_msg', ['conversationid' => $restoredconv->id]);
        $this->assertCount(1, $restoredmessages);
        $restoredmessage = new message((int) reset($restoredmessages)->id);

        $this->assertSame(message::ATTACHMENTTYPE_IMAGE, $restoredmessage->get('attachmenttype'));
        $this->assertSame($datauri, anhangablage::data_uri_for_message($restoredmessage));
    }

    /**
     * AC: Unterrichts-Zusammenfassung und Bildverständnis-Check werden mit Zeitstempel und
     * Urheberin wiederhergestellt.
     */
    public function test_summary_and_imagecheck_are_restored_with_timestamp_and_creator(): void {
        global $DB;
        ['course' => $course, 'page' => $page] = $this->create_course_with_page();
        $cmid = (int) $page->cmid;
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $this->setUser($teacher);

        summary::store_for_cmid($cmid, 'Die Klasse hat den Stoff verstanden.', 'Fokus auf Schuelerfragen');
        image_check::store_for_cmid(
            $cmid,
            (int) $teacher->id,
            str_repeat('a', 40),
            '["' . str_repeat('b', 40) . '"]',
            str_repeat('c', 40),
            'Die Bilder passen zur Aufgabe.',
            '["Tipp eins"]'
        );
        $oldsummary = summary::get_for_cmid($cmid);
        $oldcheck = image_check::get_for_cmid($cmid);

        $this->setAdminUser();
        $newcourseid = $this->backup_and_restore($course, true);
        $newcmid = $this->page_cmid($newcourseid);

        $restoredsummary = summary::get_for_cmid($newcmid);
        $this->assertNotNull($restoredsummary);
        $this->assertSame('Die Klasse hat den Stoff verstanden.', $restoredsummary->get('content'));
        $this->assertSame('Fokus auf Schuelerfragen', $restoredsummary->get('focus'));
        $this->assertSame((int) $teacher->id, (int) $restoredsummary->get('usermodified'));
        $this->assertSame((int) $oldsummary->get('timecreated'), (int) $restoredsummary->get('timecreated'));

        $restoredcheck = image_check::get_for_cmid($newcmid);
        $this->assertNotNull($restoredcheck);
        $this->assertSame('Die Bilder passen zur Aufgabe.', $restoredcheck->get('diagnosis'));
        $this->assertSame((int) $teacher->id, (int) $restoredcheck->get('userid'));
        $this->assertSame(str_repeat('c', 40), $restoredcheck->get('contexthash'));
        $this->assertSame((int) $oldcheck->get('timecreated'), (int) $restoredcheck->get('timecreated'));
        $this->assertSame(1, $DB->count_records('local_ai_task_guide_imgcheck', ['cmid' => $newcmid]));
    }

    /**
     * AC: Eine Person ohne Zuordnung führt zum Überspringen ihres Aufgabenchats, nicht zu
     * einer Fehlzuordnung — der Chat einer nicht zugeordneten Person verschwindet, der Chat
     * einer zugeordneten Person bleibt korrekt erhalten.
     */
    public function test_conversation_without_user_mapping_is_skipped_not_misattributed(): void {
        global $DB;
        ['course' => $course, 'page' => $page] = $this->create_course_with_page();
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $realconv = conversation::get_or_create_for_cmid_and_user($cmid, (int) $student->id);
        $realmessage = new message(0, (object) [
            'conversationid' => $realconv->get('id'), 'sender' => message::SENDER_STUDENT, 'message' => 'Echte Frage.',
        ]);
        $realmessage->create();

        // A conversation referencing a person that has no restore mapping (no such user exists).
        $bogususerid = 999999998;
        $bogusconvid = $DB->insert_record('local_ai_task_guide_conv', (object) ['cmid' => $cmid, 'userid' => $bogususerid]);
        $DB->insert_record('local_ai_task_guide_msg', (object) [
            'conversationid' => $bogusconvid, 'sender' => message::SENDER_STUDENT, 'message' => 'Verwaiste Frage.',
        ]);

        $newcourseid = $this->backup_and_restore($course, true);
        $newcmid = $this->page_cmid($newcourseid);

        $restoredconvs = $DB->get_records('local_ai_task_guide_conv', ['cmid' => $newcmid]);
        $this->assertCount(1, $restoredconvs);
        $restoredconv = reset($restoredconvs);
        $this->assertSame((int) $student->id, (int) $restoredconv->userid);
        $this->assertSame(0, $DB->count_records('local_ai_task_guide_conv', ['cmid' => $newcmid, 'userid' => $bogususerid]));

        $restoredmessages = $DB->get_records('local_ai_task_guide_msg', ['conversationid' => $restoredconv->id]);
        $this->assertCount(1, $restoredmessages);
        $this->assertSame('Echte Frage.', reset($restoredmessages)->message);
    }

    /**
     * AC: Aktivität duplizieren nimmt das Aufgabenprofil mit (auf die neue Kursmodul-Kennung).
     */
    public function test_duplicating_an_activity_takes_the_profile_along(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        ['course' => $course, 'page' => $page] = $this->create_course_with_page();
        $cmid = (int) $page->cmid;
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'status' => aufgabenprofil::STATUS_ACTIVE,
            'prompt' => 'Duplizierter Prompt.',
        ]);
        $profile->create();

        $cm = get_coursemodule_from_id('page', $cmid, 0, false, MUST_EXIST);
        $newcm = duplicate_module($course, $cm);
        $this->assertNotNull($newcm);
        $newcmid = (int) $newcm->id;
        $this->assertNotSame($cmid, $newcmid);

        $restored = aufgabenprofil::get_for_cmid($newcmid);
        $this->assertNotNull($restored);
        $this->assertSame($newcmid, (int) $restored->get('cmid'));
        $this->assertSame('Duplizierter Prompt.', $restored->get('prompt'));
        $this->assertTrue($restored->is_active());
        $this->assertFalse($restored->is_locked());
    }
}
