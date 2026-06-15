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
 * Unit tests for the Aufgabenbot Gear-Icon (Issue #22).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see aufgabenbot_config_icon}.
 *
 * @covers \local_ai_task_guide\output\aufgabenbot_config_icon
 */
final class aufgabenbot_config_icon_test extends \advanced_testcase {

    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Export enthält cmid, Link zum Aufgabenprofil-Editor und Titel/aria-label.
     */
    public function test_export_provides_cmid_configurl_and_title(): void {
        global $PAGE;

        $icon = new aufgabenbot_config_icon(42);
        $data = $icon->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame(42, $data->cmid);
        $this->assertStringContainsString('/local/ai_task_guide/manage_profile.php', $data->configurl);
        $this->assertEquals(42, (new \moodle_url($data->configurl))->param('cmid'));
        $this->assertSame(get_string('profile_editor_shortcut', 'local_ai_task_guide'), $data->title);
    }

    /**
     * Render erzeugt einen Link auf den Aufgabenprofil-Editor mit Region-Marker fuers JS/CSS.
     */
    public function test_render_outputs_config_icon_link(): void {
        global $PAGE;

        $renderer = $PAGE->get_renderer('local_ai_task_guide');
        $html = $renderer->render_aufgabenbot_config_icon(42);

        $this->assertStringContainsString('data-region="aufgabenbot-config-icon"', $html);
        $this->assertStringContainsString('cmid=42', $html);
    }
}
