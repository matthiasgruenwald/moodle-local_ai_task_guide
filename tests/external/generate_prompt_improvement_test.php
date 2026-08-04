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
 * Unit tests for the generate_prompt_improvement external function (Issue #155,
 * spec #148 candidate 4).
 *
 * Mirrors generate_summary_test's scope (capability enforcement and the input
 * guard that must hold before any AI request) and additionally exercises the
 * AI round trip itself with a mocked connector — prior art is
 * local_ai_manager's own manager_test (mocked aitool_chatgpt connector behind
 * a mocked connector_factory in the DI container) — because the sanitization
 * of the suggestion and the error propagation (no Fehlerschott on externals,
 * CONTEXT.md) are only observable with a controlled AI response.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\external;

use aitool_chatgpt\connector;
use aitool_chatgpt\instance;
use GuzzleHttp\Psr7\Stream;
use local_ai_manager\local\config_manager;
use local_ai_manager\local\connector_factory;
use local_ai_manager\local\prompt_response;
use local_ai_manager\local\request_response;
use local_ai_manager\local\usage;
use local_ai_task_guide\aufgabenprofil;

/**
 * Tests for {@see generate_prompt_improvement}.
 *
 * @covers \local_ai_task_guide\external\generate_prompt_improvement
 */
final class generate_prompt_improvement_test extends \advanced_testcase {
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
     * Enrol a user with the given role and switch to them.
     *
     * @param \stdClass $course
     * @param string $role
     * @return \stdClass the enrolled user
     */
    private function enrol_and_login(\stdClass $course, string $role): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, $role);
        $this->setUser($user);

        return $user;
    }

    /**
     * Store an Aufgabenprofil with the given Aufgabenprompt for the activity.
     *
     * @param int $cmid The course module id.
     * @param string $prompt The Aufgabenprompt to store.
     * @return aufgabenprofil
     */
    private function create_profile(int $cmid, string $prompt): aufgabenprofil {
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => $prompt,
        ]);
        $profile->save();

        return $profile;
    }

    /**
     * Replace the AI manager's connector stack by mocks so the `singleprompt`
     * round trip returns the prepared responses without any real AI call —
     * prior art: local_ai_manager's manager_test.
     *
     * @param request_response|null $requestresponse What the mocked connector's make_request returns.
     * @param prompt_response|null $promptresponse What the mocked connector's execute_prompt_completion returns.
     */
    private function mock_ai_manager(?request_response $requestresponse, ?prompt_response $promptresponse): void {
        set_config('restricttenants', false, 'local_ai_manager');
        \core\di::get(config_manager::class)->set_config('tenantenabled', '1');

        $instancemock = $this->getMockBuilder(instance::class)
            ->disableOriginalConstructor()
            ->getMock();
        $instancemock->method('is_enabled')->willReturn(true);
        $instancemock->method('get_connector')->willReturn('chatgpt');
        $instancemock->method('get_model')->willReturn('gpt-4o');

        $connectormock = $this->getMockBuilder(connector::class)
            ->disableOriginalConstructor()
            ->getMock();
        $connectormock->method('get_prompt_data')->willReturn([]);
        $connectormock->method('get_instance')->willReturn($instancemock);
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
        $factorymock->method('get_connector_instance_by_purpose')->willReturn($instancemock);
        $factorymock->method('get_purpose_by_purpose_string')->willReturn(new \aipurpose_singleprompt\purpose());

        \core\di::set(connector_factory::class, $factorymock);
    }

    /**
     * Prepare a successful AI round trip returning the given content.
     *
     * @param string $content The raw AI response content.
     */
    private function mock_ai_success(string $content): void {
        $promptresponse = prompt_response::create_from_result('gpt-4o', new usage(50.0, 30.0, 20.0), $content);

        $this->mock_ai_manager(request_response::create_from_result(new Stream(fopen('php://temp', 'r+'))), $promptresponse);
    }

    /**
     * Prepare a failing AI round trip on the transport level.
     *
     * @param int $code The HTTP status code of the failure.
     * @param string $errormessage The error message of the failure.
     */
    private function mock_ai_failure(int $code, string $errormessage): void {
        $this->mock_ai_manager(request_response::create_from_error($code, $errormessage, ''), null);
    }

    /**
     * A user without the manageprofile capability is rejected before any AI
     * request is attempted (spec #148 candidate 4: the external function is
     * registered with the manageprofile capability).
     */
    public function test_user_without_capability_is_rejected(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->create_profile($cmid, 'Erklaere Bruchrechnen.');
        $this->enrol_and_login($course, 'student');

        $this->expectException(\required_capability_exception::class);
        generate_prompt_improvement::execute($cmid);
    }

    /**
     * Without an Aufgabenprofil there is nothing to improve — rejected before
     * any AI request is attempted.
     */
    public function test_generation_rejected_when_no_profile_exists(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->enrol_and_login($course, 'editingteacher');

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('improve_prompt_error_noprompt', 'local_ai_task_guide'), '/') . '/'
        );
        generate_prompt_improvement::execute($cmid);
    }

    /**
     * An empty (whitespace-only) Aufgabenprompt is rejected before any AI
     * request is attempted — the tool "setzt einen nicht-leeren Aufgabenprompt
     * voraus" (CONTEXT.md) and protects against wasted AI cost.
     */
    public function test_generation_rejected_when_prompt_is_empty(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->create_profile($cmid, '   ');
        $this->enrol_and_login($course, 'editingteacher');

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('improve_prompt_error_noprompt', 'local_ai_task_guide'), '/') . '/'
        );
        generate_prompt_improvement::execute($cmid);
    }

    /**
     * The generation returns the original Aufgabenprompt unchanged alongside
     * the AI suggestion, so the comparison view needs no further server data.
     */
    public function test_returns_original_prompt_and_improvement(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->create_profile($cmid, 'Hilf bei Bruchrechnen.');
        $this->enrol_and_login($course, 'editingteacher');
        $this->mock_ai_success('Du bist ein Mathematik-Tutor. Erkläre Bruchrechnen Schritt für Schritt.');

        $result = generate_prompt_improvement::execute($cmid);

        $this->assertSame('Hilf bei Bruchrechnen.', $result['originalprompt']);
        $this->assertStringContainsString('Mathematik-Tutor', $result['improvedprompt']);
    }

    /**
     * Markup in the AI response is stripped behind the seam: the suggestion
     * the teacher compares (and accepts) is plain text (Issue #19 UAT: raw
     * HTML tags were visible in the comparison view).
     */
    public function test_improvement_is_sanitized_to_plain_text(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->create_profile($cmid, 'Hilf bei Bruchrechnen.');
        $this->enrol_and_login($course, 'editingteacher');
        $this->mock_ai_success('<p>Du bist ein <strong>Mathematik-Tutor</strong>.</p>');

        $result = generate_prompt_improvement::execute($cmid);

        $this->assertStringNotContainsString('<', $result['improvedprompt']);
        $this->assertStringContainsString('Du bist ein Mathematik-Tutor.', $result['improvedprompt']);
    }

    /**
     * An AI failure surfaces as a visible API error — external functions have
     * no Fehlerschott (CONTEXT.md), the error is not silently swallowed.
     */
    public function test_ai_error_is_propagated_as_api_error(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->create_profile($cmid, 'Hilf bei Bruchrechnen.');
        $this->enrol_and_login($course, 'editingteacher');
        $this->mock_ai_failure(500, 'AI backend unavailable');

        try {
            generate_prompt_improvement::execute($cmid);
            $this->fail('Expected the AI error to propagate as an API error.');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString(
                get_string('improve_prompt_error_generic', 'local_ai_task_guide'),
                $e->getMessage()
            );
            $this->assertSame('AI backend unavailable', $e->debuginfo);
        }
    }
}
