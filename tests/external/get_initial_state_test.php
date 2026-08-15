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
 * Unit tests for the get_initial_state external function (issue #119).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\external;

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\local\anhangablage;
use local_ai_task_guide\message;

/**
 * Tests for {@see get_initial_state} and {@see \local_ai_task_guide\local\aufgabenbot_fassade}.
 *
 * @covers \local_ai_task_guide\external\get_initial_state
 * @covers \local_ai_task_guide\local\aufgabenbot_fassade
 */
final class get_initial_state_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course with a visible page activity, returning course and cmid.
     *
     * @return array{0: \stdClass, 1: int} course, cmid
     */
    private function create_course_with_activity(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        return [$course, (int) $page->cmid];
    }

    /**
     * Activate an Aufgabenprofil for the given activity with identity fields.
     *
     * @param int $cmid
     * @param array $overrides Profile field overrides (title, opener, icon, uploadmode, ...).
     * @return aufgabenprofil
     */
    private function activate_profile_for(int $cmid, array $overrides = []): aufgabenprofil {
        $profile = new aufgabenprofil(0, (object) array_merge([
            'cmid' => $cmid,
            'prompt' => 'Hilf bei dieser Aufgabe.',
            'title' => 'Mathe-Bot',
            'opener' => 'Frag mich etwas zur Aufgabe.',
            'uploadmode' => aufgabenprofil::UPLOADMODE_IMAGES,
        ], $overrides));
        $profile->create();
        $profile->activate();

        return $profile;
    }

    /**
     * Enrol a fresh student in the course and switch to them.
     *
     * @param \stdClass $course
     * @return \stdClass the student user
     */
    private function enrol_and_login_student(\stdClass $course): \stdClass {
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        return $student;
    }

    /**
     * A minimal valid PNG image data URI, usable as a stand-in attachment payload.
     *
     * @return string
     */
    private function image_data_uri(): string {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgAAIAAAUAAen63NgAAAAASUVORK5CYII=';
    }

    /**
     * Insert one message into the user's conversation, optionally with a stored attachment.
     *
     * @param int $cmid The course module id.
     * @param int $userid The owning user id.
     * @param string $sender The message sender.
     * @param string $text The message text.
     * @param string $attachment Optional attachment data URI (stored via Anhangablage).
     * @param string $attachmenttype Optional attachment type.
     * @return message The persisted message.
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
            anhangablage::store($attachment, \context_module::instance($cmid), (int) $msg->get('id'));
        }

        return $msg;
    }

    /**
     * The start state carries the full structure: identity, lock status, upload mode,
     * daily limit, context-length default and the messages array (tracer bullet).
     */
    public function test_returns_full_start_state_structure(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);
        $this->enrol_and_login_student($course);

        $result = get_initial_state::execute($cmid);

        $keys = [
            'title', 'iconurl', 'hint', 'locked', 'lockeduntil', 'uploadmode',
            'dailyused', 'dailylimit', 'contextlength', 'messages',
        ];
        foreach ($keys as $key) {
            $this->assertArrayHasKey($key, $result);
        }
        $this->assertSame('Mathe-Bot', $result['title']);
        $this->assertSame('Frag mich etwas zur Aufgabe.', $result['hint']);
        $this->assertSame(aufgabenprofil::UPLOADMODE_IMAGES, $result['uploadmode']);
        $this->assertFalse($result['locked']);
        $this->assertSame(0, $result['lockeduntil']);
        $this->assertSame(conversation::DEFAULT_CONTEXT_LENGTH, $result['contextlength']);
        $this->assertIsArray($result['messages']);
    }

    /**
     * Empty title and opener fall back to the plugin defaults, and the avatar resolves
     * to a built-in fallback URL — the same identity fallbacks the widget applies.
     */
    public function test_identity_falls_back_to_defaults(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid, ['title' => '', 'opener' => '', 'icon' => '']);
        $this->enrol_and_login_student($course);

        $result = get_initial_state::execute($cmid);

        $this->assertSame(get_string('aufgabenbot_defaulttitle', 'local_ai_task_guide'), $result['title']);
        $this->assertSame(get_string('aufgabenbot_defaulthint', 'local_ai_task_guide'), $result['hint']);
        $this->assertStringContainsString('fallback1', $result['iconurl']);
    }

    /**
     * Existing messages are returned oldest first with their display shape; bot messages
     * are rendered through format_for_display and attachments resolved to data URIs.
     */
    public function test_messages_are_rendered_for_display_with_attachments(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);
        $student = $this->enrol_and_login_student($course);

        $datauri = $this->image_data_uri();
        $first = $this->insert_message(
            $cmid,
            $student->id,
            message::SENDER_STUDENT,
            'Hier mein Bild.',
            $datauri,
            message::ATTACHMENTTYPE_IMAGE
        );
        $second = $this->insert_message($cmid, $student->id, message::SENDER_BOT, 'Das ist **wichtig**.');

        $result = get_initial_state::execute($cmid);

        $this->assertCount(2, $result['messages']);

        $studentmsg = $result['messages'][0];
        $this->assertSame((int) $first->get('id'), $studentmsg['id']);
        $this->assertSame('student', $studentmsg['sender']);
        $this->assertSame('Hier mein Bild.', $studentmsg['message']);
        $this->assertSame($datauri, $studentmsg['attachment']);
        $this->assertSame(message::ATTACHMENTTYPE_IMAGE, $studentmsg['attachmenttype']);
        $this->assertSame((int) $first->get('timecreated'), $studentmsg['timecreated']);

        $botmsg = $result['messages'][1];
        $this->assertSame((int) $second->get('id'), $botmsg['id']);
        $this->assertSame('bot', $botmsg['sender']);
        $this->assertStringContainsString('<strong>wichtig</strong>', $botmsg['message']);
        $this->assertSame('', $botmsg['attachment']);
        $this->assertSame('', $botmsg['attachmenttype']);
    }

    /**
     * A fresh student with no conversation gets an empty messages list.
     */
    public function test_returns_empty_messages_for_new_student(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);
        $this->enrol_and_login_student($course);

        $result = get_initial_state::execute($cmid);

        $this->assertSame([], $result['messages']);
    }

    /**
     * An orphaned student message — no bot reply follows it — carries the
     * localized "KI-Antwort ausgeblieben" note in the reload projection,
     * derived on read; answered student messages and bot messages carry an
     * empty note (issue #169).
     */
    public function test_orphaned_student_message_carries_the_orphaned_note(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);
        $student = $this->enrol_and_login_student($course);

        $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, 'Erste Frage');
        $this->insert_message($cmid, $student->id, message::SENDER_BOT, 'Erste Antwort');
        $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, 'Zweite Frage ohne Antwort');

        $result = get_initial_state::execute($cmid);

        $this->assertCount(3, $result['messages']);
        $this->assertSame('', $result['messages'][0]['orphanednote']);
        $this->assertSame('', $result['messages'][1]['orphanednote']);
        $this->assertSame(
            get_string('aufgabenbot_orphanednote', 'local_ai_task_guide'),
            $result['messages'][2]['orphanednote']
        );
    }

    /**
     * A fully answered conversation carries no orphaned note at all (issue #169):
     * the note only ever appears for messages no bot reply followed.
     */
    public function test_answered_conversation_carries_no_orphaned_note(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);
        $student = $this->enrol_and_login_student($course);

        $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, 'Eine Frage');
        $this->insert_message($cmid, $student->id, message::SENDER_BOT, 'Eine Antwort');

        $result = get_initial_state::execute($cmid);

        $this->assertSame('', $result['messages'][0]['orphanednote']);
        $this->assertSame('', $result['messages'][1]['orphanednote']);
    }

    /**
     * The daily limit reflects the admin setting and counts only today's student messages.
     */
    public function test_daily_usage_reflects_setting_and_todays_messages(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);
        $student = $this->enrol_and_login_student($course);
        set_config('daily_limit', 25, 'local_ai_task_guide');

        $this->insert_message($cmid, $student->id, message::SENDER_STUDENT, 'eine Frage');
        // A bot message must not count towards the student's daily usage.
        $this->insert_message($cmid, $student->id, message::SENDER_BOT, 'eine Antwort');

        $result = get_initial_state::execute($cmid);

        $this->assertSame(25, $result['dailylimit']);
        $this->assertSame(1, $result['dailyused']);
    }

    /**
     * During a Plenumsphase the start state reports locked=true (with the auto-unlock
     * timestamp) instead of throwing — the widget shows its overlay from this.
     */
    public function test_reports_locked_status_during_plenumsphase(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $profile = $this->activate_profile_for($cmid);
        $profile->lock(30);
        $this->enrol_and_login_student($course);

        $result = get_initial_state::execute($cmid);

        $this->assertTrue($result['locked']);
        $this->assertGreaterThan(0, $result['lockeduntil']);
    }

    /**
     * Once a timed lock's auto-unlock timestamp lies in the past, the start state reports
     * locked=false — computed read-only, so the profile's stored lock row is untouched
     * (the lazy persist is left to the next write-capable call).
     */
    public function test_reports_unlocked_after_autounlock_expires_without_persisting(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $profile = $this->activate_profile_for($cmid);
        $profile->lock(1);
        $profile->set('lockeduntil', time() - 1);
        $profile->save();
        $this->enrol_and_login_student($course);

        $result = get_initial_state::execute($cmid);

        $this->assertFalse($result['locked']);
        // Read-only: the stored lock flag must NOT have been cleared by this call,
        // and lockeduntil reports the raw stored value — identical to what the
        // shared pure is_locked() check in get_plenumsphase_status reports.
        $this->assertTrue((bool) $profile->get('locked'));
        $this->assertSame((int) $profile->get('lockeduntil'), $result['lockeduntil']);
    }

    /**
     * A user without the local/ai_task_guide:use capability is rejected, mirroring the
     * capability gate of the other external functions.
     */
    public function test_user_without_capability_is_rejected(): void {
        global $DB;

        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);
        $this->enrol_and_login_student($course);

        $context = \context_module::instance($cmid);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('local/ai_task_guide:use', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->expectException(\required_capability_exception::class);
        get_initial_state::execute($cmid);
    }

    /**
     * Without an active profile (draft or missing) the start state is refused — the
     * widget only ever exists for an active profile ("Bot erscheint nur bei aktivem Profil").
     */
    public function test_rejected_when_profile_is_missing_or_draft(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->enrol_and_login_student($course);

        $this->expectException(\moodle_exception::class);
        get_initial_state::execute($cmid);
    }

    /**
     * A hidden activity refuses the start state, even with an active profile and
     * capability — no second access channel (PRD: "must use Moodle visibility and
     * availability rules"). As with {@see send_message}, Moodle's own
     * {@see \core_external\external_api::validate_context()} rejects a hidden
     * activity before the plugin's {@see \local_ai_task_guide\aufgabenbot::gate()}
     * is reached.
     */
    public function test_rejected_when_activity_is_hidden(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id, 'visible' => 0]);
        $this->activate_profile_for((int) $page->cmid);
        $this->enrol_and_login_student($course);

        $this->expectException(\require_login_exception::class);
        $this->expectExceptionMessageMatches('/hidden/i');
        get_initial_state::execute((int) $page->cmid);
    }
}
