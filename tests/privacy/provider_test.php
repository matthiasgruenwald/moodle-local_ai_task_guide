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
use core_privacy\local\request\writer;
use local_ai_task_guide\conversation;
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
     * get_metadata() declares the conv and msg tables with their personal-data fields.
     */
    public function test_get_metadata(): void {
        $collection = new collection('local_ai_task_guide');
        $newcollection = provider::get_metadata($collection);
        $tables = $newcollection->get_collection();

        $this->assertCount(3, $tables);

        $names = array_map(static fn ($table) => $table->get_name(), $tables);
        $this->assertContains('local_ai_task_guide_conv', $names);
        $this->assertContains('local_ai_task_guide_msg', $names);
        $this->assertContains('ki_service', $names);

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
        }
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
}
