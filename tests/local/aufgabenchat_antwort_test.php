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
 * Tests for the aufgabenchat_antwort domain operation (Issue #176, #190).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\fixtures\ki_anfrage_fake;
use local_ai_task_guide\message;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/ki_anfrage_fake.php');

/**
 * Tests for {@see aufgabenchat_antwort}.
 *
 * @covers \local_ai_task_guide\local\aufgabenchat_antwort
 */
final class aufgabenchat_antwort_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course + page activity; return [cm_info, context_module, student].
     *
     * @return array{0: \cm_info, 1: \context_module, 2: \stdClass}
     */
    private function create_activity_with_student(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $page = $gen->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $cm = get_fast_modinfo($course)->get_cm($cmid);
        $context = \context_module::instance($cmid);
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $course->id, 'student');
        // execute() checks the local_ai_manager capability against $USER, not the userid
        // parameter (production callers always pass $USER->id) — the test must match.
        $this->setUser($student);

        return [$cm, $context, $student];
    }

    /**
     * Create and activate an Aufgabenprofil for the given cmid.
     *
     * @param int   $cmid
     * @param array $overrides Profile field overrides.
     * @return aufgabenprofil
     */
    private function create_active_profile(int $cmid, array $overrides = []): aufgabenprofil {
        $profile = new aufgabenprofil(0, (object) array_merge([
            'cmid' => $cmid,
            'prompt' => 'Hilf bei Bruchrechnen.',
            'uploadmode' => aufgabenprofil::UPLOADMODE_IMAGES,
        ], $overrides));
        $profile->create();
        $profile->activate();

        return $profile;
    }

    /**
     * Minimal valid PNG data URI.
     */
    private function image_data_uri(): string {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgAAIAAAUAAen63NgAAAAASUVORK5CYII=';
    }

    /**
     * Register ki_anfrage_fake in the DI container for the given queued responses.
     *
     * @param string[] $responses Responses to return in order, one per call.
     * @param bool     $shouldfail When true, every operation throws instead of returning.
     */
    private function set_fake(array $responses = [], bool $shouldfail = false): void {
        \core\di::set(ki_anfrage::class, new ki_anfrage_fake($responses, $shouldfail));
    }

    // --- Textweg ---

    /**
     * Successful text-path reply: both messages are stored and returned.
     */
    public function test_execute_text_path_stores_and_returns_both_messages(): void {
        global $DB;

        [$cm, $context, $student] = $this->create_activity_with_student();
        $profile = $this->create_active_profile($cm->id, ['uploadmode' => aufgabenprofil::UPLOADMODE_OFF]);

        $this->set_fake(['Das ist die KI-Antwort.']);

        $result = aufgabenchat_antwort::execute(
            $cm,
            $context,
            $profile,
            (int) $student->id,
            'Meine Frage',
            '',
            '',
            conversation::DEFAULT_CONTEXT_LENGTH
        );

        $this->assertArrayHasKey('studentmessage', $result);
        $this->assertArrayHasKey('botmessage', $result);
        $this->assertSame('student', $result['studentmessage']->get('sender'));
        $this->assertSame('bot', $result['botmessage']->get('sender'));
        $this->assertSame('Das ist die KI-Antwort.', $result['botmessage']->get('message'));

        // Persistence: both messages exist in the DB.
        $conv = conversation::get_for_cmid_and_user($cm->id, (int) $student->id);
        $this->assertNotNull($conv);
        $this->assertSame(2, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $conv->get('id')]));
    }

    // --- Bildweg ---

    /**
     * Image-attachment triggers the image-aware (itt) path; bot reply is stored.
     */
    public function test_execute_image_path_with_attachment_stores_bot_reply(): void {
        [$cm, $context, $student] = $this->create_activity_with_student();
        $profile = $this->create_active_profile($cm->id, ['uploadmode' => aufgabenprofil::UPLOADMODE_IMAGES]);

        $this->set_fake(['Bildantwort.']);

        $result = aufgabenchat_antwort::execute(
            $cm,
            $context,
            $profile,
            (int) $student->id,
            'Schau dir das an',
            $this->image_data_uri(),
            message::ATTACHMENTTYPE_IMAGE,
            conversation::DEFAULT_CONTEXT_LENGTH
        );

        $this->assertSame('Bildantwort.', $result['botmessage']->get('message'));
    }

    // --- Persistenz der Bot-Nachricht ---

    /**
     * The bot message is persisted with SENDER_BOT after a successful AI response.
     */
    public function test_bot_message_is_persisted_with_sender_bot(): void {
        global $DB;

        [$cm, $context, $student] = $this->create_activity_with_student();
        $profile = $this->create_active_profile($cm->id, ['uploadmode' => aufgabenprofil::UPLOADMODE_OFF]);

        $this->set_fake(['KI-Antwort gespeichert.']);

        aufgabenchat_antwort::execute(
            $cm,
            $context,
            $profile,
            (int) $student->id,
            'Frage',
            '',
            '',
            conversation::DEFAULT_CONTEXT_LENGTH
        );

        $conv = conversation::get_for_cmid_and_user($cm->id, (int) $student->id);
        $botmessages = $DB->get_records('local_ai_task_guide_msg', [
            'conversationid' => $conv->get('id'),
            'sender' => message::SENDER_BOT,
        ]);
        $this->assertCount(1, $botmessages);
        $this->assertSame('KI-Antwort gespeichert.', reset($botmessages)->message);
    }

    // --- Verlauf im Folge-Aufruf ---

    /**
     * A second call includes the first exchange in the conversation history.
     */
    public function test_second_call_includes_history_from_first_exchange(): void {
        global $DB;

        [$cm, $context, $student] = $this->create_activity_with_student();
        $profile = $this->create_active_profile($cm->id, ['uploadmode' => aufgabenprofil::UPLOADMODE_OFF]);

        $this->set_fake(['Erste Antwort.', 'Zweite Antwort.']);
        aufgabenchat_antwort::execute(
            $cm,
            $context,
            $profile,
            (int) $student->id,
            'Erste Frage',
            '',
            '',
            conversation::DEFAULT_CONTEXT_LENGTH
        );

        aufgabenchat_antwort::execute(
            $cm,
            $context,
            $profile,
            (int) $student->id,
            'Zweite Frage',
            '',
            '',
            conversation::DEFAULT_CONTEXT_LENGTH
        );

        $conv = conversation::get_for_cmid_and_user($cm->id, (int) $student->id);
        $this->assertSame(4, $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $conv->get('id')]));
    }

    // --- Tageslimit ---

    /**
     * Below the daily limit, execute() behaves exactly as before: message stored,
     * reply delivered (issue #199).
     */
    public function test_execute_below_daily_limit_stores_message_and_returns_reply(): void {
        [$cm, $context, $student] = $this->create_activity_with_student();
        $profile = $this->create_active_profile($cm->id, ['uploadmode' => aufgabenprofil::UPLOADMODE_OFF]);
        set_config('daily_limit', 1, 'local_ai_task_guide');

        $this->set_fake(['Antwort innerhalb des Limits.']);

        $result = aufgabenchat_antwort::execute(
            $cm,
            $context,
            $profile,
            (int) $student->id,
            'Frage',
            '',
            '',
            conversation::DEFAULT_CONTEXT_LENGTH
        );

        $this->assertSame('Antwort innerhalb des Limits.', $result['botmessage']->get('message'));
    }

    /**
     * At the daily limit, execute() rejects with the dedicated error identifier,
     * stores nothing further and never reaches the AI (issue #199): the fake is
     * armed to fail so any AI call would surface as the generic error instead.
     */
    public function test_execute_at_daily_limit_rejects_without_storing_or_calling_ai(): void {
        global $DB;

        [$cm, $context, $student] = $this->create_activity_with_student();
        $profile = $this->create_active_profile($cm->id, ['uploadmode' => aufgabenprofil::UPLOADMODE_OFF]);
        set_config('daily_limit', 1, 'local_ai_task_guide');

        // One student message already sent today reaches the limit of 1.
        $conv = conversation::get_or_create_for_cmid_and_user($cm->id, (int) $student->id);
        $conv->append_message(message::SENDER_STUDENT, 'Bereits gesendete Nachricht', '', '');
        $countbefore = $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $conv->get('id')]);

        $this->set_fake([], shouldfail: true);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_error_dailylimit', 'local_ai_task_guide'), '/') . '/'
        );

        try {
            aufgabenchat_antwort::execute(
                $cm,
                $context,
                $profile,
                (int) $student->id,
                'Frage',
                '',
                '',
                conversation::DEFAULT_CONTEXT_LENGTH
            );
        } finally {
            $this->assertSame(
                $countbefore,
                $DB->count_records('local_ai_task_guide_msg', ['conversationid' => $conv->get('id')]),
                'no further message must be persisted when the daily limit blocks the send'
            );
        }
    }

    // --- Fehlerfall ---

    /**
     * A failing AI response propagates the caller's error identifier as a moodle_exception.
     */
    public function test_ai_failure_throws_moodle_exception(): void {
        [$cm, $context, $student] = $this->create_activity_with_student();
        $profile = $this->create_active_profile($cm->id, ['uploadmode' => aufgabenprofil::UPLOADMODE_OFF]);

        $this->set_fake([], shouldfail: true);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_error_generic', 'local_ai_task_guide'), '/') . '/'
        );
        aufgabenchat_antwort::execute(
            $cm,
            $context,
            $profile,
            (int) $student->id,
            'Frage',
            '',
            '',
            conversation::DEFAULT_CONTEXT_LENGTH
        );
    }
}
