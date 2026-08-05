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
 * Unit tests for the send_message external function's access and input gating.
 *
 * Covers acceptance criteria "Capability local/ai_task_guide:use korrekt
 * durchgesetzt" and the visibility/validation gates from issue #3. The actual
 * AI round trip through local_ai_manager is intentionally not exercised here —
 * it is proven by the multimodal spike (#1) and the live system; mocking the
 * entire connector_factory stack here would test local_ai_manager internals
 * rather than this plugin's own gating responsibilities (PRD Testing Decisions:
 * "focus on observable behaviour, not implementation details").
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\external;

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\message;


/**
 * Tests for {@see send_message}.
 *
 * @covers \local_ai_task_guide\external\send_message
 */
final class send_message_test extends \advanced_testcase {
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
     * @param array $moduleoverrides Overrides for create_module().
     * @return array{0: \stdClass, 1: int} course, cmid
     */
    private function create_course_with_activity(array $moduleoverrides = []): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', array_merge(['course' => $course->id], $moduleoverrides));

        return [$course, (int) $page->cmid];
    }

    /**
     * Activate an Aufgabenprofil for the given activity with a non-empty prompt.
     *
     * @param int $cmid
     * @param string $uploadmode One of {@see aufgabenprofil::get_uploadmode_options()}, default 'off'.
     * @return aufgabenprofil
     */
    private function activate_profile_for(int $cmid, string $uploadmode = aufgabenprofil::UPLOADMODE_OFF): aufgabenprofil {
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei dieser Aufgabe.',
            'uploadmode' => $uploadmode,
        ]);
        $profile->create();
        $profile->activate();

        return $profile;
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
     * A minimal PDF data URI, usable as a stand-in attachment payload. In the real flow a
     * single-page PDF is client-side rendered to an image before sending (issue #159: the
     * policy accepts both `application/pdf` and `image/*` payloads for a declared PDF).
     *
     * @return string
     */
    private function pdf_data_uri(): string {
        return 'data:application/pdf;base64,JVBERi0xLjQK';
    }

    /**
     * Set up a student enrolled in a course with an active Aufgabenprofil and the given upload mode,
     * returning the cmid ready for {@see send_message::execute()}.
     *
     * @param string $uploadmode One of {@see aufgabenprofil::get_uploadmode_options()}.
     * @return int the cmid
     */
    private function setup_student_with_uploadmode(string $uploadmode): int {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid, $uploadmode);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        return $cmid;
    }

    /**
     * A user without the local/ai_task_guide:use capability is rejected before any AI request
     * is attempted (Acceptance criterion: "Capability local/ai_task_guide:use korrekt durchgesetzt").
     */
    public function test_user_without_capability_is_rejected(): void {
        global $DB;

        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);

        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $context = \context_module::instance($cmid);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('local/ai_task_guide:use', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->expectException(\required_capability_exception::class);
        send_message::execute($cmid, 'Hallo Aufgabenbot!');
    }

    /**
     * Issue #46 HITL finding: a non-editing teacher holding only
     * `viewstudentchats` (not `use`) can also chat with the Aufgabenbot in their
     * own role (issue #22) — the capability gate here must apply the same
     * OR-condition the activity-page widget visibility already used, not just
     * `use` alone (which previously caused "nopermissions" for teachers).
     */
    public function test_teacher_with_viewstudentchats_only_can_send_message(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);

        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'teacher');
        $this->setUser($teacher);

        $context = \context_module::instance($cmid);
        $this->assertFalse(has_capability('local/ai_task_guide:use', $context));
        $this->assertTrue(has_capability('local/ai_task_guide:viewstudentchats', $context));

        $this->expect_attachment_validation_to_pass(
            fn() => send_message::execute($cmid, 'Hallo Aufgabenbot!')
        );
    }

    /**
     * A draft (not yet active) Aufgabenprofil keeps the bot unusable, even for a user who
     * otherwise has the capability — "verschwindet bei draft" applies to the chat too.
     */
    public function test_message_rejected_when_profile_is_draft(): void {
        [$course, $cmid] = $this->create_course_with_activity();

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'title' => 'Entwurf']);
        $profile->create();

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_error_noaccess', 'local_ai_task_guide'), '/') . '/'
        );
        send_message::execute($cmid, 'Hallo Aufgabenbot!');
    }

    /**
     * During the Plenumsphase (issue #7), students can neither send nor read — the
     * Aufgabenbot rejects the message even though the profile is active and the
     * activity is visible (Acceptance criterion: "Schüler können während Sperre
     * nicht senden/lesen"). This is the actual security boundary; the overlay in
     * the widget is UX on top of it.
     */
    public function test_message_rejected_while_plenumsphase_is_locked(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $profile = $this->activate_profile_for($cmid);
        $profile->lock();

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_error_locked', 'local_ai_task_guide'), '/') . '/'
        );
        send_message::execute($cmid, 'Hallo Aufgabenbot!');
    }

    /**
     * Manual unlock immediately restores access — "jederzeit auch manuell
     * vorzeitig entsperrbar".
     */
    public function test_message_accepted_again_after_manual_unlock(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $profile = $this->activate_profile_for($cmid);
        $profile->lock(30);
        $profile->unlock();

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        // Past the lock gate, the request reaches the AI round trip and fails there
        // (local_ai_manager isn't configured in this test) — any exception other
        // than the "locked" one proves the lock gate let the request through,
        // which is what this test is about (the AI round trip itself is out of
        // scope, see the class doc comment).
        try {
            send_message::execute($cmid, 'Hallo Aufgabenbot!');
            $this->fail('Expected an exception from the (unconfigured) AI round trip.');
        } catch (\moodle_exception $e) {
            $this->assertNotSame(get_string('aufgabenbot_error_locked', 'local_ai_task_guide'), $e->getMessage());
        }
    }

    /**
     * Once a timed lock's auto-unlock has elapsed, the send path (a write path)
     * persists the clean-up via the explicit sweep operation (issue #140): the
     * message is let through AND the stored lock row is cleared — auto-unlock
     * keeps working reliably without a background process.
     */
    public function test_expired_lock_is_swept_and_message_accepted_on_send(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $profile = $this->activate_profile_for($cmid);
        $profile->lock(1);
        $profile->set('lockeduntil', time() - 1);
        $profile->save();

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        // Past the lock gate, the request reaches the AI round trip and fails there
        // (local_ai_manager isn't configured in this test) — any exception other
        // than the "locked" one proves the lock gate let the request through.
        try {
            send_message::execute($cmid, 'Hallo Aufgabenbot!');
            $this->fail('Expected an exception from the (unconfigured) AI round trip.');
        } catch (\moodle_exception $e) {
            $this->assertNotSame(get_string('aufgabenbot_error_locked', 'local_ai_task_guide'), $e->getMessage());
        }

        // The write path persisted the elapsed auto-unlock.
        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertFalse((bool) $reloaded->get('locked'));
        $this->assertSame(0, (int) $reloaded->get('lockeduntil'));
    }

    /**
     * A hidden activity keeps the bot unusable, even with an active profile and capability —
     * no second access channel (PRD: "must use Moodle visibility and availability rules").
     *
     * Moodle's own {@see \core_external\external_api::validate_context()} already rejects access
     * to a hidden activity (`require_login_exception`, "Activity is hidden") before the plugin's
     * own {@see \local_ai_task_guide\aufgabenbot::gate()} is ever reached — i.e. there genuinely
     * is no second access channel, enforced even earlier than the plugin's gate.
     */
    public function test_message_rejected_when_activity_is_hidden(): void {
        [$course, $cmid] = $this->create_course_with_activity(['visible' => 0]);
        $this->activate_profile_for($cmid);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(\require_login_exception::class);
        $this->expectExceptionMessageMatches('/hidden/i');
        send_message::execute($cmid, 'Hallo Aufgabenbot!');
    }

    /**
     * An empty message is rejected before any conversation is created or AI request attempted.
     */
    public function test_empty_message_is_rejected(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_emptymessage', 'local_ai_task_guide'), '/') . '/'
        );
        send_message::execute($cmid, '   ');

        $this->assertNull(conversation::get_for_cmid_and_user($cmid, (int) $student->id));
    }

    /**
     * An overlong message is rejected before any conversation is created or AI request attempted.
     */
    public function test_overlong_message_is_rejected(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        send_message::execute($cmid, str_repeat('a', message::MAX_MESSAGE_LENGTH + 1));

        $this->assertNull(conversation::get_for_cmid_and_user($cmid, (int) $student->id));
    }

    /**
     * Upload-Modus "off": any attachment is rejected before a conversation is created
     * (Acceptance criterion: "Tests für Upload-Validierung je Modus: off lehnt ab").
     */
    public function test_attachment_rejected_when_uploadmode_is_off(): void {
        global $USER;

        $cmid = $this->setup_student_with_uploadmode(aufgabenprofil::UPLOADMODE_OFF);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_upload_error_uploadnotallowed', 'local_ai_task_guide'), '/') . '/'
        );
        send_message::execute($cmid, 'Hier ist mein Bild.', $this->image_data_uri(), message::ATTACHMENTTYPE_IMAGE);

        $this->assertNull(conversation::get_for_cmid_and_user($cmid, (int) $USER->id));
    }

    /**
     * Upload-Modus "images": an image attachment is accepted and stored on the student message
     * (Acceptance criterion: "images akzeptiert Bilder").
     */
    public function test_image_attachment_accepted_when_uploadmode_is_images(): void {
        global $USER;

        $cmid = $this->setup_student_with_uploadmode(aufgabenprofil::UPLOADMODE_IMAGES);
        $datauri = $this->image_data_uri();

        // The student message is persisted before the AI round trip is attempted (see
        // send_message::execute()), so validation having let the request through can be
        // observed via the stored record even in a test environment with no AI tool
        // configured for the `itt`/`chat` purposes (pre-existing, documented limitation —
        // see test_user_without_capability_is_rejected's neighbouring known failures).
        $this->expect_attachment_validation_to_pass(
            fn() => send_message::execute($cmid, 'Hier ist mein Bild.', $datauri, message::ATTACHMENTTYPE_IMAGE)
        );

        $conversation = conversation::get_for_cmid_and_user($cmid, (int) $USER->id);
        $this->assertNotNull($conversation);
        $stored = message::get_for_conversation((int) $conversation->get('id'))[0];
        $this->assertSame(message::ATTACHMENTTYPE_IMAGE, $stored->get('attachmenttype'));
    }

    /**
     * Upload-Modus "images": an image attachment without any text is accepted — sending an
     * attachment alone must not be blocked by the empty-message check (issue #30).
     */
    public function test_message_with_attachment_only_is_accepted(): void {
        global $USER;

        $cmid = $this->setup_student_with_uploadmode(aufgabenprofil::UPLOADMODE_IMAGES);
        $datauri = $this->image_data_uri();

        $this->expect_attachment_validation_to_pass(
            fn() => send_message::execute($cmid, '   ', $datauri, message::ATTACHMENTTYPE_IMAGE)
        );

        $conversation = conversation::get_for_cmid_and_user($cmid, (int) $USER->id);
        $this->assertNotNull($conversation);
        $stored = message::get_for_conversation((int) $conversation->get('id'))[0];
        $this->assertSame('', $stored->get('message'));
        $this->assertSame(message::ATTACHMENTTYPE_IMAGE, $stored->get('attachmenttype'));
    }

    /**
     * Upload-Modus "images": a PDF attachment is rejected — only images are allowed in this mode
     * (Acceptance criterion: "images [...] lehnt PDF ab").
     */
    public function test_pdf_attachment_rejected_when_uploadmode_is_images(): void {
        $cmid = $this->setup_student_with_uploadmode(aufgabenprofil::UPLOADMODE_IMAGES);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_upload_error_pdfnotallowed', 'local_ai_task_guide'), '/') . '/'
        );
        send_message::execute($cmid, 'Hier ist mein PDF.', $this->pdf_data_uri(), message::ATTACHMENTTYPE_PDF);
    }

    /**
     * Upload-Modus "files": both images and PDFs are accepted
     * (Acceptance criterion: "files akzeptiert beides").
     */
    public function test_image_and_pdf_attachments_accepted_when_uploadmode_is_files(): void {
        global $USER;

        $cmid = $this->setup_student_with_uploadmode(aufgabenprofil::UPLOADMODE_FILES);

        $this->expect_attachment_validation_to_pass(
            fn() => send_message::execute($cmid, 'Hier ist mein Bild.', $this->image_data_uri(), message::ATTACHMENTTYPE_IMAGE)
        );
        $this->expect_attachment_validation_to_pass(
            fn() => send_message::execute($cmid, 'Hier ist mein PDF.', $this->pdf_data_uri(), message::ATTACHMENTTYPE_PDF)
        );

        $conversation = conversation::get_for_cmid_and_user($cmid, (int) $USER->id);
        $stored = message::get_for_conversation((int) $conversation->get('id'));
        $this->assertSame(message::ATTACHMENTTYPE_IMAGE, $stored[0]->get('attachmenttype'));
        $this->assertSame(message::ATTACHMENTTYPE_PDF, $stored[1]->get('attachmenttype'));
    }

    /**
     * Issue #24 ("exception_badmessageformat bei 2. Chatnachricht"): a second text message must
     * reach request_text_reply()'s conversationcontext flow with the first exchange as non-empty
     * history (Acceptance criterion: "Regressionstest für request_text_reply() mit nicht-leerem
     * Verlauf").
     */
    public function test_second_text_message_reaches_conversationcontext_with_nonempty_history(): void {
        global $USER;

        $cmid = $this->setup_student_with_uploadmode(aufgabenprofil::UPLOADMODE_OFF);

        $this->expect_attachment_validation_to_pass(
            fn() => send_message::execute($cmid, 'Erste Frage an den Aufgabenbot.')
        );
        $this->expect_attachment_validation_to_pass(
            fn() => send_message::execute($cmid, 'Zweite Frage mit Verlauf.')
        );

        $conversation = conversation::get_for_cmid_and_user($cmid, (int) $USER->id);
        $stored = array_values(message::get_for_conversation((int) $conversation->get('id')));
        $this->assertCount(2, $stored);
        $this->assertSame('Erste Frage an den Aufgabenbot.', $stored[0]->get('message'));
        $this->assertSame('Zweite Frage mit Verlauf.', $stored[1]->get('message'));
    }

    /**
     * Issue #24: when the conversation history contains a message that originally had an image
     * attachment, a subsequent text-only message must still reach request_text_reply()'s
     * conversationcontext flow (Acceptance criterion: "Konversation mit ≥2 Nachrichten (mit [...]
     * Bild-Anhang in der Historie) läuft ohne exception_badmessageformat").
     */
    public function test_second_text_message_with_image_attachment_in_history(): void {
        global $USER;

        $cmid = $this->setup_student_with_uploadmode(aufgabenprofil::UPLOADMODE_IMAGES);

        $this->expect_attachment_validation_to_pass(
            fn() => send_message::execute($cmid, 'Hier ist mein Bild.', $this->image_data_uri(), message::ATTACHMENTTYPE_IMAGE)
        );
        $this->expect_attachment_validation_to_pass(
            fn() => send_message::execute($cmid, 'Und was bedeutet das?')
        );

        $conversation = conversation::get_for_cmid_and_user($cmid, (int) $USER->id);
        $stored = array_values(message::get_for_conversation((int) $conversation->get('id')));
        $this->assertCount(2, $stored);
        $this->assertSame(message::ATTACHMENTTYPE_IMAGE, $stored[0]->get('attachmenttype'));
        $this->assertSame('', $stored[1]->get('attachmenttype'));
    }

    /**
     * Run a `send_message::execute()` call that is expected to pass attachment validation and reach
     * the AI round trip, tolerating the documented pre-existing test environment limitation ("there is
     * no AI tool assigned for the purpose ...") — but rethrowing anything else, so a validation
     * regression still fails the test loudly.
     *
     * @param callable $callback The `send_message::execute()` invocation to run.
     */
    private function expect_attachment_validation_to_pass(callable $callback): void {
        try {
            $callback();
        } catch (\moodle_exception $e) {
            if (!str_contains($e->getMessage(), 'no AI tool assigned')) {
                throw $e;
            }
        }
    }

    /**
     * An unknown attachmenttype is rejected before any conversation is created or AI request attempted —
     * defense in depth, mirrors the persistent's own validation.
     */
    public function test_unknown_attachmenttype_is_rejected(): void {
        $cmid = $this->setup_student_with_uploadmode(aufgabenprofil::UPLOADMODE_FILES);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_upload_error_unsupportedtype', 'local_ai_task_guide'), '/') . '/'
        );
        send_message::execute($cmid, 'Hier ist mein Anhang.', $this->image_data_uri(), 'video');
    }

    /**
     * Issue #159: an attachment larger than the configured maximum is rejected with the
     * dedicated too-large error before any conversation or message is persisted.
     */
    public function test_oversized_attachment_is_rejected_before_persistence(): void {
        global $USER;

        set_config('attachment_maxsize', 1, 'local_ai_task_guide');
        $cmid = $this->setup_student_with_uploadmode(aufgabenprofil::UPLOADMODE_IMAGES);
        // About 1.05 MB decoded payload, over the 1 MB limit configured above.
        $oversized = 'data:image/png;base64,' . str_repeat('A', 1400000);

        try {
            send_message::execute($cmid, 'Hier ist mein Bild.', $oversized, message::ATTACHMENTTYPE_IMAGE);
            $this->fail('An oversized attachment must be rejected.');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString(
                get_string('aufgabenbot_attachment_error_toobig', 'local_ai_task_guide', 1),
                $e->getMessage()
            );
        }

        $this->assertNull(conversation::get_for_cmid_and_user($cmid, (int) $USER->id));
    }

    /**
     * Issue #159: an attachment whose actual data-URI mimetype does not fit the declared
     * attachment type is rejected with the dedicated wrong-mimetype error before any
     * conversation or message is persisted.
     */
    public function test_mismatched_attachment_mimetype_is_rejected_before_persistence(): void {
        global $USER;

        $cmid = $this->setup_student_with_uploadmode(aufgabenprofil::UPLOADMODE_FILES);

        try {
            send_message::execute($cmid, 'Hier ist mein Bild.', $this->pdf_data_uri(), message::ATTACHMENTTYPE_IMAGE);
            $this->fail('An attachment whose mimetype contradicts its declared type must be rejected.');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString(
                get_string('aufgabenbot_attachment_error_wrongmimetype', 'local_ai_task_guide'),
                $e->getMessage()
            );
        }

        $this->assertNull(conversation::get_for_cmid_and_user($cmid, (int) $USER->id));
    }

    /**
     * The context length has a named upper bound (issue #147) that is a real cap:
     * strictly above the default, so ordinary teacher choices stay untouched.
     */
    public function test_context_length_has_a_named_upper_bound(): void {
        $this->assertTrue(defined(send_message::class . '::MAX_CONTEXT_LENGTH'));
        $this->assertGreaterThan(send_message::DEFAULT_CONTEXT_LENGTH, send_message::MAX_CONTEXT_LENGTH);
    }

    /**
     * Teacher context-length input is capped into [1, MAX_CONTEXT_LENGTH] (issue #147):
     * pathological values are cut at the named upper bound, the lower bound 1 remains.
     *
     * @param int $input The teacher-supplied context length.
     * @param int $expected The capped value.
     * @dataProvider context_length_cap_provider
     */
    public function test_teacher_context_length_is_capped_between_one_and_the_upper_bound(int $input, int $expected): void {
        $this->assertSame($expected, send_message::cap_context_length($input));
    }

    /**
     * Data provider for the context-length cap: below/at/above both bounds.
     *
     * @return array[]
     */
    public static function context_length_cap_provider(): array {
        $max = send_message::MAX_CONTEXT_LENGTH;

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

    /**
     * The send webservice applies the cap on its own path (issue #147): the
     * teacher branch of execute() routes through {@see send_message::cap_context_length()},
     * keeping the lower bound 1 and the named upper bound in exactly one place.
     */
    public function test_execute_applies_the_context_length_cap(): void {
        global $CFG;

        $content = file_get_contents($CFG->dirroot . '/local/ai_task_guide/classes/external/send_message.php');

        $this->assertSame(
            1,
            substr_count($content, 'self::cap_context_length('),
            'execute() must apply the cap through cap_context_length()'
        );
    }
}
