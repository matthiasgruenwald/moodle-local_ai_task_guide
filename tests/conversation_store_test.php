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
 * Unit tests for the Aufgabenbot conversation store (conversation + message persistents).
 *
 * Covers acceptance criterion "Konversationsverlauf ist eigenstaendig gespeichert
 * (eigene Tabelle/Store), pro Schueler und Aktivitaet, getrennt von block_ai_chat"
 * from issue #3.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see conversation} and {@see message}.
 *
 * @covers \local_ai_task_guide\conversation
 * @covers \local_ai_task_guide\message
 */
final class conversation_store_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * No conversation exists yet for an activity/student combination that never chatted.
     */
    public function test_no_conversation_exists_initially(): void {
        $this->assertNull(conversation::get_for_cmid_and_user(101, 5));
    }

    /**
     * Fetching or creating returns a fresh, persisted conversation when none exists.
     */
    public function test_get_or_create_creates_a_new_conversation(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $this->assertTrue($conversation->get('id') > 0);
        $this->assertSame(101, $conversation->get('cmid'));
        $this->assertSame(5, $conversation->get('userid'));
        $this->assertNotNull(conversation::get_for_cmid_and_user(101, 5));
    }

    /**
     * Fetching or creating reuses the existing conversation — exactly one per (cmid, userid),
     * matching the unique key in install.xml ("eigene Tabelle/Store, pro Schueler und Aktivitaet").
     */
    public function test_get_or_create_reuses_existing_conversation(): void {
        $first = conversation::get_or_create_for_cmid_and_user(101, 5);
        $second = conversation::get_or_create_for_cmid_and_user(101, 5);

        $this->assertSame($first->get('id'), $second->get('id'));
        $this->assertSame(1, conversation::count_records(['cmid' => 101, 'userid' => 5]));
    }

    /**
     * Conversations are scoped per student and per activity — different students or
     * activities get their own, isolated conversations.
     */
    public function test_conversations_are_scoped_per_student_and_activity(): void {
        $studentaconv = conversation::get_or_create_for_cmid_and_user(101, 5);
        $studentbconv = conversation::get_or_create_for_cmid_and_user(101, 6);
        $otheractivityconv = conversation::get_or_create_for_cmid_and_user(202, 5);

        $this->assertNotSame($studentaconv->get('id'), $studentbconv->get('id'));
        $this->assertNotSame($studentaconv->get('id'), $otheractivityconv->get('id'));
        $this->assertSame(3, conversation::count_records());
    }

    /**
     * Text messages can be stored for both student and bot senders, and are retrieved
     * in chronological order (Acceptance criterion: "Konversationsspeicherung mit Textnachrichten").
     */
    public function test_text_messages_are_stored_and_retrieved_in_order(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $first = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Wie löse ich Aufgabe 2?',
        ]);
        $first->create();

        $second = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_BOT,
            'message' => 'Schauen wir uns die Angabe gemeinsam an.',
        ]);
        $second->create();

        $messages = message::get_for_conversation((int) $conversation->get('id'));

        $this->assertCount(2, $messages);
        $this->assertSame(message::SENDER_STUDENT, $messages[0]->get('sender'));
        $this->assertSame('Wie löse ich Aufgabe 2?', $messages[0]->get('message'));
        $this->assertSame(message::SENDER_BOT, $messages[1]->get('sender'));
        $this->assertSame('Schauen wir uns die Angabe gemeinsam an.', $messages[1]->get('message'));
    }

    /**
     * Messages with an invalid sender are rejected (defense in depth).
     */
    public function test_message_with_invalid_sender_is_rejected(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => 'teacher',
            'message' => 'Das sollte nicht gehen.',
        ]);

        $this->assertFalse($message->is_valid());
        $errors = $message->get_errors();
        $this->assertArrayHasKey('sender', $errors);
    }

    /**
     * Empty messages are rejected — defense in depth on top of client-side/external function checks.
     */
    public function test_empty_message_is_rejected(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => '   ',
        ]);

        $this->assertFalse($message->is_valid());
        $errors = $message->get_errors();
        $this->assertArrayHasKey('message', $errors);
    }

    /**
     * Overlong messages are rejected — defense in depth against pathological inputs.
     */
    public function test_overlong_message_is_rejected(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => str_repeat('a', message::MAX_MESSAGE_LENGTH + 1),
        ]);

        $this->assertFalse($message->is_valid());
        $errors = $message->get_errors();
        $this->assertArrayHasKey('message', $errors);
    }
}
