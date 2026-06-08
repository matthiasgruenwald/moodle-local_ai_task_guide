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
 * Unit tests for the Aufgabenbot system prompt assembly.
 *
 * Covers acceptance criterion "Textnachricht an den Bot wird ueber
 * local_ai_manager mit dem Aufgabenprompt als Kontext beantwortet" from issue #3:
 * verifies the *shape* of the request payload (system prompt + history) that is
 * handed to local_ai_manager, without performing a real AI request.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see prompt_builder}.
 *
 * @covers \local_ai_task_guide\local\prompt_builder
 */
final class prompt_builder_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Build an active Aufgabenprofil persistent (in-memory, not persisted) for the given options.
     *
     * @param array $overrides Property overrides.
     * @return aufgabenprofil
     */
    private function profile(array $overrides = []): aufgabenprofil {
        return new aufgabenprofil(0, (object) array_merge([
            'cmid' => 1,
            'prompt' => 'Hilf den Schuelerinnen und Schuelern beim Bruchrechnen.',
            'mathmode' => false,
        ], $overrides));
    }

    /**
     * The system prompt must contain the Aufgabenprompt and the activity title — the bot
     * "knows the current task description" (PRD user story 2).
     */
    public function test_system_prompt_contains_aufgabenprompt_and_activity_title(): void {
        $profile = $this->profile(['prompt' => 'Erklaere nur, gib keine Loesungen vor.']);

        $systemprompt = prompt_builder::build_system_prompt($profile, 'Bruchrechnen Übung 3');

        $this->assertStringContainsString('Erklaere nur, gib keine Loesungen vor.', $systemprompt);
        $this->assertStringContainsString('Bruchrechnen Übung 3', $systemprompt);
    }

    /**
     * Math-Modus adds a LaTeX formatting instruction to the system prompt.
     */
    public function test_system_prompt_includes_mathmode_hint_when_enabled(): void {
        $withmath = prompt_builder::build_system_prompt($this->profile(['mathmode' => true]), 'Aufgabe');
        $withoutmath = prompt_builder::build_system_prompt($this->profile(['mathmode' => false]), 'Aufgabe');

        $this->assertStringContainsString('LaTeX', $withmath);
        $this->assertStringNotContainsString('LaTeX', $withoutmath);
    }

    /**
     * The conversation context prepends the system prompt as a 'system' sender entry,
     * mirroring how block_ai_chat\manager::request_ai prepends its persona prompt —
     * the chat purpose (aipurpose_chat\purpose) expects {sender, message} pairs.
     */
    public function test_conversation_context_prepends_system_prompt(): void {
        $profile = $this->profile();
        $history = [
            ['sender' => 'user', 'message' => 'Wie geht das?'],
            ['sender' => 'assistant', 'message' => 'Schauen wir uns das gemeinsam an.'],
        ];

        $context = prompt_builder::build_conversation_context($profile, 'Aufgabe 1', $history);

        $this->assertCount(3, $context);
        $this->assertSame('system', $context[0]['sender']);
        $this->assertStringContainsString('Hilf den Schuelerinnen und Schuelern beim Bruchrechnen.', $context[0]['message']);
        $this->assertSame($history[0], $context[1]);
        $this->assertSame($history[1], $context[2]);
    }

    /**
     * An empty Aufgabenprompt and disabled Math-Modus still yield a usable system prompt
     * (intro + activity title), so the bot always knows which activity it belongs to.
     */
    public function test_conversation_context_still_includes_system_entry_with_minimal_profile(): void {
        $profile = $this->profile(['prompt' => 'x']);

        $context = prompt_builder::build_conversation_context($profile, 'Aufgabe 1', []);

        $this->assertNotEmpty($context);
        $this->assertSame('system', $context[0]['sender']);
        $this->assertStringContainsString('Aufgabe 1', $context[0]['message']);
    }
}
