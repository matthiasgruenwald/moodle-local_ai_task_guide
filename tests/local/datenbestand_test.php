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
 * Tests for the Datenbestand: the deletion contract for activity, course and person (Issue #112).
 *
 * The tests deliberately go through the Moodle deletion functions
 * (course_delete_module, delete_course, delete_user) rather than calling the
 * module directly, so that the event-observer wiring is verified as well — a
 * wiring mistake is exactly what produces orphaned data.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\conversation;
use local_ai_task_guide\image_check;
use local_ai_task_guide\kurseinstellung;
use local_ai_task_guide\message;
use local_ai_task_guide\summary;
use local_ai_task_guide\aufgabenprofil;

/**
 * Tests for {@see datenbestand} via the Moodle deletion functions.
 *
 * @covers \local_ai_task_guide\local\datenbestand
 * @covers \local_ai_task_guide\local\observers
 */
final class datenbestand_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        // The recycle bin would back up every deleted module/course before the deletion
        // event the Datenbestand listens to runs; these tests assert the deletion itself.
        // Forced plugin settings are read by get_config() without touching the database,
        // which keeps PHPUnit's per-test config restore out of the timing.
        $CFG->forced_plugin_settings['tool_recyclebin']['coursebinenable'] = 0;
        $CFG->forced_plugin_settings['tool_recyclebin']['categorybinenable'] = 0;
    }

    /**
     * Create a page activity in a course and return its cmid.
     *
     * @param \stdClass $course The course.
     * @return int The course module id.
     */
    private function create_activity(\stdClass $course): int {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        return (int) $page->cmid;
    }

    /**
     * Seed a conversation with two messages for a student in an activity.
     *
     * @param int $cmid The course module id.
     * @param int $userid The student's user id.
     * @return conversation The seeded conversation.
     */
    private function seed_conversation(int $cmid, int $userid): conversation {
        $conversation = conversation::get_or_create_for_cmid_and_user($cmid, $userid);
        $student = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Wie löse ich das?',
        ]);
        $student->create();
        $bot = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_BOT,
            'message' => 'Schauen wir es uns an.',
        ]);
        $bot->create();
        return $conversation;
    }

    /**
     * Seed a full activity dataset: Aufgabenprofil, a student conversation with
     * messages, Unterrichts-Zusammenfassung and a Bildverständnis-Check.
     *
     * @param int $cmid The course module id.
     * @param int $studentid The student whose conversation is seeded.
     * @param int $teacherid The teacher who triggered the Bildverständnis-Check.
     * @return void
     */
    private function seed_full_activity(int $cmid, int $studentid, int $teacherid): void {
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei dieser Aufgabe.',
        ]);
        $profile->create();

        $this->seed_conversation($cmid, $studentid);
        summary::store_for_cmid($cmid, 'Zusammenfassung der Schülerchats.');
        image_check::store_for_cmid($cmid, $teacherid, 'texthash', '[]', 'contexthash', 'Diagnose', '[]');
    }

    /**
     * Seed a student message whose attachment lives in the Anhangablage (Issue #114):
     * the attachment column stays empty, the file is stored in the activity context.
     *
     * @param int $cmid The course module id.
     * @param int $userid The student the conversation belongs to.
     * @return message The persisted message.
     */
    private function seed_attached_message(int $cmid, int $userid): message {
        $conversation = conversation::get_or_create_for_cmid_and_user($cmid, $userid);
        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Was zeigt dieses Bild?',
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);
        $message->create();
        anhangablage::store($this->png_data_uri(), \context_module::instance($cmid), (int) $message->get('id'));
        return $message;
    }

    /**
     * A minimal PNG data URI used as the attachment payload.
     *
     * @return string
     */
    private function png_data_uri(): string {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgAAIAAAUAAen63NgAAAAASUVORK5CYII=';
    }

    /**
     * Count the Anhangablage files of a message via the {files} index — works whether
     * or not the activity context still exists (it is gone after an activity deletion).
     *
     * @param int $messageid The message id (file item id).
     * @return int The number of stored files (directory entries excluded).
     */
    private function count_attachment_files(int $messageid): int {
        global $DB;
        return $DB->count_records_select(
            'files',
            "component = :component AND filearea = :filearea AND itemid = :itemid AND filename <> :dot",
            [
                'component' => anhangablage::COMPONENT,
                'filearea' => anhangablage::FILEAREA,
                'itemid' => $messageid,
                'dot' => '.',
            ]
        );
    }

    /**
     * Assert that no plugin data for the given activity remains.
     *
     * @param int $cmid The course module id.
     * @return void
     */
    private function assert_activity_data_gone(int $cmid): void {
        global $DB;
        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_profile', ['cmid' => $cmid]));
        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_summary', ['cmid' => $cmid]));
        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_imgcheck', ['cmid' => $cmid]));
        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_conv', ['cmid' => $cmid]));
        $convids = $DB->get_fieldset_select('local_ai_task_guide_conv', 'id', 'cmid = :cmid', ['cmid' => $cmid]);
        $this->assertSame([], $convids);
    }

    /**
     * AC1: deleting a course module through the Moodle deletion function removes
     * Aufgabenprofil, conversations, messages, Unterrichts-Zusammenfassung and
     * Bildverständnis-Check of that activity.
     */
    public function test_course_module_delete_removes_all_activity_data(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $teacher = $generator->create_user();
        $cmid = $this->create_activity($course);
        $this->seed_full_activity($cmid, (int) $student->id, (int) $teacher->id);
        $convid = (int) $DB->get_field('local_ai_task_guide_conv', 'id', ['cmid' => $cmid]);
        $this->assertEquals(2, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $convid]));

        course_delete_module($cmid);

        $this->assert_activity_data_gone($cmid);
        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $convid]));
    }

    /**
     * AC2: deleting a course through the Moodle deletion function removes the
     * Kurseinstellung and the data of all activities in the course.
     */
    public function test_course_delete_removes_course_setting_and_activity_data(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        kurseinstellung::set_enabled_for_course((int) $course->id, true);
        $student = $generator->create_user();
        $teacher = $generator->create_user();
        $cmida = $this->create_activity($course);
        $cmidb = $this->create_activity($course);
        $this->seed_full_activity($cmida, (int) $student->id, (int) $teacher->id);
        $this->seed_full_activity($cmidb, (int) $student->id, (int) $teacher->id);
        $this->assertTrue(kurseinstellung::is_enabled_for_course((int) $course->id));

        delete_course($course->id, false);

        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_course', ['courseid' => $course->id]));
        $this->assert_activity_data_gone($cmida);
        $this->assert_activity_data_gone($cmidb);
    }

    /**
     * AC3: deleting a user account removes that person's conversations and
     * messages but leaves the activities themselves untouched.
     */
    public function test_user_delete_removes_only_their_own_conversations(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $otherstudent = $generator->create_user();
        $teacher = $generator->create_user();
        $cmid = $this->create_activity($course);
        $this->seed_full_activity($cmid, (int) $student->id, (int) $teacher->id);
        $otherconv = $this->seed_conversation($cmid, (int) $otherstudent->id);
        $studentconvid = (int) $DB->get_field('local_ai_task_guide_conv', 'id', ['cmid' => $cmid, 'userid' => $student->id]);

        delete_user($student);

        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_conv', ['userid' => $student->id]));
        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $studentconvid]));
        // The activity itself is untouched: profile, summary and the other student's chat remain.
        $this->assertEquals(1, $DB->count_records('local_ai_task_guide_profile', ['cmid' => $cmid]));
        $this->assertEquals(1, $DB->count_records('local_ai_task_guide_summary', ['cmid' => $cmid]));
        $this->assertEquals(1, $DB->count_records('local_ai_task_guide_conv', ['id' => $otherconv->get('id')]));
        $this->assertEquals(2, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $otherconv->get('id')]));
    }

    /**
     * AC4: Bildverständnis-Checks of a deleted person are anonymized, not deleted,
     * because they belong to the activity rather than the person.
     */
    public function test_user_delete_anonymizes_image_checks(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $cmid = $this->create_activity($course);
        image_check::store_for_cmid($cmid, (int) $teacher->id, 'texthash', '[]', 'contexthash', 'Diagnose', '[]');

        delete_user($teacher);

        $check = image_check::get_for_cmid($cmid);
        $this->assertNotNull($check, 'Bildverständnis-Check must survive the user deletion.');
        $this->assertNotEquals($teacher->id, (int) $check->get('userid'), 'Check must be anonymized.');
        $this->assertEquals(0, (int) $check->get('userid'));
        $this->assertEquals(1, $DB->count_records('local_ai_task_guide_imgcheck', ['cmid' => $cmid]));
    }

    /**
     * AC5: a second call on an already empty inventory does not fail.
     */
    public function test_second_call_on_empty_inventory_does_not_fail(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $teacher = $generator->create_user();
        $cmid = $this->create_activity($course);
        $this->seed_full_activity($cmid, (int) $student->id, (int) $teacher->id);

        course_delete_module($cmid);
        // The module event already ran; calling the entry points again on the empty
        // inventory must not throw.
        datenbestand::delete_for_activity($cmid);
        datenbestand::delete_for_activity($cmid);
        datenbestand::delete_for_course((int) $course->id);
        datenbestand::delete_for_user((int) $student->id);

        $this->assertTrue(true);
    }

    /**
     * AC6: a person with chats in several courses loses only the chat of the
     * single deleted activity.
     */
    public function test_user_loses_only_the_deleted_activity_chat(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $coursea = $generator->create_course();
        $courseb = $generator->create_course();
        $student = $generator->create_user();
        $cmida = $this->create_activity($coursea);
        $cmidb = $this->create_activity($courseb);
        $conva = $this->seed_conversation($cmida, (int) $student->id);
        $convb = $this->seed_conversation($cmidb, (int) $student->id);

        course_delete_module($cmida);

        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_conv', ['id' => $conva->get('id')]));
        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $conva->get('id')]));
        $this->assertEquals(1, $DB->count_records('local_ai_task_guide_conv', ['id' => $convb->get('id')]));
        $this->assertEquals(2, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $convb->get('id')]));
    }

    /**
     * Run a deletion inside an outer transaction and roll it back: the deleted rows
     * must reappear, proving the deletion participated in a (delegated) transaction.
     * A non-transactional delete would survive the rollback.
     *
     * @param callable $delete The deletion to perform inside the transaction.
     * @param string $table A table the deletion touches.
     * @param array $conditions Conditions selecting exactly one row in that table.
     * @return void
     */
    private function assert_deletes_in_a_transaction(callable $delete, string $table, array $conditions): void {
        global $DB;
        $this->assertEquals(1, $DB->count_records($table, $conditions));

        $transaction = $DB->start_delegated_transaction();
        $delete();
        $this->assertEquals(0, $DB->count_records($table, $conditions));
        try {
            $transaction->rollback(new \moodle_exception('abort'));
        } catch (\moodle_exception $e) {
            $this->assertSame('abort', $e->errorcode);
        }
        $this->assertEquals(1, $DB->count_records($table, $conditions));
    }

    /**
     * AC7: every entry point deletes inside a (delegated) transaction.
     */
    public function test_each_entry_point_deletes_in_a_transaction(): void {
        $this->preventResetByRollback();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        kurseinstellung::set_enabled_for_course((int) $course->id, true);
        $student = $generator->create_user();
        $teacher = $generator->create_user();
        $cmid = $this->create_activity($course);
        $this->seed_full_activity($cmid, (int) $student->id, (int) $teacher->id);

        $this->assert_deletes_in_a_transaction(
            static fn() => datenbestand::delete_for_activity($cmid),
            'local_ai_task_guide_conv',
            ['cmid' => $cmid]
        );
        $this->assert_deletes_in_a_transaction(
            static fn() => datenbestand::delete_for_course((int) $course->id),
            'local_ai_task_guide_course',
            ['courseid' => $course->id]
        );
        $this->assert_deletes_in_a_transaction(
            static fn() => datenbestand::delete_for_user((int) $student->id),
            'local_ai_task_guide_conv',
            ['userid' => $student->id]
        );
    }

    /**
     * AC (Issue #114): deleting an activity removes its Anhangablage files; nothing is
     * left in the filepool.
     */
    public function test_course_module_delete_removes_attachment_files(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $cmid = $this->create_activity($course);
        $message = $this->seed_attached_message($cmid, (int) $student->id);
        $this->assertSame(1, $this->count_attachment_files((int) $message->get('id')));

        course_delete_module($cmid);

        $this->assertSame(0, $this->count_attachment_files((int) $message->get('id')));
    }

    /**
     * AC (Issue #114): deleting a course removes the Anhangablage files of its activities.
     */
    public function test_course_delete_removes_attachment_files(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $cmid = $this->create_activity($course);
        $message = $this->seed_attached_message($cmid, (int) $student->id);
        $this->assertSame(1, $this->count_attachment_files((int) $message->get('id')));

        delete_course($course->id, false);

        $this->assertSame(0, $this->count_attachment_files((int) $message->get('id')));
    }

    /**
     * AC (Issue #114): deleting a person removes only their own Anhangablage files —
     * the activity contexts stay alive, so this is the Datenbestand's own file cleanup;
     * a fellow student's attachment in the same activity survives.
     */
    public function test_user_delete_removes_only_their_own_attachment_files(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $otherstudent = $generator->create_user();
        $cmid = $this->create_activity($course);
        $studentmessage = $this->seed_attached_message($cmid, (int) $student->id);
        $othermessage = $this->seed_attached_message($cmid, (int) $otherstudent->id);
        $this->assertSame(1, $this->count_attachment_files((int) $studentmessage->get('id')));
        $this->assertSame(1, $this->count_attachment_files((int) $othermessage->get('id')));

        delete_user($student);

        $this->assertSame(0, $this->count_attachment_files((int) $studentmessage->get('id')));
        $this->assertSame(1, $this->count_attachment_files((int) $othermessage->get('id')));
    }

    // --- Issue #173: delete_for_user_in_activity (4th entry point) ---

    /**
     * AC (Issue #173): delete_for_user_in_activity removes the person's conversation
     * and messages in exactly that activity; their data in another activity stays.
     */
    public function test_delete_for_user_in_activity_removes_only_that_activity(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $cmida = $this->create_activity($course);
        $cmidb = $this->create_activity($course);
        $conva = $this->seed_conversation($cmida, (int) $student->id);
        $convb = $this->seed_conversation($cmidb, (int) $student->id);

        datenbestand::delete_for_user_in_activity((int) $student->id, $cmida);

        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_conv', ['id' => $conva->get('id')]));
        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $conva->get('id')]));
        $this->assertEquals(1, $DB->count_records('local_ai_task_guide_conv', ['id' => $convb->get('id')]));
        $this->assertEquals(2, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $convb->get('id')]));
    }

    /**
     * AC (Issue #173): delete_for_user_in_activity is idempotent — a second call
     * on an already empty inventory does not fail.
     */
    public function test_delete_for_user_in_activity_is_idempotent(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $cmid = $this->create_activity($course);
        $this->seed_conversation($cmid, (int) $student->id);

        datenbestand::delete_for_user_in_activity((int) $student->id, $cmid);
        datenbestand::delete_for_user_in_activity((int) $student->id, $cmid);

        $this->assertTrue(true);
    }

    /**
     * AC (Issue #173): delete_for_user_in_activity anonymizes Bildverständnis-Checks
     * of that person in that activity rather than deleting them; checks in another
     * activity are not touched.
     */
    public function test_delete_for_user_in_activity_anonymizes_imgcheck_in_scope(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $cmida = $this->create_activity($course);
        $cmidb = $this->create_activity($course);
        image_check::store_for_cmid($cmida, (int) $teacher->id, 'ta', '[]', 'ca', 'Diag A', '[]');
        image_check::store_for_cmid($cmidb, (int) $teacher->id, 'tb', '[]', 'cb', 'Diag B', '[]');

        datenbestand::delete_for_user_in_activity((int) $teacher->id, $cmida);

        $checka = image_check::get_for_cmid($cmida);
        $checkb = image_check::get_for_cmid($cmidb);
        $this->assertNotNull($checka, 'Check in target activity must survive.');
        $this->assertEquals(0, (int) $checka->get('userid'), 'Must be anonymized in target activity.');
        $this->assertNotNull($checkb, 'Check in other activity must survive.');
        $this->assertEquals((int) $teacher->id, (int) $checkb->get('userid'), 'Check in other activity must not be anonymized.');
    }

    /**
     * AC (Issue #173): delete_for_user_in_activity removes only that person's
     * Anhangablage files in that activity; files in another activity are untouched.
     */
    public function test_delete_for_user_in_activity_removes_attachment_files_in_scope(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $cmida = $this->create_activity($course);
        $cmidb = $this->create_activity($course);
        $msga = $this->seed_attached_message($cmida, (int) $student->id);
        $msgb = $this->seed_attached_message($cmidb, (int) $student->id);
        $this->assertSame(1, $this->count_attachment_files((int) $msga->get('id')));
        $this->assertSame(1, $this->count_attachment_files((int) $msgb->get('id')));

        datenbestand::delete_for_user_in_activity((int) $student->id, $cmida);

        $this->assertSame(0, $this->count_attachment_files((int) $msga->get('id')));
        $this->assertSame(1, $this->count_attachment_files((int) $msgb->get('id')));
    }

    /**
     * AC (Issue #173): delete_for_user_in_activity deletes inside a (delegated) transaction.
     */
    public function test_delete_for_user_in_activity_deletes_in_a_transaction(): void {
        $this->preventResetByRollback();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $cmid = $this->create_activity($course);
        $this->seed_conversation($cmid, (int) $student->id);

        $this->assert_deletes_in_a_transaction(
            static fn() => datenbestand::delete_for_user_in_activity((int) $student->id, $cmid),
            'local_ai_task_guide_conv',
            ['userid' => $student->id, 'cmid' => $cmid]
        );
    }
}
