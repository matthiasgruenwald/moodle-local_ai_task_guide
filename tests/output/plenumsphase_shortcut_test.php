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
 * Unit tests for the Plenumsphase activity-page shortcut button's exported template data.
 *
 * Covers issue #46's HITL finding: shown permanently, the Plenumsphase control
 * covered the Aufgabenbot chat panel underneath it. This widget wraps the
 * shared {@see plenumsphase_control} with the extra data its launcher button
 * needs.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\aufgabenprofil;
use moodle_url;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see plenumsphase_shortcut}.
 *
 * @covers \local_ai_task_guide\output\plenumsphase_shortcut
 */
final class plenumsphase_shortcut_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Build an active, unlocked profile for cmid 7.
     *
     * @return aufgabenprofil
     */
    private function active_profile(): aufgabenprofil {
        $profile = new aufgabenprofil(0, (object) ['cmid' => 7, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $profile->save();
        $profile->activate();

        return $profile;
    }

    /**
     * The exported data carries everything {@see plenumsphase_control}'s template
     * needs (delegated, not duplicated — DRY) plus the button's own title.
     */
    public function test_export_carries_control_data_and_button_title(): void {
        global $PAGE;

        $profile = $this->active_profile();
        $returnurl = new moodle_url('/local/ai_task_guide/teacher_view.php', ['cmid' => 7]);

        $shortcut = new plenumsphase_shortcut(7, $profile, $returnurl);
        $data = $shortcut->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame(7, $data->cmid);
        $this->assertFalse($data->locked);
        $this->assertSame(get_string('plenumsphase_status_unlocked', 'local_ai_task_guide'), $data->statustext);
        $this->assertSame(get_string('plenumsphase_shortcut_button', 'local_ai_task_guide'), $data->buttontitle);
    }

    /**
     * The template's documentation comment must not leak into the rendered
     * HTML. A Mustache comment ({{! ... }}) closes at the FIRST "}}" it
     * encounters; the comment body previously contained a literal partial
     * reference ({{> ...}}) whose own closing "}}" ended the comment early,
     * leaking the rest of the doc text (including the JSON example) onto
     * every activity page where this widget renders.
     */
    public function test_rendered_output_does_not_leak_documentation_comment(): void {
        global $PAGE;

        $profile = $this->active_profile();
        $returnurl = new moodle_url('/local/ai_task_guide/teacher_view.php', ['cmid' => 7]);

        $shortcut = new plenumsphase_shortcut(7, $profile, $returnurl);
        $renderer = $PAGE->get_renderer('core');
        $html = $renderer->render_from_template(
            'local_ai_task_guide/plenumsphase_shortcut',
            $shortcut->export_for_template($renderer)
        );

        $this->assertStringNotContainsString('requires, plus', $html);
        $this->assertStringNotContainsString('Example context', $html);
    }
}
