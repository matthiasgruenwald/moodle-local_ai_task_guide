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
 * Privacy provider tests for the Aufgabenbot conversation/message store.
 *
 * Covers issue #49 acceptance criteria: get_metadata() declares conv+msg fields,
 * export_user_data() exports a user's own conversation/messages, delete_data_for_user()
 * removes only that user's data, delete_data_for_all_users_in_context() removes all
 * conversation/message data of one activity.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_ai_task_guide\conversation;
use local_ai_task_guide\image_check;
use local_ai_task_guide\local\activity_context;
use local_ai_task_guide\local\anhangablage;
use local_ai_task_guide\message;


/**
 * Tests for {@see provider}.
 *
 * @covers \local_ai_task_guide\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course with a visible activity, returning the course and the cm.
     *
     * @return array{0: \stdClass, 1: \stdClass} course, course module record
     */
    private function create_course_with_activity(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('page', $page->id);

        return [$course, $cm];
    }

    /**
     * Create a conversation with one student and one bot message for the given activity/user.
     *
     * @param int $cmid The course module id.
     * @param int $userid The student's user id.
     * @return conversation The created conversation.
     */
    private function create_conversation_with_messages(int $cmid, int $userid): conversation {
        $conversation = conversation::get_or_create_for_cmid_and_user($cmid, $userid);

        $studentmessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Wie löse ich Aufgabe 2?',
        ]);
        $studentmessage->create();

        $botmessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_BOT,
            'message' => 'Schauen wir uns die Angabe gemeinsam an.',
        ]);
        $botmessage->create();

        return $conversation;
    }

    /**
     * Seed a Bildverständnis-Check for an activity, triggered by the given teacher.
     *
     * @param int $cmid The course module id.
     * @param int $teacherid The teacher who triggered the check.
     * @return image_check The stored check.
     */
    private function create_image_check(int $cmid, int $teacherid): image_check {
        return image_check::store_for_cmid($cmid, $teacherid, 'texthash', '[]', 'contexthash', 'Diagnose', '[]');
    }

    /**
     * get_metadata() declares the conv and msg tables with their personal-data fields,
     * the Moodle file system (Issue #179), and the external AI service.
     */
    public function test_get_metadata(): void {
        $collection = new collection('local_ai_task_guide');
        $newcollection = provider::get_metadata($collection);
        $tables = $newcollection->get_collection();

        // 7 original entries + 1 core_files subsystem link (Issue #179).
        $this->assertCount(8, $tables);

        $names = array_map(static fn ($table) => $table->get_name(), $tables);
        $this->assertContains('local_ai_task_guide_conv', $names);
        $this->assertContains('local_ai_task_guide_msg', $names);
        $this->assertContains('local_ai_task_guide_imgcheck', $names);
        $this->assertContains('local_ai_task_guide_profile', $names);
        $this->assertContains('local_ai_task_guide_summary', $names);
        $this->assertContains('local_ai_task_guide_course', $names);
        $this->assertContains('ki_service', $names);
        $this->assertContains('core_files', $names);

        foreach ($tables as $table) {
            if ($table->get_name() === 'local_ai_task_guide_conv') {
                $fields = $table->get_privacy_fields();
                $this->assertArrayHasKey('cmid', $fields);
                $this->assertArrayHasKey('userid', $fields);
            }
            if ($table->get_name() === 'local_ai_task_guide_msg') {
                $fields = $table->get_privacy_fields();
                $this->assertArrayHasKey('conversationid', $fields);
                $this->assertArrayHasKey('sender', $fields);
                $this->assertArrayHasKey('message', $fields);
                $this->assertArrayHasKey('attachment', $fields);
                $this->assertArrayHasKey('attachmenttype', $fields);
            }
            if ($table->get_name() === 'ki_service') {
                $fields = $table->get_privacy_fields();
                $this->assertArrayHasKey('message', $fields);
            }
            if ($table->get_name() === 'local_ai_task_guide_imgcheck') {
                $fields = $table->get_privacy_fields();
                $this->assertArrayHasKey('userid', $fields);
                $this->assertArrayHasKey('revalidatedby', $fields);
                $this->assertArrayHasKey('revalidatenote', $fields);
                $this->assertArrayHasKey('revalidatedtime', $fields);
                $this->assertArrayHasKey('timecreated', $fields);
                $this->assertArrayHasKey('timemodified', $fields);
            }
        }
    }

    /**
     * The provider implements the Personenlisten-Schnittstelle (core_userlist_provider)
     * with both of its functions — this is what the Moodle core plugin check demands.
     */
    public function test_provider_implements_core_userlist_provider(): void {
        $this->assertTrue(is_subclass_of(provider::class, \core_privacy\local\request\core_userlist_provider::class));
        $this->assertTrue(method_exists(provider::class, 'get_users_in_context'));
        $this->assertTrue(method_exists(provider::class, 'delete_data_for_users'));
    }

    /**
     * get_contexts_for_userid() also finds the activity where the person triggered
     * a Bildverständnis-Check, not only activities where they chatted.
     */
    public function test_get_contexts_for_userid_finds_image_check_context(): void {
        [, $cm] = $this->create_course_with_activity();
        $teacher = $this->getDataGenerator()->create_user();
        $this->create_image_check($cm->id, $teacher->id);

        $contextlist = provider::get_contexts_for_userid($teacher->id);

        $this->assertCount(1, $contextlist);
        $this->assertEquals(\context_module::instance($cm->id)->id, $contextlist->current()->id);
    }

    /**
     * get_users_in_context() lists the chatting student and the teacher who triggered
     * the Bildverständnis-Check (and the revalidating person) for the activity.
     */
    public function test_get_users_in_context_lists_student_and_teachers(): void {
        [, $cm] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $revalidator = $this->getDataGenerator()->create_user();
        $this->create_conversation_with_messages($cm->id, $student->id);
        $check = $this->create_image_check($cm->id, $teacher->id);
        $check->mark_revalidated(new activity_context('Aktivität', 'Beschreibung', []), $revalidator->id, 'passt noch');

        $userlist = new userlist(\context_module::instance($cm->id), 'local_ai_task_guide');
        provider::get_users_in_context($userlist);

        $userids = $userlist->get_userids();
        $this->assertContains((int) $student->id, $userids);
        $this->assertContains((int) $teacher->id, $userids);
        $this->assertContains((int) $revalidator->id, $userids);
    }

    /**
     * get_users_in_context() ignores non-module contexts.
     */
    public function test_get_users_in_context_ignores_non_module_context(): void {
        $userlist = new userlist(\context_system::instance(), 'local_ai_task_guide');

        provider::get_users_in_context($userlist);

        $this->assertCount(0, $userlist->get_userids());
    }

    /**
     * export_user_data() outputs the Bildverständnis-Check diagnosis in the context of
     * the triggering teacher, alongside any of their own conversations.
     */
    public function test_export_user_data_includes_image_check_for_triggering_teacher(): void {
        [, $cm] = $this->create_course_with_activity();
        $teacher = $this->getDataGenerator()->create_user();
        $this->create_image_check($cm->id, $teacher->id);

        $cmcontext = \context_module::instance($cm->id);
        $this->export_context_data_for_user($teacher->id, $cmcontext, 'local_ai_task_guide');

        $writer = writer::with_context($cmcontext);
        $this->assertTrue($writer->has_any_data());

        $data = $writer->get_data([get_string('pluginname', 'local_ai_task_guide')]);
        $this->assertNotEmpty($data->imagechecks);
        $this->assertSame('Diagnose', $data->imagechecks[0]->diagnosis);
    }

    /**
     * A student's export does not contain another teacher's Bildverständnis-Check.
     */
    public function test_export_user_data_does_not_leach_other_users_image_check(): void {
        [, $cm] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->create_conversation_with_messages($cm->id, $student->id);
        $this->create_image_check($cm->id, $teacher->id);

        $cmcontext = \context_module::instance($cm->id);
        $this->export_context_data_for_user($student->id, $cmcontext, 'local_ai_task_guide');

        $data = writer::with_context($cmcontext)->get_data([get_string('pluginname', 'local_ai_task_guide')]);
        $this->assertEmpty($data->imagechecks ?? []);
    }

    /**
     * delete_data_for_user() delegates to the Datenbestand: it removes the person's
     * conversations and anonymizes (not deletes) their Bildverständnis-Checks.
     */
    public function test_delete_data_for_user_delegates_to_datenbestand(): void {
        global $DB;

        [, $cm] = $this->create_course_with_activity();
        $teacher = $this->getDataGenerator()->create_user();
        $this->create_conversation_with_messages($cm->id, $teacher->id);
        $this->create_image_check($cm->id, $teacher->id);

        $cmcontext = \context_module::instance($cm->id);
        $contextlist = new approved_contextlist($teacher, 'local_ai_task_guide', [$cmcontext->id]);
        provider::delete_data_for_user($contextlist);

        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_conv', ['userid' => $teacher->id]));
        $check = $DB->get_record('local_ai_task_guide_imgcheck', ['cmid' => $cm->id]);
        $this->assertNotFalse($check, 'Bildverständnis-Check belongs to the activity and must survive.');
        $this->assertEquals(0, (int) $check->userid, 'The triggering person must be anonymized.');
    }

    /**
     * delete_data_for_users() (Personenliste) delegates to the Datenbestand for every
     * user in the approved userlist.
     */
    public function test_delete_data_for_users_delegates_to_datenbestand(): void {
        global $DB;

        [, $cm] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->create_conversation_with_messages($cm->id, $student->id);
        $this->create_image_check($cm->id, $teacher->id);

        $cmcontext = \context_module::instance($cm->id);
        $userlist = new approved_userlist($cmcontext, 'local_ai_task_guide', [(int) $student->id, (int) $teacher->id]);
        provider::delete_data_for_users($userlist);

        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_conv', ['cmid' => $cm->id]));
        $check = $DB->get_record('local_ai_task_guide_imgcheck', ['cmid' => $cm->id]);
        $this->assertNotFalse($check);
        $this->assertEquals(0, (int) $check->userid);
    }

    /**
     * The mass deletion "all data in this context" also removes the Bildverständnis-Check
     * of the activity, via the Datenbestand.
     */
    public function test_delete_data_for_all_users_in_context_removes_image_check(): void {
        global $DB;

        [, $cm] = $this->create_course_with_activity();
        $teacher = $this->getDataGenerator()->create_user();
        $this->create_image_check($cm->id, $teacher->id);

        provider::delete_data_for_all_users_in_context(\context_module::instance($cm->id));

        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_imgcheck', ['cmid' => $cm->id]));
    }

    /**
     * Avatar file areas are admin configuration, not personal data — they must
     * not appear in the privacy metadata collection.
     */
    public function test_get_metadata_does_not_declare_avatar_fileareas(): void {
        $collection = new collection('local_ai_task_guide');
        $newcollection = provider::get_metadata($collection);

        $names = array_map(static fn ($item) => $item->get_name(), $newcollection->get_collection());

        foreach (\local_ai_task_guide\local\avatar_library::get_admin_fileareas() as $filearea) {
            $this->assertNotContains($filearea, $names);
        }
    }

    /**
     * get_contexts_for_userid() finds the activity context a student chatted in.
     */
    public function test_get_contexts_for_userid_finds_activity_with_conversation(): void {
        [, $cm] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->create_conversation_with_messages($cm->id, $student->id);

        $contextlist = provider::get_contexts_for_userid($student->id);

        $this->assertCount(1, $contextlist);
        $this->assertEquals(\context_module::instance($cm->id)->id, $contextlist->current()->id);
    }

    /**
     * get_contexts_for_userid() returns no contexts for a student who never chatted.
     */
    public function test_get_contexts_for_userid_returns_empty_for_user_without_data(): void {
        $student = $this->getDataGenerator()->create_user();

        $contextlist = provider::get_contexts_for_userid($student->id);

        $this->assertCount(0, $contextlist);
    }

    /**
     * export_user_data() writes the user's own conversation and messages into the context export.
     */
    public function test_export_user_data_exports_conversation_and_messages(): void {
        [, $cm] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->create_conversation_with_messages($cm->id, $student->id);

        $cmcontext = \context_module::instance($cm->id);
        $this->export_context_data_for_user($student->id, $cmcontext, 'local_ai_task_guide');

        $writer = writer::with_context($cmcontext);
        $this->assertTrue($writer->has_any_data());

        $data = $writer->get_data([get_string('pluginname', 'local_ai_task_guide')]);
        $this->assertCount(2, $data->messages);
        $this->assertSame(message::SENDER_STUDENT, $data->messages[0]->sender);
        $this->assertSame('Wie löse ich Aufgabe 2?', $data->messages[0]->message);
        $this->assertSame(message::SENDER_BOT, $data->messages[1]->sender);
    }

    /**
     * Issue #179 AC: export_user_data() exports the attachment file of a message
     * stored in the Anhangablage — not just the text-column metadata.
     */
    public function test_export_user_data_includes_attachment_file(): void {
        [, $cm] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $cmcontext = \context_module::instance($cm->id);

        $conv = conversation::get_or_create_for_cmid_and_user($cm->id, $student->id);
        $msg = new message(0, (object) [
            'conversationid' => $conv->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Schau mal',
            'attachment' => '',
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);
        $msg->create();
        anhangablage::store(
            'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgAAIAAAUAAen63NgAAAAASUVORK5CYII=',
            $cmcontext,
            (int) $msg->get('id')
        );

        $this->export_context_data_for_user($student->id, $cmcontext, 'local_ai_task_guide');

        $subcontext = [get_string('pluginname', 'local_ai_task_guide')];
        $files = writer::with_context($cmcontext)->get_files($subcontext);
        $this->assertNotEmpty($files, 'The exported data must include the attachment file from the Anhangablage.');
    }

    /**
     * export_user_data() is a no-op for an empty approved contextlist.
     */
    public function test_export_user_data_with_no_contexts_does_nothing(): void {
        $student = $this->getDataGenerator()->create_user();
        $contextlist = new approved_contextlist($student, 'local_ai_task_guide', []);

        provider::export_user_data($contextlist);

        $this->assertFalse(writer::with_context(\context_system::instance())->has_any_data());
    }

    /**
     * delete_data_for_user() removes only the requesting user's conversation/messages,
     * leaving another student's data in the same activity untouched.
     */
    public function test_delete_data_for_user_deletes_only_that_users_data(): void {
        global $DB;

        [, $cm] = $this->create_course_with_activity();
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();
        $conv1 = $this->create_conversation_with_messages($cm->id, $student1->id);
        $conv2 = $this->create_conversation_with_messages($cm->id, $student2->id);

        $cmcontext = \context_module::instance($cm->id);
        $contextlist = new approved_contextlist($student1, 'local_ai_task_guide', [$cmcontext->id]);
        provider::delete_data_for_user($contextlist);

        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_conv', ['id' => $conv1->get('id')]));
        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $conv1->get('id')]));

        $this->assertEquals(1, $DB->count_records('local_ai_task_guide_conv', ['id' => $conv2->get('id')]));
        $this->assertEquals(2, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $conv2->get('id')]));
    }

    /**
     * delete_data_for_all_users_in_context() removes every conversation/message of that
     * activity, but leaves another activity's data untouched.
     */
    public function test_delete_data_for_all_users_in_context_deletes_everyone(): void {
        global $DB;

        [, $cm1] = $this->create_course_with_activity();
        [, $cm2] = $this->create_course_with_activity();
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();
        $this->create_conversation_with_messages($cm1->id, $student1->id);
        $this->create_conversation_with_messages($cm1->id, $student2->id);
        $otherconv = $this->create_conversation_with_messages($cm2->id, $student1->id);

        provider::delete_data_for_all_users_in_context(\context_module::instance($cm1->id));

        $this->assertEquals(0, $DB->count_records('local_ai_task_guide_conv', ['cmid' => $cm1->id]));
        $this->assertEquals(0, $DB->count_records_sql(
            'SELECT COUNT(*) FROM {local_ai_task_guide_msg} m
              INNER JOIN {local_ai_task_guide_conv} c ON c.id = m.conversationid
             WHERE c.cmid = :cmid',
            ['cmid' => $cm1->id]
        ));

        $this->assertEquals(1, $DB->count_records('local_ai_task_guide_conv', ['id' => $otherconv->get('id')]));
        $this->assertEquals(2, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $otherconv->get('id')]));
    }

    /**
     * delete_data_for_all_users_in_context() ignores non-module contexts.
     */
    public function test_delete_data_for_all_users_in_context_ignores_non_module_context(): void {
        global $DB;

        [, $cm] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $conv = $this->create_conversation_with_messages($cm->id, $student->id);

        provider::delete_data_for_all_users_in_context(\context_system::instance());

        $this->assertEquals(1, $DB->count_records('local_ai_task_guide_conv', ['id' => $conv->get('id')]));
    }

    // --- Issue #173: scope-restricted deletion ---

    /**
     * AC (Issue #173): delete_data_for_user() honours the approved contextlist scope —
     * a person's chats in a non-approved activity are untouched.
     */
    public function test_delete_data_for_user_respects_approved_context_scope(): void {
        global $DB;

        [, $cm1] = $this->create_course_with_activity();
        [, $cm2] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $conv1 = $this->create_conversation_with_messages($cm1->id, $student->id);
        $conv2 = $this->create_conversation_with_messages($cm2->id, $student->id);

        // Only cm1 is approved.
        $contextlist = new approved_contextlist($student, 'local_ai_task_guide', [\context_module::instance($cm1->id)->id]);
        provider::delete_data_for_user($contextlist);

        $this->assertEquals(
            0,
            $DB->count_records('local_ai_task_guide_conv', ['id' => $conv1->get('id')]),
            'Approved activity conversation must be removed.'
        );
        $this->assertEquals(
            1,
            $DB->count_records('local_ai_task_guide_conv', ['id' => $conv2->get('id')]),
            'Non-approved activity conversation must survive.'
        );
        $this->assertEquals(
            2,
            $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $conv2->get('id')]),
            'Non-approved activity messages must survive.'
        );
    }

    /**
     * AC (Issue #173): delete_data_for_users() removes users' chats only within the
     * approved context's activity; their chats in another activity stay.
     */
    public function test_delete_data_for_users_respects_context_scope(): void {
        global $DB;

        [, $cm1] = $this->create_course_with_activity();
        [, $cm2] = $this->create_course_with_activity();
        $student1 = $this->getDataGenerator()->create_user();
        $student2 = $this->getDataGenerator()->create_user();
        $conv1a = $this->create_conversation_with_messages($cm1->id, $student1->id);
        $conv1b = $this->create_conversation_with_messages($cm1->id, $student2->id);
        $conv2a = $this->create_conversation_with_messages($cm2->id, $student1->id);
        $conv2b = $this->create_conversation_with_messages($cm2->id, $student2->id);

        // Context = cm1 only.
        $userlist = new approved_userlist(
            \context_module::instance($cm1->id),
            'local_ai_task_guide',
            [(int) $student1->id, (int) $student2->id]
        );
        provider::delete_data_for_users($userlist);

        $this->assertEquals(
            0,
            $DB->count_records('local_ai_task_guide_conv', ['id' => $conv1a->get('id')]),
            'student1 conv in cm1 must be removed.'
        );
        $this->assertEquals(
            0,
            $DB->count_records('local_ai_task_guide_conv', ['id' => $conv1b->get('id')]),
            'student2 conv in cm1 must be removed.'
        );
        $this->assertEquals(
            1,
            $DB->count_records('local_ai_task_guide_conv', ['id' => $conv2a->get('id')]),
            'student1 conv in cm2 must survive.'
        );
        $this->assertEquals(
            1,
            $DB->count_records('local_ai_task_guide_conv', ['id' => $conv2b->get('id')]),
            'student2 conv in cm2 must survive.'
        );
    }
}
