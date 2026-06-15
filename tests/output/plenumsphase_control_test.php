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
 * Unit tests for the Plenumsphase control widget's exported template data.
 *
 * Covers issue #7's "Lehrkraft kann die Plenumsphase sowohl direkt am
 * Aufgabenbot als auch in der Lehreransicht starten/beenden" — this widget is
 * shared by both entry points (DRY), so its exported data must carry
 * everything the template needs regardless of where it is rendered.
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
 * Tests for {@see plenumsphase_control}.
 *
 * @covers \local_ai_task_guide\output\plenumsphase_control
 */
final class plenumsphase_control_test extends \advanced_testcase {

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
     * When the Plenumsphase is not active, the widget exports the unlocked status text,
     * the lock form's action URL/sesskey/returnurl and the duration input's bounds —
     * everything the template needs to offer "Plenumsphase starten" with an optional
     * auto-unlock duration (handoff: "optionale Auto-Entsperrung").
     */
    public function test_control_exports_unlocked_state_with_lock_form_data(): void {
        global $PAGE;

        $profile = $this->active_profile();
        $returnurl = new moodle_url('/local/ai_task_guide/teacher_view.php', ['cmid' => 7]);

        $control = new plenumsphase_control(7, $profile, $returnurl);
        $data = $control->export_for_template($PAGE->get_renderer('core'));

        $this->assertSame(7, $data->cmid);
        $this->assertFalse($data->locked);
        $this->assertSame(get_string('plenumsphase_status_unlocked', 'local_ai_task_guide'), $data->statustext);
        $this->assertSame(sesskey(), $data->sesskey);
        $this->assertSame($returnurl->out(false), $data->returnurl);
        $this->assertSame(get_string('plenumsphase_lock', 'local_ai_task_guide'), $data->locklabel);
        $this->assertSame(get_string('plenumsphase_unlock', 'local_ai_task_guide'), $data->unlocklabel);
        $this->assertSame(get_string('plenumsphase_duration_label', 'local_ai_task_guide'), $data->durationlabel);
        $this->assertSame(
            get_string('plenumsphase_duration_help', 'local_ai_task_guide', aufgabenprofil::MAX_AUTOUNLOCK_MINUTES),
            $data->durationhelp
        );
        $this->assertSame(aufgabenprofil::MAX_AUTOUNLOCK_MINUTES, $data->maxminutes);
        $this->assertNotSame('', $data->actionurl);
    }

    /**
     * When the Plenumsphase is active without an auto-unlock expiry, the widget exports
     * the unbounded "locked" status text and `locked = true` so the template shows the
     * unlock form instead — manual early unlock is always possible (handoff requirement).
     */
    public function test_control_exports_locked_state_without_expiry(): void {
        global $PAGE;

        $profile = $this->active_profile();
        $profile->lock();
        $returnurl = new moodle_url('/local/ai_task_guide/teacher_view.php', ['cmid' => 7]);

        $control = new plenumsphase_control(7, $profile, $returnurl);
        $data = $control->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->locked);
        $this->assertSame(get_string('plenumsphase_status_locked', 'local_ai_task_guide'), $data->statustext);
    }

    /**
     * When the Plenumsphase is active with an auto-unlock expiry, the widget exports the
     * "locked until <time>" status text with the formatted expiry timestamp — surfacing
     * the configured auto-unlock so the teacher can see when the chat reopens. Only the
     * time of day is shown (no weekday/date, issue #32): the auto-unlock practically
     * always happens on the same day.
     */
    public function test_control_exports_locked_state_with_expiry_in_status_text(): void {
        global $PAGE;

        $profile = $this->active_profile();
        $profile->lock(30);
        $returnurl = new moodle_url('/local/ai_task_guide/teacher_view.php', ['cmid' => 7]);

        $control = new plenumsphase_control(7, $profile, $returnurl);
        $data = $control->export_for_template($PAGE->get_renderer('core'));

        $expected = get_string('plenumsphase_status_locked_until', 'local_ai_task_guide',
            userdate($profile->get('lockeduntil'), get_string('strftimetime24', 'langconfig')));
        $this->assertTrue($data->locked);
        $this->assertSame($expected, $data->statustext);
    }
}
