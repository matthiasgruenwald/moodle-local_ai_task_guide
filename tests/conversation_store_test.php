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

use context_module;
use local_ai_task_guide\local\anhangablage;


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

    /**
     * Issue #5: a message can carry a single attachment (data URI + original kind),
     * stored and retrievable as-is (acceptance criterion: "Conversation-Store speichert
     * Bild- und PDF-als-Bild-Anhaenge korrekt mit Originaltyp").
     */
    public function test_message_with_attachment_is_stored_with_data_and_type(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Was zeigt dieses Bild?',
            'attachment' => 'data:image/png;base64,aGVsbG8=',
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);
        $message->create();

        $stored = message::get_for_conversation((int) $conversation->get('id'))[0];

        $this->assertSame('data:image/png;base64,aGVsbG8=', $stored->get('attachment'));
        $this->assertSame(message::ATTACHMENTTYPE_IMAGE, $stored->get('attachmenttype'));
    }

    /**
     * Issue #5: a single-page PDF attachment is stored as a rendered image, but its
     * original kind ('pdf') is preserved so the UI can label it correctly (AC: "Originaltyp
     * bleibt erhalten — analog zum bestehenden moo-gpt-Verhalten").
     */
    public function test_pdf_attachment_preserves_original_type(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Was steht auf Seite 1?',
            'attachment' => 'data:image/jpeg;base64,aGVsbG8=',
            'attachmenttype' => message::ATTACHMENTTYPE_PDF,
        ]);
        $message->create();

        $stored = message::get_for_conversation((int) $conversation->get('id'))[0];

        $this->assertSame(message::ATTACHMENTTYPE_PDF, $stored->get('attachmenttype'));
    }

    /**
     * A message without an attachment stores empty attachment fields — defense in
     * depth: the persistent must not require attachment data for ordinary text turns.
     */
    public function test_message_without_attachment_has_empty_attachment_fields(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Nur Text, kein Anhang.',
        ]);
        $message->create();

        $stored = message::get_for_conversation((int) $conversation->get('id'))[0];

        $this->assertSame('', $stored->get('attachment'));
        $this->assertSame('', $stored->get('attachmenttype'));
    }

    /**
     * An attachment without a declared type is rejected — defense in depth against
     * half-filled, ambiguous attachment records.
     */
    public function test_attachment_without_type_is_rejected(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Was zeigt dieses Bild?',
            'attachment' => 'data:image/png;base64,aGVsbG8=',
        ]);

        $this->assertFalse($message->is_valid());
        $this->assertArrayHasKey('attachmenttype', $message->get_errors());
    }

    /**
     * Issue #114: a declared attachment type with an empty attachment column is the
     * File-API storage shape — the bytes live in the Anhangablage, so the record is
     * consistent and valid. The previous "type without attachment" rejection no longer
     * applies; only a filled column without a type stays invalid (see the test above).
     */
    public function test_attachment_type_with_empty_column_is_valid_file_api_shape(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Was zeigt dieses Bild?',
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);

        $this->assertTrue($message->is_valid());
        $message->create();

        $stored = message::get_for_conversation((int) $conversation->get('id'))[0];
        $this->assertSame('', $stored->get('attachment'));
        $this->assertSame(message::ATTACHMENTTYPE_IMAGE, $stored->get('attachmenttype'));
    }

    /**
     * Issue #114: an attachment-only message (empty text, declared type, empty column)
     * is valid — the empty-message check treats a declared attachment type as content,
     * mirroring the external function's in-memory attachment gate.
     */
    public function test_attachment_only_message_with_empty_column_is_valid(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => '',
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);

        $this->assertTrue($message->is_valid());
    }

    /**
     * An unknown attachment type is rejected — only 'image' and 'pdf' are valid kinds.
     */
    public function test_invalid_attachment_type_is_rejected(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Was zeigt dieser Anhang?',
            'attachment' => 'data:application/pdf;base64,aGVsbG8=',
            'attachmenttype' => 'video',
        ]);

        $this->assertFalse($message->is_valid());
        $this->assertArrayHasKey('attachmenttype', $message->get_errors());
    }

    /**
     * Create a course with a page activity and return its cmid — the real module
     * context the Anhangablage needs to store files (Issue #150 entry-point tests).
     *
     * @return int The course module id.
     */
    private function create_activity(): int {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        return (int) $page->cmid;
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
     * Count the Anhangablage files stored for a message in its activity context.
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
     * Issue #150 Anfügen: appending a plain text message persists it and returns
     * the stored record, with both attachment fields empty.
     */
    public function test_append_message_persists_a_text_message(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $stored = $conversation->append_message(message::SENDER_STUDENT, 'Wie löse ich Aufgabe 2?');

        $this->assertTrue($stored->get('id') > 0);
        $this->assertSame(message::SENDER_STUDENT, $stored->get('sender'));
        $this->assertSame('Wie löse ich Aufgabe 2?', $stored->get('message'));
        $this->assertSame('', $stored->get('attachment'));
        $this->assertSame('', $stored->get('attachmenttype'));

        $messages = message::get_for_conversation((int) $conversation->get('id'));
        $this->assertCount(1, $messages);
        $this->assertSame($stored->get('id'), $messages[0]->get('id'));
    }

    /**
     * Issue #150 Anfügen: an attachment is stored in the Anhangablage while the
     * TEXT column stays empty and the original kind is kept — the invariant is
     * enforced by the entry point itself, not by the caller.
     */
    public function test_append_message_with_attachment_enforces_the_anhangablage_invariant(): void {
        $cmid = $this->create_activity();
        $conversation = conversation::get_or_create_for_cmid_and_user($cmid, 5);
        $datauri = $this->image_data_uri();

        $stored = $conversation->append_message(
            message::SENDER_STUDENT,
            'Was zeigt dieses Bild?',
            $datauri,
            message::ATTACHMENTTYPE_IMAGE
        );

        $this->assertSame('', $stored->get('attachment'));
        $this->assertSame(message::ATTACHMENTTYPE_IMAGE, $stored->get('attachmenttype'));
        $this->assertSame(1, $this->count_files_for_message($cmid, (int) $stored->get('id')));
        $this->assertSame($datauri, anhangablage::data_uri_for_message($stored));
    }

    /**
     * Issue #150 Anfügen: at most one file per message — appending a message with
     * an attachment never accumulates files, exactly one is stored.
     */
    public function test_append_message_stores_at_most_one_file(): void {
        $cmid = $this->create_activity();
        $conversation = conversation::get_or_create_for_cmid_and_user($cmid, 5);

        $withattachment = $conversation->append_message(
            message::SENDER_STUDENT,
            'Mit Anhang.',
            $this->image_data_uri(),
            message::ATTACHMENTTYPE_IMAGE
        );
        $withoutattachment = $conversation->append_message(message::SENDER_STUDENT, 'Ohne Anhang.');

        $this->assertSame(1, $this->count_files_for_message($cmid, (int) $withattachment->get('id')));
        $this->assertSame(0, $this->count_files_for_message($cmid, (int) $withoutattachment->get('id')));
    }

    /**
     * Issue #150 Verlauf: the history is capped at the context length, keeps the
     * newest messages oldest first, and is already mapped to the sender roles the
     * AI manager expects ('user'/'assistant').
     */
    public function test_history_is_capped_and_pre_mapped_to_ai_sender_roles(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);
        $conversation->append_message(message::SENDER_STUDENT, 'alt');
        $conversation->append_message(message::SENDER_BOT, 'alte Antwort');
        $conversation->append_message(message::SENDER_STUDENT, 'neu');
        $conversation->append_message(message::SENDER_BOT, 'neue Antwort');

        $history = $conversation->history(2);

        $this->assertSame([
            ['sender' => 'user', 'message' => 'neu'],
            ['sender' => 'assistant', 'message' => 'neue Antwort'],
        ], $history);
    }

    /**
     * Issue #150 Verlauf: a cap larger than the conversation returns the whole
     * history, oldest first and pre-mapped.
     */
    public function test_history_with_a_large_cap_returns_everything_oldest_first(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);
        $conversation->append_message(message::SENDER_STUDENT, 'Erste Frage.');
        $conversation->append_message(message::SENDER_BOT, 'Erste Antwort.');
        $conversation->append_message(message::SENDER_STUDENT, 'Zweite Frage.');

        $history = $conversation->history(8);

        $this->assertSame([
            ['sender' => 'user', 'message' => 'Erste Frage.'],
            ['sender' => 'assistant', 'message' => 'Erste Antwort.'],
            ['sender' => 'user', 'message' => 'Zweite Frage.'],
        ], $history);
    }

    /**
     * Issue #150 Verlauf: a conversation without any messages yields an empty history.
     */
    public function test_history_of_an_empty_conversation_is_empty(): void {
        $conversation = conversation::get_or_create_for_cmid_and_user(101, 5);

        $this->assertSame([], $conversation->history(8));
    }

    /**
     * Issue #168 Kontextlänge-Regeln: the context length has a named default and a
     * named upper bound (issue #147) that is a real cap: strictly above the default,
     * so ordinary teacher choices stay untouched. Both live here in the Gesprächsspeicher.
     */
    public function test_context_length_rules_have_named_default_and_upper_bound(): void {
        $this->assertTrue(defined(conversation::class . '::DEFAULT_CONTEXT_LENGTH'));
        $this->assertTrue(defined(conversation::class . '::MAX_CONTEXT_LENGTH'));
        $this->assertSame(8, conversation::DEFAULT_CONTEXT_LENGTH);
        $this->assertSame(20, conversation::MAX_CONTEXT_LENGTH);
        $this->assertGreaterThan(conversation::DEFAULT_CONTEXT_LENGTH, conversation::MAX_CONTEXT_LENGTH);
    }

    /**
     * Issue #168 Kontextlänge-Regeln: teacher context-length input is capped into
     * [1, MAX_CONTEXT_LENGTH] (issue #147) — pathological values are cut at the named
     * upper bound, the lower bound 1 remains. Behaviour unchanged from the previous
     * send_message rule (Invarianzbeweis).
     *
     * @param int $input The teacher-supplied context length.
     * @param int $expected The capped value.
     * @dataProvider context_length_cap_provider
     */
    public function test_context_length_is_capped_between_one_and_the_upper_bound(int $input, int $expected): void {
        $this->assertSame($expected, conversation::cap_context_length($input));
    }

    /**
     * Data provider for the context-length cap: below/at/above both bounds.
     *
     * @return array[]
     */
    public static function context_length_cap_provider(): array {
        $max = conversation::MAX_CONTEXT_LENGTH;

        return [
            'pathologically large is cut at the upper bound' => [999999, $max],
            'one above the upper bound is cut' => [$max + 1, $max],
            'the upper bound itself stays' => [$max, $max],
            'an ordinary teacher choice stays' => [8, 8],
            'the lower bound itself stays' => [1, 1],
            'zero is raised to the lower bound' => [0, 1],
            'negative values are raised to the lower bound' => [-5, 1],
        ];
    }
}
