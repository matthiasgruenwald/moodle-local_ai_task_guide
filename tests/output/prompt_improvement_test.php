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
 * Unit tests for prompt_improvement renderable (Issue #10).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;


/**
 * Tests for {@see prompt_improvement}.
 *
 * @covers \local_ai_task_guide\output\prompt_improvement
 */
final class prompt_improvement_test extends \advanced_testcase {
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Get the core renderer used by template tests.
     *
     * @return \renderer_base
     */
    private function renderer(): \renderer_base {
        global $PAGE;
        return $PAGE->get_renderer('core');
    }

    /**
     * Export enthält originalprompt und improvedprompt.
     */
    public function test_export_carries_both_prompts(): void {
        $widget = new prompt_improvement('Original Prompt Text', 'Verbesserter Prompt Text', 42);

        $data = $widget->export_for_template($this->renderer());

        $this->assertSame('Original Prompt Text', $data->originalprompt);
        $this->assertSame('Verbesserter Prompt Text', $data->improvedprompt);
    }

    /**
     * Export enthält cmid.
     */
    public function test_export_carries_cmid(): void {
        $widget = new prompt_improvement('A', 'B', 99);

        $data = $widget->export_for_template($this->renderer());

        $this->assertSame(99, $data->cmid);
    }

    /**
     * Export enthält accepturl und cancelurl als Strings.
     */
    public function test_export_carries_accept_and_cancel_urls(): void {
        $widget = new prompt_improvement('A', 'B', 7);

        $data = $widget->export_for_template($this->renderer());

        $this->assertNotEmpty($data->accepturl);
        $this->assertNotEmpty($data->cancelurl);
        $this->assertStringContainsString('cmid=7', $data->accepturl);
        $this->assertStringContainsString('cmid=7', $data->cancelurl);
        $this->assertStringContainsString('action=accept', $data->accepturl);
    }

    /**
     * Export enthält sesskey für CSRF-Schutz.
     */
    public function test_export_carries_sesskey(): void {
        $widget = new prompt_improvement('A', 'B', 5);

        $data = $widget->export_for_template($this->renderer());

        $this->assertNotEmpty($data->sesskey);
    }

    /**
     * Export enthält Label-Strings.
     */
    public function test_export_carries_labels(): void {
        $widget = new prompt_improvement('A', 'B', 1);

        $data = $widget->export_for_template($this->renderer());

        $this->assertNotEmpty($data->title);
        $this->assertNotEmpty($data->originallabel);
        $this->assertNotEmpty($data->improvedlabel);
        $this->assertNotEmpty($data->acceptlabel);
        $this->assertNotEmpty($data->cancellabel);
    }
}
