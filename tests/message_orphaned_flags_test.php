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
 * Unit tests for the read-time derivation of orphaned student messages (issue #169).
 *
 * A student message is orphaned when no bot message follows it — the visible
 * consequence of the "student message is persisted before the AI request" order
 * when the AI request fails. The derivation is a pure function over the
 * chronological message list: nothing is stored, no schema change.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

/**
 * Tests for {@see message::orphaned_flags()}.
 *
 * @covers \local_ai_task_guide\message
 */
final class message_orphaned_flags_test extends \basic_testcase {
    /**
     * Build a fake message without DB access — mirrors
     * {@see \local_ai_task_guide\output\dashboard_chats_test::fake_message()}.
     *
     * @param string $sender The message sender.
     * @return message
     */
    private function fake_message(string $sender): message {
        return new message(0, (object) [
            'conversationid' => 1,
            'sender' => $sender,
            'message' => 'Text',
        ]);
    }

    /**
     * An empty message list yields no flags.
     */
    public function test_empty_list_has_no_flags(): void {
        $this->assertSame([], message::orphaned_flags([]));
    }

    /**
     * A student message a bot message follows is answered — no orphan flag.
     */
    public function test_answered_student_message_is_not_flagged(): void {
        $flags = message::orphaned_flags([
            $this->fake_message(message::SENDER_STUDENT),
            $this->fake_message(message::SENDER_BOT),
        ]);

        $this->assertSame([false, false], $flags);
    }

    /**
     * A trailing student message no bot message follows is orphaned — the
     * failed-AI-request case the note exists for.
     */
    public function test_trailing_student_message_is_flagged(): void {
        $flags = message::orphaned_flags([
            $this->fake_message(message::SENDER_STUDENT),
            $this->fake_message(message::SENDER_BOT),
            $this->fake_message(message::SENDER_STUDENT),
        ]);

        $this->assertSame([false, false, true], $flags);
    }

    /**
     * Every student message after the last bot reply is orphaned — each one
     * individually lacked an answer.
     */
    public function test_all_student_messages_after_the_last_bot_are_flagged(): void {
        $flags = message::orphaned_flags([
            $this->fake_message(message::SENDER_STUDENT),
            $this->fake_message(message::SENDER_BOT),
            $this->fake_message(message::SENDER_STUDENT),
            $this->fake_message(message::SENDER_STUDENT),
        ]);

        $this->assertSame([false, false, true, true], $flags);
    }

    /**
     * A student message with another student message (but a later bot reply)
     * after it is answered — "no bot message follows" reads to the end of the
     * list, not just at the immediate successor.
     */
    public function test_student_message_with_a_later_bot_reply_is_not_flagged(): void {
        $flags = message::orphaned_flags([
            $this->fake_message(message::SENDER_STUDENT),
            $this->fake_message(message::SENDER_STUDENT),
            $this->fake_message(message::SENDER_BOT),
        ]);

        $this->assertSame([false, false, false], $flags);
    }

    /**
     * Bot messages are never flagged — the note belongs to student messages.
     */
    public function test_bot_messages_are_never_flagged(): void {
        $flags = message::orphaned_flags([
            $this->fake_message(message::SENDER_BOT),
            $this->fake_message(message::SENDER_BOT),
        ]);

        $this->assertSame([false, false], $flags);
    }

    /**
     * The flags are a 0-based values list aligned with the input order, even
     * when the input keys are not (message lists keyed by record id).
     */
    public function test_flags_are_a_zero_based_list_aligned_with_the_input(): void {
        $messages = [
            11 => $this->fake_message(message::SENDER_STUDENT),
            17 => $this->fake_message(message::SENDER_STUDENT),
        ];

        $this->assertSame([true, true], message::orphaned_flags($messages));
    }
}
