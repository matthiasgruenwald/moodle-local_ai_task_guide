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
 * Unit tests for the Schuelerchat overview (Aufgabenchatbot-Dashboard, issue #6).
 *
 * Covers acceptance criterion "Lehrkraft mit viewstudentchats sieht
 * Schuelerchats gruppiert nach Schueler inkl. aller Nachrichtentypen" —
 * the deep, pure grouping module is unit-tested independently of capability
 * enforcement and rendering (PRD Testing Decisions: "prefer deep, testable
 * modules").
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\conversation;
use local_ai_task_guide\message;


/**
 * Tests for {@see schuelerchat_overview}.
 *
 * @covers \local_ai_task_guide\local\schuelerchat_overview
 */
final class schuelerchat_overview_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Append a message to a conversation.
     *
     * @param int $conversationid
     * @param string $sender
     * @param string $text
     * @param string $attachment
     * @param string $attachmenttype
     * @param int|null $timecreated Explicit creation timestamp, to deterministically
     *                               order messages created within the same test
     *                               (real-clock timestamps can collide within the
     *                               same second).
     * @return message
     */
    private function add_message(
        int $conversationid,
        string $sender,
        string $text,
        string $attachment = '',
        string $attachmenttype = '',
        ?int $timecreated = null
    ): message {
        $message = new message(0, (object) [
            'conversationid' => $conversationid,
            'sender' => $sender,
            'message' => $text,
            'attachment' => $attachment,
            'attachmenttype' => $attachmenttype,
        ]);
        $message->create();

        if ($timecreated !== null) {
            // Persistent::update() always overwrites timecreated/timemodified with
            // time(), so a direct DB write is the only way to backdate a message
            // deterministically in a test.
            global $DB;
            $DB->set_field(message::TABLE, 'timecreated', $timecreated, ['id' => $message->get('id')]);
            $message = new message((int) $message->get('id'));
        }

        return $message;
    }

    /**
     * No Schuelerchats exist yet for an activity nobody has chatted in.
     */
    public function test_returns_empty_for_activity_without_chats(): void {
        $this->assertSame([], schuelerchat_overview::for_cmid(101));
    }

    /**
     * Chats are grouped by student, each group containing its conversation and
     * messages in chronological order, including text and attachment messages
     * (Acceptance criterion: "inkl. aller Nachrichtentypen").
     */
    public function test_groups_chats_by_student_with_messages_in_order(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $alice = $generator->create_user(['firstname' => 'Alice', 'lastname' => 'Adler']);
        $bob = $generator->create_user(['firstname' => 'Bob', 'lastname' => 'Bauer']);
        $generator->enrol_user($alice->id, $course->id, 'student');
        $generator->enrol_user($bob->id, $course->id, 'student');

        $aliceconv = conversation::get_or_create_for_cmid_and_user($cmid, (int) $alice->id);
        $this->add_message((int) $aliceconv->get('id'), message::SENDER_STUDENT, 'Wie löse ich Aufgabe 2?');
        $this->add_message((int) $aliceconv->get('id'), message::SENDER_BOT, 'Schau dir den Nenner an.');
        $this->add_message(
            (int) $aliceconv->get('id'),
            message::SENDER_STUDENT,
            'Hier ist mein Foto:',
            'data:image/png;base64,iVBORw0KGgo=',
            message::ATTACHMENTTYPE_IMAGE
        );

        $bobconv = conversation::get_or_create_for_cmid_and_user($cmid, (int) $bob->id);
        $this->add_message((int) $bobconv->get('id'), message::SENDER_STUDENT, 'Was bedeutet "kuerzen"?');

        $groups = schuelerchat_overview::for_cmid($cmid);

        $this->assertCount(2, $groups);

        [$first, $second] = $groups;
        $this->assertSame((int) $alice->id, (int) $first->user->id);
        $this->assertSame((int) $aliceconv->get('id'), (int) $first->conversation->get('id'));
        $this->assertCount(3, $first->messages);
        $this->assertSame('Wie löse ich Aufgabe 2?', $first->messages[0]->get('message'));
        $this->assertSame('Schau dir den Nenner an.', $first->messages[1]->get('message'));
        $this->assertSame(message::ATTACHMENTTYPE_IMAGE, $first->messages[2]->get('attachmenttype'));

        $this->assertSame((int) $bob->id, (int) $second->user->id);
        $this->assertCount(1, $second->messages);
        $this->assertSame('Was bedeutet "kuerzen"?', $second->messages[0]->get('message'));
    }

    /**
     * Groups default to last activity descending (Issue #55) — the student
     * whose conversation received the most recent message (by any sender) comes
     * first, regardless of student full name.
     */
    public function test_groups_are_ordered_by_lastactivity_descending_by_default(): void {
        [$zoeconv, $annaconv, $now] = $this->create_two_student_chats();
        $this->add_message((int) $zoeconv->get('id'), message::SENDER_STUDENT, 'Frage von Zoe', '', '', $now - 100);
        $this->add_message((int) $annaconv->get('id'), message::SENDER_STUDENT, 'Frage von Anna', '', '', $now);

        $cmid = (int) $zoeconv->get('cmid');
        $groups = schuelerchat_overview::for_cmid($cmid);

        // Anna's message was created after Zoe's, so Anna (more recent activity) comes first.
        $this->assertSame(['Anna Arnold', 'Zoe Ziegler'], array_map(fn($group) => fullname($group->user), $groups));
    }

    /**
     * Create two students ("Zoe Ziegler" and "Anna Arnold") enrolled in a fresh
     * course/activity, each with their own (still messageless) conversation, for
     * the sort-order tests (Issue #56).
     *
     * @return array{0: conversation, 1: conversation, 2: int} Zoe's conversation,
     *         Anna's conversation, and the current timestamp.
     */
    private function create_two_student_chats(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $zoe = $generator->create_user(['firstname' => 'Zoe', 'lastname' => 'Ziegler']);
        $anna = $generator->create_user(['firstname' => 'Anna', 'lastname' => 'Arnold']);
        $generator->enrol_user($zoe->id, $course->id, 'student');
        $generator->enrol_user($anna->id, $course->id, 'student');

        $zoeconv = conversation::get_or_create_for_cmid_and_user($cmid, (int) $zoe->id);
        $annaconv = conversation::get_or_create_for_cmid_and_user($cmid, (int) $anna->id);

        return [$zoeconv, $annaconv, time()];
    }

    /**
     * All six Issue #56 sort combinations (firstname/lastname/lastactivity ×
     * asc/desc) produce the expected student order.
     *
     * @dataProvider sort_combination_provider
     * @param string $sortby
     * @param string $sortdir
     * @param string[] $expectedorder Expected full names, in order.
     */
    public function test_sorts_groups_by_key_and_direction(string $sortby, string $sortdir, array $expectedorder): void {
        [$zoeconv, $annaconv, $now] = $this->create_two_student_chats();
        // Zoe's last message is older than Anna's, so lastactivity and
        // alphabetical order disagree — this is what makes the six
        // combinations distinguishable.
        $this->add_message((int) $zoeconv->get('id'), message::SENDER_STUDENT, 'Frage von Zoe', '', '', $now - 100);
        $this->add_message((int) $annaconv->get('id'), message::SENDER_STUDENT, 'Frage von Anna', '', '', $now);

        $cmid = (int) $zoeconv->get('cmid');
        $groups = schuelerchat_overview::for_cmid($cmid, $sortby, $sortdir);

        $this->assertSame($expectedorder, array_map(fn($group) => fullname($group->user), $groups));
    }

    /**
     * Data provider for {@see test_sorts_groups_by_key_and_direction()}.
     *
     * @return array<string, array{0: string, 1: string, 2: string[]}>
     */
    public static function sort_combination_provider(): array {
        return [
            'firstname asc' => [schuelerchat_overview::SORTBY_FIRSTNAME, schuelerchat_overview::SORTDIR_ASC,
                ['Anna Arnold', 'Zoe Ziegler']],
            'firstname desc' => [schuelerchat_overview::SORTBY_FIRSTNAME, schuelerchat_overview::SORTDIR_DESC,
                ['Zoe Ziegler', 'Anna Arnold']],
            'lastname asc' => [schuelerchat_overview::SORTBY_LASTNAME, schuelerchat_overview::SORTDIR_ASC,
                ['Anna Arnold', 'Zoe Ziegler']],
            'lastname desc' => [schuelerchat_overview::SORTBY_LASTNAME, schuelerchat_overview::SORTDIR_DESC,
                ['Zoe Ziegler', 'Anna Arnold']],
            'lastactivity asc' => [schuelerchat_overview::SORTBY_LASTACTIVITY, schuelerchat_overview::SORTDIR_ASC,
                ['Zoe Ziegler', 'Anna Arnold']],
            'lastactivity desc' => [schuelerchat_overview::SORTBY_LASTACTIVITY, schuelerchat_overview::SORTDIR_DESC,
                ['Anna Arnold', 'Zoe Ziegler']],
        ];
    }

    /**
     * "Letzte Aktivität" is the timestamp of the conversation's most recent
     * message regardless of sender — a bot reply after the student's last
     * message still counts as activity (Issue #55: `conversation.timemodified`
     * is unsuitable because it is never updated after creation).
     */
    public function test_lastactivity_is_timestamp_of_most_recent_message_any_sender(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $alice = $generator->create_user(['firstname' => 'Alice', 'lastname' => 'Adler']);
        $generator->enrol_user($alice->id, $course->id, 'student');

        $conv = conversation::get_or_create_for_cmid_and_user($cmid, (int) $alice->id);
        $this->add_message((int) $conv->get('id'), message::SENDER_STUDENT, 'Frage');
        $botmessage = $this->add_message((int) $conv->get('id'), message::SENDER_BOT, 'Antwort');

        $groups = schuelerchat_overview::for_cmid($cmid);

        $this->assertSame((int) $botmessage->get('timecreated'), $groups[0]->lastactivity);
    }

    /**
     * "Anzahl gesendeter Schüler-Nachrichten" counts only messages sent by the
     * student, excluding bot replies (Issue #55 sidebar metadata).
     */
    public function test_studentmessagecount_excludes_bot_messages(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;

        $alice = $generator->create_user(['firstname' => 'Alice', 'lastname' => 'Adler']);
        $generator->enrol_user($alice->id, $course->id, 'student');

        $conv = conversation::get_or_create_for_cmid_and_user($cmid, (int) $alice->id);
        $this->add_message((int) $conv->get('id'), message::SENDER_STUDENT, 'Frage 1');
        $this->add_message((int) $conv->get('id'), message::SENDER_BOT, 'Antwort');
        $this->add_message((int) $conv->get('id'), message::SENDER_STUDENT, 'Frage 2');

        $groups = schuelerchat_overview::for_cmid($cmid);

        $this->assertSame(3, count($groups[0]->messages));
        $this->assertSame(2, $groups[0]->studentmessagecount);
    }

    /**
     * Chats from other activities never leak into this activity's overview —
     * each Aufgabenbot conversation is scoped to exactly one (cmid, userid).
     */
    public function test_chats_are_scoped_to_the_activity(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $pagea = $generator->create_module('page', ['course' => $course->id]);
        $pageb = $generator->create_module('page', ['course' => $course->id]);

        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');

        $conva = conversation::get_or_create_for_cmid_and_user((int) $pagea->cmid, (int) $student->id);
        $this->add_message((int) $conva->get('id'), message::SENDER_STUDENT, 'Frage zu Aktivitaet A');

        $convb = conversation::get_or_create_for_cmid_and_user((int) $pageb->cmid, (int) $student->id);
        $this->add_message((int) $convb->get('id'), message::SENDER_STUDENT, 'Frage zu Aktivitaet B');

        $groupsa = schuelerchat_overview::for_cmid((int) $pagea->cmid);

        $this->assertCount(1, $groupsa);
        $this->assertCount(1, $groupsa[0]->messages);
        $this->assertSame('Frage zu Aktivitaet A', $groupsa[0]->messages[0]->get('message'));
    }

    /**
     * A valid sort key with an explicit direction resolves unchanged (Issue #59:
     * `resolve_sort()` is the single owner of the Sortier-Politik previously
     * duplicated in dashboard.php).
     */
    public function test_resolve_sort_keeps_valid_key_and_explicit_direction(): void {
        [$sortby, $sortdir] = schuelerchat_overview::resolve_sort(
            schuelerchat_overview::SORTBY_FIRSTNAME,
            schuelerchat_overview::SORTDIR_ASC
        );

        $this->assertSame(schuelerchat_overview::SORTBY_FIRSTNAME, $sortby);
        $this->assertSame(schuelerchat_overview::SORTDIR_ASC, $sortdir);
    }

    /**
     * A valid sort key without a direction falls back to "desc" — matching
     * dashboard.php's previous behaviour, independent of which key was given.
     */
    public function test_resolve_sort_falls_back_to_desc_when_direction_missing(): void {
        [$sortby, $sortdir] = schuelerchat_overview::resolve_sort(schuelerchat_overview::SORTBY_FIRSTNAME, null);

        $this->assertSame(schuelerchat_overview::SORTBY_FIRSTNAME, $sortby);
        $this->assertSame(schuelerchat_overview::SORTDIR_DESC, $sortdir);
    }

    /**
     * An invalid or missing sort key falls back to "lastactivity" (Issue #55's
     * original default), independent of the given direction.
     */
    public function test_resolve_sort_falls_back_to_lastactivity_for_invalid_key(): void {
        [$sortby, $sortdir] = schuelerchat_overview::resolve_sort('bogus', schuelerchat_overview::SORTDIR_ASC);

        $this->assertSame(schuelerchat_overview::SORTBY_LASTACTIVITY, $sortby);
        $this->assertSame(schuelerchat_overview::SORTDIR_ASC, $sortdir);
    }

    /**
     * Both a missing key and a missing direction fall back together.
     */
    public function test_resolve_sort_falls_back_to_lastactivity_desc_when_both_missing(): void {
        [$sortby, $sortdir] = schuelerchat_overview::resolve_sort(null, null);

        $this->assertSame(schuelerchat_overview::SORTBY_LASTACTIVITY, $sortby);
        $this->assertSame(schuelerchat_overview::SORTDIR_DESC, $sortdir);
    }

    /**
     * An invalid direction falls back to "desc", independent of the sort key.
     */
    public function test_resolve_sort_falls_back_to_desc_for_invalid_direction(): void {
        [$sortby, $sortdir] = schuelerchat_overview::resolve_sort(schuelerchat_overview::SORTBY_LASTNAME, 'bogus');

        $this->assertSame(schuelerchat_overview::SORTBY_LASTNAME, $sortby);
        $this->assertSame(schuelerchat_overview::SORTDIR_DESC, $sortdir);
    }

    /**
     * The default direction per sort key (Issue #56 sort-control links): names
     * default to ascending, last activity defaults to descending.
     *
     * @dataProvider default_sortdir_provider
     * @param string $sortby Sort key.
     * @param string $expected Expected sort direction.
     */
    public function test_default_sortdir_for_key(string $sortby, string $expected): void {
        $this->assertSame($expected, schuelerchat_overview::default_sortdir_for($sortby));
    }

    /**
     * Data provider for {@see test_default_sortdir_for_key()}.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function default_sortdir_provider(): array {
        return [
            'firstname' => [schuelerchat_overview::SORTBY_FIRSTNAME, schuelerchat_overview::SORTDIR_ASC],
            'lastname' => [schuelerchat_overview::SORTBY_LASTNAME, schuelerchat_overview::SORTDIR_ASC],
            'lastactivity' => [schuelerchat_overview::SORTBY_LASTACTIVITY, schuelerchat_overview::SORTDIR_DESC],
        ];
    }
}
