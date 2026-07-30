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
 * Tests for the Anhangablage: storing new chat attachments in the Moodle File
 * API and reading them back as data URIs (Issue #114).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use context_module;
use local_ai_task_guide\conversation;
use local_ai_task_guide\message;

/**
 * Tests for {@see anhangablage}.
 *
 * @covers \local_ai_task_guide\local\anhangablage
 */
final class anhangablage_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Create a page activity in a fresh course and return its cmid.
     *
     * @return int The course module id.
     */
    private function create_activity(): int {
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        return (int) $page->cmid;
    }

    /**
     * Seed a student message with a declared attachment type but an empty attachment
     * column — the File-API storage shape (Issue #114).
     *
     * @param int $cmid The course module id.
     * @param int $userid The student the conversation belongs to.
     * @return message The persisted message.
     */
    private function seed_file_api_message(int $cmid, int $userid = 5): message {
        $conversation = conversation::get_or_create_for_cmid_and_user($cmid, $userid);
        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Was zeigt dieses Bild?',
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);
        $message->create();
        return $message;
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
     * Count the attachment files stored for a message in its activity context.
     *
     * @param int $cmid The course module id.
     * @param int $messageid The message id (file item id).
     * @return int The number of stored files.
     */
    private function count_files_for_message(int $cmid, int $messageid): int {
        $context = context_module::instance($cmid);
        return count(get_file_storage()->get_area_files(
            $context->id,
            anhangablage::COMPONENT,
            anhangablage::FILEAREA,
            $messageid,
            'id',
            false
        ));
    }

    /**
     * AC: a stored attachment is handed back bit-identical as a data URI — the chat
     * display and the AI path keep working unchanged.
     */
    public function test_store_and_reconstruct_is_bit_identical(): void {
        $cmid = $this->create_activity();
        $message = $this->seed_file_api_message($cmid);
        $datauri = $this->image_data_uri();

        anhangablage::store($datauri, context_module::instance($cmid), (int) $message->get('id'));

        $this->assertSame(1, $this->count_files_for_message($cmid, (int) $message->get('id')));
        $this->assertSame($datauri, anhangablage::data_uri_for_message($message));
    }

    /**
     * AC: legacy attachments still in the TEXT column are read straight from that
     * column (the second, deliberate read path until Issue #115).
     */
    public function test_data_uri_for_message_prefers_legacy_column(): void {
        $cmid = $this->create_activity();
        $conversation = conversation::get_or_create_for_cmid_and_user($cmid, 5);
        $legacy = 'data:image/jpeg;base64,LEGACYBYTES';
        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Alt-Anhang.',
            'attachment' => $legacy,
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);
        $message->create();

        $this->assertSame($legacy, anhangablage::data_uri_for_message($message));
    }

    /**
     * A message without any attachment yields an empty string.
     */
    public function test_data_uri_for_message_is_empty_without_attachment(): void {
        $cmid = $this->create_activity();
        $conversation = conversation::get_or_create_for_cmid_and_user($cmid, 5);
        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Nur Text.',
        ]);
        $message->create();

        $this->assertSame('', anhangablage::data_uri_for_message($message));
    }

    /**
     * Storing twice replaces the file instead of accumulating two (idempotent).
     */
    public function test_store_is_idempotent(): void {
        $cmid = $this->create_activity();
        $message = $this->seed_file_api_message($cmid);
        $context = context_module::instance($cmid);

        anhangablage::store($this->image_data_uri(), $context, (int) $message->get('id'));
        anhangablage::store($this->image_data_uri(), $context, (int) $message->get('id'));

        $this->assertSame(1, $this->count_files_for_message($cmid, (int) $message->get('id')));
    }

    /**
     * A malformed data URI is rejected rather than stored as garbage.
     */
    public function test_store_rejects_a_malformed_data_uri(): void {
        $cmid = $this->create_activity();
        $message = $this->seed_file_api_message($cmid);

        $this->expectException(\moodle_exception::class);
        anhangablage::store('not-a-data-uri', context_module::instance($cmid), (int) $message->get('id'));
    }

    /**
     * AC: deleting an activity removes its attachment files; nothing is left in the filepool.
     */
    public function test_delete_for_activity_removes_files(): void {
        $cmid = $this->create_activity();
        $message = $this->seed_file_api_message($cmid);
        anhangablage::store($this->image_data_uri(), context_module::instance($cmid), (int) $message->get('id'));
        $this->assertSame(1, $this->count_files_for_message($cmid, (int) $message->get('id')));

        anhangablage::delete_for_activity($cmid);

        $this->assertSame(0, $this->count_files_for_message($cmid, (int) $message->get('id')));
        // Idempotent: a second call does not fail.
        anhangablage::delete_for_activity($cmid);
        $this->assertTrue(true);
    }

    /**
     * AC: deleting specific messages removes only their files, leaving a neighbour's
     * attachment in the same activity untouched (the person-deletion case).
     */
    public function test_delete_for_messages_removes_only_the_given_messages(): void {
        $cmid = $this->create_activity();
        $first = $this->seed_file_api_message($cmid);
        $second = $this->seed_file_api_message($cmid);
        $context = context_module::instance($cmid);
        anhangablage::store($this->image_data_uri(), $context, (int) $first->get('id'));
        anhangablage::store($this->image_data_uri(), $context, (int) $second->get('id'));

        anhangablage::delete_for_messages($cmid, [(int) $first->get('id')]);

        $this->assertSame(0, $this->count_files_for_message($cmid, (int) $first->get('id')));
        $this->assertSame(1, $this->count_files_for_message($cmid, (int) $second->get('id')));
    }

    /**
     * Build a course with an activity and three enrolled users: the conversation
     * owner (student), a fellow student without teacher rights, and a teacher holding
     * `viewstudentchats`. Returns everything the access tests need.
     *
     * @return array{cmid: int, owner: \stdClass, stranger: \stdClass, teacher: \stdClass, message: message}
     */
    private function setup_access_scenario(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $owner = $generator->create_user();
        $stranger = $generator->create_user();
        $teacher = $generator->create_user();
        $generator->enrol_user($owner->id, $course->id, 'student');
        $generator->enrol_user($stranger->id, $course->id, 'student');
        $generator->enrol_user($teacher->id, $course->id, 'teacher');

        $message = $this->seed_file_api_message($cmid, (int) $owner->id);
        anhangablage::store($this->image_data_uri(), context_module::instance($cmid), (int) $message->get('id'));

        return ['cmid' => $cmid, 'owner' => $owner, 'stranger' => $stranger, 'teacher' => $teacher, 'message' => $message];
    }

    /**
     * AC: the person the conversation belongs to may access the file.
     */
    public function test_owner_can_access_the_attachment(): void {
        $scenario = $this->setup_access_scenario();
        $context = context_module::instance($scenario['cmid']);
        $messageid = (int) $scenario['message']->get('id');

        $this->assertTrue(anhangablage::can_access_message($messageid, $context, (int) $scenario['owner']->id));
    }

    /**
     * AC: a teacher holding `viewstudentchats` may access the file.
     */
    public function test_teacher_with_viewstudentchats_can_access_the_attachment(): void {
        $scenario = $this->setup_access_scenario();
        $context = context_module::instance($scenario['cmid']);
        $messageid = (int) $scenario['message']->get('id');

        $this->assertTrue(has_capability('local/ai_task_guide:viewstudentchats', $context, $scenario['teacher']->id));
        $this->assertTrue(anhangablage::can_access_message($messageid, $context, (int) $scenario['teacher']->id));
    }

    /**
     * AC: a fellow student without the teacher right is refused — no second access channel.
     */
    public function test_stranger_is_refused_access(): void {
        $scenario = $this->setup_access_scenario();
        $context = context_module::instance($scenario['cmid']);
        $messageid = (int) $scenario['message']->get('id');

        $this->assertFalse(anhangablage::can_access_message($messageid, $context, (int) $scenario['stranger']->id));
    }

    /**
     * AC: an unknown message id is refused.
     */
    public function test_unknown_message_is_refused(): void {
        $scenario = $this->setup_access_scenario();
        $context = context_module::instance($scenario['cmid']);

        $this->assertFalse(anhangablage::can_access_message(999999, $context, (int) $scenario['owner']->id));
    }

    /**
     * AC: an item id from another activity cannot be served under a foreign context,
     * even by that activity's owner — the message must belong to the served context.
     */
    public function test_message_from_another_activity_is_refused_under_foreign_context(): void {
        $scenario = $this->setup_access_scenario();
        $othercmid = $this->create_activity();
        $foreigncontext = context_module::instance($othercmid);
        $messageid = (int) $scenario['message']->get('id');

        $this->assertFalse(anhangablage::can_access_message($messageid, $foreigncontext, (int) $scenario['owner']->id));
    }
}
