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
 * Unit tests for the Aufgabenprofil activate/deactivate transition (issue #58).
 *
 * Covers acceptance criteria: activation with an empty Aufgabenprompt is
 * rejected, activation with a non-empty Aufgabenprompt succeeds, deactivation
 * always succeeds — the same rules previously duplicated in dashboard.php and
 * manage_profile.php.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see profile_transition}.
 *
 * @covers \local_ai_task_guide\local\profile_transition
 */
final class profile_transition_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Build and persist a draft Aufgabenprofil for the given cmid.
     *
     * @param int $cmid
     * @param array $overrides Additional/overriding property values.
     * @return aufgabenprofil
     */
    private function draft_profile(int $cmid, array $overrides = []): aufgabenprofil {
        $record = (object) array_merge([
            'cmid' => $cmid,
            'title' => 'Testaufgabe',
        ], $overrides);

        $profile = new aufgabenprofil(0, $record);
        $profile->save();

        return $profile;
    }

    /**
     * Activation is blocked when the Aufgabenprompt is empty.
     */
    public function test_activation_without_prompt_is_rejected(): void {
        $profile = $this->draft_profile(201);

        $result = profile_transition::apply($profile, 'activate');

        $this->assertFalse($result->is_success());
        $this->assertSame(get_string('error_activatewithoutprompt', 'local_ai_task_guide'), $result->get_message());
        $this->assertSame(\core\output\notification::NOTIFY_ERROR, $result->get_notificationtype());
        $this->assertFalse($profile->is_active());
    }

    /**
     * Activation with a non-empty Aufgabenprompt succeeds.
     */
    public function test_activation_with_prompt_succeeds(): void {
        $profile = $this->draft_profile(202, ['prompt' => 'Erklaere den Satz des Pythagoras.']);

        $result = profile_transition::apply($profile, 'activate');

        $this->assertTrue($result->is_success());
        $this->assertSame(get_string('profile_activated', 'local_ai_task_guide'), $result->get_message());
        $this->assertSame(\core\output\notification::NOTIFY_SUCCESS, $result->get_notificationtype());
        $this->assertTrue($profile->is_active());
    }

    /**
     * Deactivation always succeeds and keeps the profile's data intact.
     */
    public function test_deactivation_succeeds_and_keeps_data(): void {
        $profile = $this->draft_profile(203, ['prompt' => 'Erklaere den Satz des Pythagoras.']);
        $profile->activate();

        $result = profile_transition::apply($profile, 'deactivate');

        $this->assertTrue($result->is_success());
        $this->assertSame(get_string('profile_deactivated', 'local_ai_task_guide'), $result->get_message());
        $this->assertSame(\core\output\notification::NOTIFY_SUCCESS, $result->get_notificationtype());
        $this->assertFalse($profile->is_active());
        $this->assertSame('Erklaere den Satz des Pythagoras.', $profile->get('prompt'));
    }
}
