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
 * Tests for the Aufgabenchat-Lesevertrag (Issue #174, extended for Issue #178).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use context_module;
use local_ai_task_guide\conversation;
use local_ai_task_guide\message;
use required_capability_exception;

/**
 * Tests for {@see lesevertrag}.
 *
 * @covers \local_ai_task_guide\local\lesevertrag
 */
final class lesevertrag_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course + page activity and return [course, cmid].
     *
     * @return array{0: \stdClass, 1: int}
     */
    private function create_course_with_activity(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $page = $gen->create_module('page', ['course' => $course->id]);

        return [$course, (int) $page->cmid];
    }

    /**
     * Insert a message into a user's conversation for an activity.
     *
     * @param int    $cmid           Course module id.
     * @param int    $userid         Owner user id.
     * @param string $sender         message::SENDER_STUDENT or message::SENDER_BOT.
     * @param string $text           Message text.
     * @param string $attachment     Optional data URI (stored via Anhangablage).
     * @param string $attachmenttype Optional type.
     * @return message
     */
    private function insert_message(
        int $cmid,
        int $userid,
        string $sender,
        string $text,
        string $attachment = '',
        string $attachmenttype = ''
    ): message {
        $conv = conversation::get_for_cmid_and_user($cmid, $userid);
        if ($conv === null) {
            $conv = new conversation(0, (object) ['cmid' => $cmid, 'userid' => $userid]);
            $conv->create();
        }
        $msg = new message(0, (object) [
            'conversationid' => $conv->get('id'),
            'sender' => $sender,
            'message' => $text,
            'attachment' => '',
            'attachmenttype' => $attachmenttype,
        ]);
        $msg->create();
        if ($attachment !== '') {
            anhangablage::store($attachment, context_module::instance($cmid), (int) $msg->get('id'));
        }

        return $msg;
    }

    /**
     * Minimal valid PNG data URI.
     */
    private function image_data_uri(): string {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgAAIAAAUAAen63NgAAAAASUVORK5CYII=';
    }

    // --- AC: eigener Chat ---

    /**
     * A student reading their own chat receives their messages, oldest first.
     */
    public function test_own_chat_returns_messages_oldest_first(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $context = context_module::instance($cmid);

        $first = $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, 'Frage');
        $second = $this->insert_message($cmid, $student->id, message::SENDER_BOT, 'Antwort');

        $messages = lesevertrag::get_messages($cmid, $student->id, $student->id, $context);

        $this->assertCount(2, $messages);
        $this->assertSame((int) $first->get('id'), $messages[0]['id']);
        $this->assertSame((int) $second->get('id'), $messages[1]['id']);
    }

    // --- AC: fremder Chat ohne Recht ---

    /**
     * Requesting a foreign chat without viewstudentchats throws.
     */
    public function test_foreign_chat_without_capability_throws(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $outsider = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($outsider->id, $course->id, 'student');
        $context = context_module::instance($cmid);

        $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, 'Frage');

        $this->expectException(required_capability_exception::class);
        lesevertrag::get_messages($cmid, $student->id, $outsider->id, $context);
    }

    // --- AC: fremder Chat mit Recht ---

    /**
     * A teacher with viewstudentchats can read a student's chat.
     */
    public function test_foreign_chat_with_capability_returns_messages(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $context = context_module::instance($cmid);

        $this->assertTrue(
            has_capability('local/ai_task_guide:viewstudentchats', $context, $teacher->id),
            'editingteacher must hold viewstudentchats'
        );

        $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, 'Frage');

        $messages = lesevertrag::get_messages($cmid, $student->id, $teacher->id, $context);

        $this->assertCount(1, $messages);
        $this->assertSame('student', $messages[0]['sender']);
    }

    // --- AC: leerer Chat ---

    /**
     * A non-existent Aufgabenchat returns an empty list, not an error.
     */
    public function test_missing_chat_returns_empty_array(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $context = context_module::instance($cmid);

        $messages = lesevertrag::get_messages($cmid, $student->id, $student->id, $context);

        $this->assertSame([], $messages);
    }

    // --- AC: Anhang aus der Anhangablage ---

    /**
     * An attachment stored in the Anhangablage is resolved to a data URI.
     */
    public function test_attachment_from_anhangablage_is_resolved(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $context = context_module::instance($cmid);

        $this->insert_message(
            $cmid,
            $student->id,
            message::SENDER_STUDENT,
            'Mit Anhang',
            $this->image_data_uri(),
            message::ATTACHMENTTYPE_IMAGE
        );

        $messages = lesevertrag::get_messages($cmid, $student->id, $student->id, $context);

        $this->assertCount(1, $messages);
        $this->assertStringStartsWith('data:image/', $messages[0]['attachment']);
    }

    // --- AC: Anhang aus dem alten Textfeld ---

    /**
     * An attachment stored in the legacy text column (old format) is also resolved.
     */
    public function test_attachment_from_legacy_text_field_is_resolved(): void {
        global $DB;

        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $context = context_module::instance($cmid);

        // Insert via DB directly to simulate old-format attachment in text column.
        $conv = new conversation(0, (object) ['cmid' => $cmid, 'userid' => $student->id]);
        $conv->create();
        $legacydatauri = $this->image_data_uri();
        $msg = new message(0, (object) [
            'conversationid' => $conv->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Legacy',
            'attachment' => $legacydatauri,
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);
        $msg->create();

        // Migrate legacy text-column attachment to file API (as upgrade step would do).
        ob_start();
        anhangablage::migrate_legacy_attachments();
        ob_end_clean();

        $messages = lesevertrag::get_messages($cmid, $student->id, $student->id, $context);

        $this->assertCount(1, $messages);
        $this->assertStringStartsWith(
            'data:image/',
            $messages[0]['attachment'],
            'Legacy text-column attachment must be returned as data URI after migration'
        );
    }

    // --- AC: Vermerk bei ausgebliebener Antwort ---

    // -----------------------------------------------------------------------
    // get_message_records() — Teacher-View entry point (Issue #178)
    // -----------------------------------------------------------------------

    /**
     * A teacher without viewstudentchats cannot read a student's messages through
     * the teacher-view entry point — same authorization as get_messages().
     *
     * This covers Issue #178 AC: "Eine Lehrkraft ohne das Recht, Schülerchats zu
     * sehen, erhält über diesen Weg keine fremden Nachrichten."
     */
    public function test_get_message_records_foreign_chat_without_capability_throws(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $outsider = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($outsider->id, $course->id, 'student');
        $context = context_module::instance($cmid);

        $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, 'Frage');

        $this->expectException(required_capability_exception::class);
        lesevertrag::get_message_records($cmid, $student->id, $outsider->id, $context);
    }

    /**
     * A teacher with viewstudentchats receives message objects, oldest first.
     */
    public function test_get_message_records_teacher_receives_message_objects(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $context = context_module::instance($cmid);

        $first = $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, 'Frage');
        $second = $this->insert_message($cmid, $student->id, message::SENDER_BOT, 'Antwort');

        $records = lesevertrag::get_message_records($cmid, $student->id, $teacher->id, $context);

        $this->assertCount(2, $records);
        $this->assertContainsOnlyInstancesOf(message::class, $records);
        $this->assertSame((int) $first->get('id'), (int) $records[0]->get('id'));
        $this->assertSame((int) $second->get('id'), (int) $records[1]->get('id'));
    }

    /**
     * An orphaned student message — no bot reply following it carries the orphaned note;
     * one with a bot reply does not.
     */
    public function test_orphaned_note_derived_for_student_message_without_bot_reply(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $context = context_module::instance($cmid);

        $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, 'Frage mit Antwort');
        $this->insert_message($cmid, $student->id, message::SENDER_BOT, 'Antwort');
        $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, 'Frage ohne Antwort');

        $messages = lesevertrag::get_messages($cmid, $student->id, $student->id, $context);

        $this->assertCount(3, $messages);
        $this->assertSame('', $messages[0]['orphanednote'], 'Student with bot reply: no note');
        $this->assertSame('', $messages[1]['orphanednote'], 'Bot message: no note');
        $this->assertNotSame('', $messages[2]['orphanednote'], 'Orphaned student message: must carry note');
    }
}
