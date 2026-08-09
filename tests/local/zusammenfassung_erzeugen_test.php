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
 * Tests for the zusammenfassung_erzeugen domain operation (Issue #175).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use aitool_chatgpt\connector;
use aitool_chatgpt\instance;
use GuzzleHttp\Psr7\Stream;
use local_ai_manager\local\config_manager;
use local_ai_manager\local\connector_factory;
use local_ai_manager\local\prompt_response;
use local_ai_manager\local\request_response;
use local_ai_manager\local\usage;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\message;
use local_ai_task_guide\summary;

/**
 * Tests for {@see zusammenfassung_erzeugen}.
 *
 * @covers \local_ai_task_guide\local\zusammenfassung_erzeugen
 */
final class zusammenfassung_erzeugen_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course with a visible page activity.
     *
     * @return array{0: \stdClass, 1: int} course, cmid
     */
    private function create_course_with_activity(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $page = $gen->create_module('page', ['course' => $course->id]);

        return [$course, (int) $page->cmid];
    }

    /**
     * Add a student message to the activity so the operation has something to summarize.
     *
     * @param int $cmid
     * @param int $userid
     */
    private function add_student_message(int $cmid, int $userid): void {
        $conv = conversation::get_or_create_for_cmid_and_user($cmid, $userid);
        $msg = new message(0, (object) [
            'conversationid' => $conv->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Wie rechne ich Brüche?',
        ]);
        $msg->create();
    }

    /**
     * Wire a successful AI response (after local_ai_manager's mock pattern from image_check_test).
     *
     * @param string $content The AI content to return.
     */
    private function mock_ai_success(string $content): void {
        $promptresponse = prompt_response::create_from_result('gpt-4o', new usage(50.0, 30.0, 20.0), $content);
        $this->mock_ai_manager(
            request_response::create_from_result(new Stream(fopen('php://temp', 'r+'))),
            $promptresponse
        );
    }

    /**
     * Wire a failing AI response.
     *
     * @param int    $code         HTTP-level error code.
     * @param string $errormessage Error message.
     */
    private function mock_ai_failure(int $code, string $errormessage): void {
        $this->mock_ai_manager(request_response::create_from_error($code, $errormessage, ''), null);
    }

    /**
     * Set up the local_ai_manager mock stack (after image_check_test's mock_ai_manager).
     *
     * @param request_response|null  $requestresponse
     * @param prompt_response|null   $promptresponse
     */
    private function mock_ai_manager(?request_response $requestresponse, ?prompt_response $promptresponse): void {
        global $DB;
        set_config('restricttenants', false, 'local_ai_manager');
        \core\di::get(config_manager::class)->set_config('tenantenabled', '1');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'user']);
        assign_capability('local/ai_manager:use', CAP_ALLOW, $roleid, \context_system::instance()->id, true);

        $instancemock = $this->getMockBuilder(instance::class)
            ->onlyMethods(['is_enabled'])
            ->getMock();
        $instancemock->method('is_enabled')->willReturn(true);
        $instancemock->set_connector('chatgpt');
        $instancemock->set_model('gpt-4o');

        $connectormock = $this->getMockBuilder(connector::class)
            ->disableOriginalConstructor()
            ->getMock();
        $connectormock->method('get_prompt_data')->willReturn([]);
        $connectormock->method('get_instance')->willReturn($instancemock);
        $connectormock->method('get_models_by_purpose')->willReturn(['singleprompt' => ['gpt-4o']]);
        $connectormock->method('allowed_mimetypes')->willReturn([]);
        if ($requestresponse !== null) {
            $connectormock->method('make_request')->willReturn($requestresponse);
        }
        if ($promptresponse !== null) {
            $connectormock->method('execute_prompt_completion')->willReturn($promptresponse);
        }

        $factorymock = $this->getMockBuilder(connector_factory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $factorymock->method('get_connector_by_purpose')->willReturn($connectormock);
        $factorymock->method('get_connector_by_connectorname')->willReturn($connectormock);
        $factorymock->method('get_connector_instance_by_purpose')->willReturn($instancemock);
        $factorymock->method('get_purpose_by_purpose_string')->willReturnCallback(
            static fn(string $purpose) => new \aipurpose_singleprompt\purpose()
        );

        \core\di::set(connector_factory::class, $factorymock);
    }

    // --- KI-Mock-Tests ---

    /**
     * Successful AI round trip: summary is stored and returned.
     */
    public function test_execute_stores_and_returns_summary_on_success(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->add_student_message($cmid, (int) $student->id);
        $context = \context_module::instance($cmid);
        // manager::perform_request() checks local_ai_manager:use against $USER.
        $this->setUser($student);

        $this->mock_ai_success('Dies ist die Zusammenfassung.');

        $result = zusammenfassung_erzeugen::execute($cmid, 'Mathe-Aufgabe', $context);

        $this->assertInstanceOf(summary::class, $result);
        // local_ai_manager formats the connector's raw content to HTML before returning it.
        $this->assertSame("<p>Dies ist die Zusammenfassung.</p>\n", $result->get('content'));
        $this->assertNotNull(summary::get_for_cmid($cmid), 'Summary must be persisted.');
    }

    /**
     * Schwerpunkt is passed to the prompt and stored with the summary.
     */
    public function test_execute_stores_effective_summaryfocus_with_summary(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->add_student_message($cmid, (int) $student->id);
        $context = \context_module::instance($cmid);
        // manager::perform_request() checks local_ai_manager:use against $USER.
        $this->setUser($student);

        $this->mock_ai_success('Zusammenfassung mit Schwerpunkt.');

        $result = zusammenfassung_erzeugen::execute($cmid, 'Mathe-Aufgabe', $context, 'Verständnisfehler');

        $this->assertSame('Verständnisfehler', $result->get('focus'));
    }

    /**
     * No Schülerchats → moodle_exception with 'dashboard_summary_error_nochats'.
     */
    public function test_execute_throws_when_no_chats(): void {
        [, $cmid] = $this->create_course_with_activity();
        $context = \context_module::instance($cmid);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('dashboard_summary_error_nochats', 'local_ai_task_guide'), '/') . '/'
        );
        zusammenfassung_erzeugen::execute($cmid, 'Mathe-Aufgabe', $context);
    }

    /**
     * AI error → moodle_exception with 'dashboard_summary_error_generic'.
     */
    public function test_execute_throws_on_ai_failure(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->add_student_message($cmid, (int) $student->id);
        $context = \context_module::instance($cmid);
        // manager::perform_request() checks local_ai_manager:use against $USER.
        $this->setUser($student);

        $this->mock_ai_failure(500, 'AI service unavailable');

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('dashboard_summary_error_generic', 'local_ai_task_guide'), '/') . '/'
        );
        zusammenfassung_erzeugen::execute($cmid, 'Mathe-Aufgabe', $context);
    }

    // --- Schwerpunkt-Auflösung (moved from generate_summary_test, Issue #175) ---

    /**
     * resolve_summaryfocus reads the default from the Aufgabenprofil.
     */
    public function test_resolves_summaryfocus_from_profile_default(): void {
        [, $cmid] = $this->create_course_with_activity();
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Erklaere Bruchrechnen.',
            'summaryfocus' => 'Schüleräußerungen stärker gewichten',
        ]);
        $profile->save();

        $this->assertSame(
            'Schüleräußerungen stärker gewichten',
            zusammenfassung_erzeugen::resolve_summaryfocus($cmid)
        );
    }

    /**
     * No Aufgabenprofil → empty Schwerpunkt.
     */
    public function test_resolves_empty_summaryfocus_when_no_profile_exists(): void {
        [, $cmid] = $this->create_course_with_activity();

        $this->assertSame('', zusammenfassung_erzeugen::resolve_summaryfocus($cmid));
    }

    /**
     * A non-null override is used verbatim, regardless of the profile default (Issue #63).
     */
    public function test_effective_summaryfocus_uses_override_verbatim_when_provided(): void {
        [, $cmid] = $this->create_course_with_activity();
        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'p', 'summaryfocus' => 'Default']);
        $profile->save();

        $this->assertSame(
            'Abweichender Override',
            zusammenfassung_erzeugen::resolve_effective_summaryfocus($cmid, 'Abweichender Override')
        );
    }

    /**
     * Empty override means explicitly no Schwerpunkt — no silent fallback to profile default.
     */
    public function test_effective_summaryfocus_empty_override_means_explicitly_none(): void {
        [, $cmid] = $this->create_course_with_activity();
        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'p', 'summaryfocus' => 'Default']);
        $profile->save();

        $this->assertSame('', zusammenfassung_erzeugen::resolve_effective_summaryfocus($cmid, ''));
    }

    /**
     * Null override falls back to profile default.
     */
    public function test_effective_summaryfocus_falls_back_to_profile_default_when_null(): void {
        [, $cmid] = $this->create_course_with_activity();
        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'p', 'summaryfocus' => 'Default']);
        $profile->save();

        $this->assertSame('Default', zusammenfassung_erzeugen::resolve_effective_summaryfocus($cmid, null));
    }
}
