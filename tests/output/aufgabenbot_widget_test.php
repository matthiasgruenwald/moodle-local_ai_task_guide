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
 * Unit tests for the Aufgabenbot widget's exported template data.
 *
 * Covers acceptance criterion "Bot zeigt eigenes Avatar/Icon, Titel und
 * Hinweiszeile aus dem Aufgabenprofil; visuell unterscheidbar von block_ai_chat"
 * from issue #3.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\aufgabenprofil;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see aufgabenbot_widget}.
 *
 * @covers \local_ai_task_guide\output\aufgabenbot_widget
 */
final class aufgabenbot_widget_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * The widget surfaces the profile's own title, opener and icon — its own visual identity,
     * distinguishable from block_ai_chat (PRD user story 12).
     */
    public function test_widget_exports_profiles_own_identity(): void {
        global $PAGE;

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => 7,
            'prompt' => 'Hilf bei Bruchrechnen.',
            'title' => 'Mathe-Coach',
            'opener' => 'Frag mich, wenn du nicht weiterkommst!',
            'icon' => 'robot',
        ]);

        $widget = new aufgabenbot_widget(7, $profile);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame(7, $data->cmid);
        $this->assertSame('Mathe-Coach', $data->title);
        $this->assertSame('Frag mich, wenn du nicht weiterkommst!', $data->hint);
        $this->assertSame('robot', $data->icon);
    }

    /**
     * When the teacher left title/opener empty (both optional even when active), the widget
     * falls back to plugin defaults instead of showing a blank Aufgabenbot.
     */
    public function test_widget_falls_back_to_plugin_defaults_when_profile_fields_are_empty(): void {
        global $PAGE;

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => 7,
            'prompt' => 'Hilf bei Bruchrechnen.',
        ]);

        $widget = new aufgabenbot_widget(7, $profile);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame(get_string('aufgabenbot_defaulttitle', 'local_ai_task_guide'), $data->title);
        $this->assertSame(get_string('aufgabenbot_defaulthint', 'local_ai_task_guide'), $data->hint);
        $this->assertNull($data->icon);
    }

    /**
     * An unlocked Aufgabenbot exports `locked = false` and no overlay text — the
     * default case, chat fully usable (issue #7).
     */
    public function test_widget_exports_unlocked_state_by_default(): void {
        global $PAGE;

        $profile = new aufgabenprofil(0, (object) ['cmid' => 7, 'prompt' => 'Hilf bei Bruchrechnen.']);

        $widget = new aufgabenbot_widget(7, $profile);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->locked);
    }

    /**
     * During the Plenumsphase, the widget exports `locked = true` plus the overlay
     * texts — "Chat-Oberfläche vollständig verdeckt, wie in moo-gpt" (issue #7
     * acceptance criteria): the template needs this to cover the whole panel,
     * including any messages already rendered into it during this session.
     */
    public function test_widget_exports_locked_state_with_overlay_texts(): void {
        global $PAGE;

        $profile = new aufgabenprofil(0, (object) ['cmid' => 7, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $profile->save();
        $profile->activate();
        $profile->lock();

        $widget = new aufgabenbot_widget(7, $profile);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->locked);
        $this->assertSame(get_string('aufgabenbot_locked_title', 'local_ai_task_guide'), $data->lockedtitle);
        $this->assertSame(get_string('aufgabenbot_locked_message', 'local_ai_task_guide'), $data->lockedmessage);
    }
}
