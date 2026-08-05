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
 * Contract tests for the webservice declarations in db/services.php.
 *
 * Issue #162 (spec #157 S8): the declared capabilities of every webservice
 * function must mirror its actual access decision — the Aufgabenbot-gated
 * functions declare the full OR group of aufgabenbot::can_use(), and every
 * deliberate deviation from that gate is documented directly at the
 * declaration, so declarative and lived access semantics cannot drift apart.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\external;

/**
 * Structural single-source contract over db/services.php — the declarations
 * themselves are exercised by Moodle's webservice layer, their "matches the
 * actual access decision" property is asserted here (analogous to the
 * structural single-source tests of issues #142–#152).
 *
 * @coversNothing
 */
final class services_declaration_test extends \basic_testcase {
    /**
     * The capability OR group the Aufgabenbot gate admits
     * (aufgabenbot::can_use(), issues #22/#46).
     */
    private const GATE_OR_GROUP = [
        'local/ai_task_guide:use',
        'local/ai_task_guide:manageprofile',
        'local/ai_task_guide:viewstudentchats',
    ];

    /**
     * Absolute path of the webservice declaration file.
     *
     * @return string
     */
    private function services_file(): string {
        return dirname(__DIR__, 2) . '/db/services.php';
    }

    /**
     * Load the $functions array declared in db/services.php.
     *
     * @return array[] the declared external functions keyed by function name
     */
    private function load_declared_functions(): array {
        include($this->services_file());

        return $functions;
    }

    /**
     * The declared capabilities of one function as a trimmed list.
     *
     * @param array $function The declared function entry from db/services.php.
     * @return string[] capability names
     */
    private function declared_capabilities(array $function): array {
        $caps = array_map('trim', explode(',', $function['capabilities'] ?? ''));

        return array_values(array_filter($caps, fn(string $cap): bool => $cap !== ''));
    }

    /**
     * The source slice of one function entry (from its key to the next key),
     * so comments placed at the declaration can be asserted.
     *
     * @param string $name The external function name whose entry to slice out.
     * @return string the source of that entry
     */
    private function entry_source(string $name): string {
        $source = file_get_contents($this->services_file());
        $start = strpos($source, "'{$name}' =>");
        $this->assertNotFalse($start, "db/services.php must declare {$name}");

        $end = strlen($source);
        foreach (array_keys($this->load_declared_functions()) as $key) {
            if ($key === $name) {
                continue;
            }
            $pos = strpos($source, "'{$key}' =>");
            if ($pos !== false && $pos > $start && $pos < $end) {
                $end = $pos;
            }
        }

        return substr($source, $start, $end - $start);
    }

    /**
     * The Aufgabenbot-gated functions declare exactly the OR group the gate
     * actually admits (send_message additionally ai_manager:use for the AI
     * request) — the declaration must neither under- nor over-state access.
     */
    public function test_gate_functions_declare_exactly_the_aufgabenbot_or_group(): void {
        $functions = $this->load_declared_functions();

        $expected = [
            'local_ai_task_guide_send_message' => array_merge(self::GATE_OR_GROUP, ['local/ai_manager:use']),
            'local_ai_task_guide_get_initial_state' => self::GATE_OR_GROUP,
            'local_ai_task_guide_get_plenumsphase_status' => self::GATE_OR_GROUP,
        ];

        foreach ($expected as $name => $caps) {
            $this->assertEqualsCanonicalizing(
                $caps,
                $this->declared_capabilities($functions[$name]),
                "{$name} must declare exactly the capabilities its access decision admits"
            );
        }
    }

    /**
     * The teacher-only functions deliberately deviate from the gate's OR group
     * and declare exactly the single capability they enforce
     * (require_capability in their execute()).
     */
    public function test_deviant_teacher_functions_declare_their_single_enforced_capability(): void {
        $functions = $this->load_declared_functions();

        $expected = [
            'local_ai_task_guide_generate_summary' => [
                'local/ai_task_guide:generatesummary',
                'local/ai_manager:use',
            ],
            'local_ai_task_guide_generate_image_check' => [
                'local/ai_task_guide:manageprofile',
                'local/ai_manager:use',
            ],
            'local_ai_task_guide_generate_prompt_improvement' => [
                'local/ai_task_guide:manageprofile',
                'local/ai_manager:use',
            ],
        ];

        foreach ($expected as $name => $caps) {
            $this->assertEqualsCanonicalizing(
                $caps,
                $this->declared_capabilities($functions[$name]),
                "{$name} must declare exactly the capability it enforces"
            );
        }
    }

    /**
     * The daily-usage endpoint was removed without replacement (issue #165,
     * spec #157 S12): the start state already carries the daily limit and the
     * usage model serves it, so neither the service entry nor the external
     * class may come back.
     */
    public function test_daily_usage_endpoint_is_removed(): void {
        $functions = $this->load_declared_functions();

        $this->assertArrayNotHasKey('local_ai_task_guide_get_daily_usage', $functions);
        $this->assertFileDoesNotExist(dirname(__DIR__, 2) . '/classes/external/get_daily_usage.php');
    }

    /**
     * Every function whose declaration deviates from the Aufgabenbot gate's OR
     * group documents that deviation directly at its declaration.
     */
    public function test_gate_deviations_are_documented_at_the_declaration(): void {
        $deviating = [
            'local_ai_task_guide_get_plenumsphase_status',
            'local_ai_task_guide_generate_summary',
            'local_ai_task_guide_generate_image_check',
            'local_ai_task_guide_generate_prompt_improvement',
        ];

        foreach ($deviating as $name) {
            $this->assertStringContainsString(
                'Deliberate deviation',
                $this->entry_source($name),
                "{$name} deviates from the Aufgabenbot gate and must document it at the declaration"
            );
        }
    }
}
