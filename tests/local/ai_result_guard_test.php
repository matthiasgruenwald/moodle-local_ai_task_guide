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
 * Unit tests for the single AI error mapping module (Issue #164, Spec #157 Slice S4).
 *
 * Covers the acceptance criteria "Erfolg" and "Misserfolg mit debuginfo-Weitergabe":
 * a successful AI response (code 200) is let through untouched, an unsuccessful
 * one raises the localized exception named by the caller's Fehlerkennzeichen with
 * the AI error message passed through as debuginfo — exactly like the four
 * previously duplicated guards did.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_manager\local\prompt_response;
use local_ai_manager\local\usage;

/**
 * Tests for {@see ai_result_guard}.
 *
 * @covers \local_ai_task_guide\local\ai_result_guard
 */
final class ai_result_guard_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * A successful AI response (code 200) is let through — no exception.
     */
    public function test_success_response_is_let_through(): void {
        $result = prompt_response::create_from_result('testmodel', new usage(0.0), 'Alles gut.');

        ai_result_guard::require_success($result, 'aufgabenbot_error_generic');

        $this->assertSame('Alles gut.', $result->get_content());
    }

    /**
     * An unsuccessful AI response raises the localized exception and passes the
     * AI error message through as debuginfo — behaviour preserved from the
     * previous duplicated guards.
     */
    public function test_failure_throws_localized_exception_with_ai_error_as_debuginfo(): void {
        $result = prompt_response::create_from_error(500, 'AI backend exploded', 'some debug info');

        try {
            ai_result_guard::require_success($result, 'aufgabenbot_error_generic');
            $this->fail('Expected a moodle_exception for an unsuccessful AI response.');
        } catch (\moodle_exception $e) {
            // Moodle's moodle_exception::getMessage() appends the debuginfo in this version, so only check the substring.
            $this->assertStringContainsString(get_string('aufgabenbot_error_generic', 'local_ai_task_guide'), $e->getMessage());
            $this->assertSame('AI backend exploded', $e->debuginfo);
        }
    }

    /**
     * The four Fehlerkennzeichen of the AI endpoints.
     *
     * @return array The error identifier cases.
     */
    public static function error_identifier_provider(): array {
        return [
            'send message' => ['aufgabenbot_error_generic'],
            'summary' => ['dashboard_summary_error_generic'],
            'image check' => ['imagecheck_error_generic'],
            'prompt improvement' => ['improve_prompt_error_generic'],
        ];
    }

    /**
     * Each endpoint's Fehlerkennzeichen selects its own localized message — the
     * guard throws exactly the exception the endpoint previously threw itself.
     *
     * @dataProvider error_identifier_provider
     * @param string $erroridentifier The endpoint's localized error string identifier.
     */
    public function test_failure_uses_the_endpoints_own_error_identifier(string $erroridentifier): void {
        $result = prompt_response::create_from_error(500, 'AI backend exploded', 'some debug info');

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches('/' . preg_quote(get_string($erroridentifier, 'local_ai_task_guide'), '/') . '/');
        ai_result_guard::require_success($result, $erroridentifier);
    }
}
