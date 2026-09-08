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
 * Unit tests for the Profil-Editor's inactive-profile hint (issue #210).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;

/**
 * Tests for {@see profile_inactive_hint}.
 *
 * @covers \local_ai_task_guide\local\profile_inactive_hint
 */
final class profile_inactive_hint_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Build and persist an Aufgabenprofil for the given cmid.
     *
     * @param int $cmid
     * @param array $overrides Additional/overriding property values.
     * @return aufgabenprofil
     */
    private function build_profile(int $cmid, array $overrides = []): aufgabenprofil {
        $record = (object) array_merge([
            'cmid' => $cmid,
            'title' => 'Testaufgabe',
        ], $overrides);

        $profile = new aufgabenprofil(0, $record);
        $profile->save();

        return $profile;
    }

    /**
     * A draft (not yet activated) Aufgabenprofil gets the hint.
     */
    public function test_draft_profile_gets_hint(): void {
        $profile = $this->build_profile(301);

        $hint = profile_inactive_hint::for_profile($profile);

        $this->assertSame(get_string('profile_inactive_hint', 'local_ai_task_guide'), $hint);
    }

    /**
     * A deactivated (previously active, now draft) Aufgabenprofil also gets the hint.
     */
    public function test_deactivated_profile_gets_hint(): void {
        $profile = $this->build_profile(302, ['prompt' => 'Erklaere den Satz des Pythagoras.']);
        $profile->activate();
        $profile->deactivate();

        $hint = profile_inactive_hint::for_profile($profile);

        $this->assertSame(get_string('profile_inactive_hint', 'local_ai_task_guide'), $hint);
    }

    /**
     * An active Aufgabenprofil gets no hint.
     */
    public function test_active_profile_gets_no_hint(): void {
        $profile = $this->build_profile(303, ['prompt' => 'Erklaere den Satz des Pythagoras.']);
        $profile->activate();

        $hint = profile_inactive_hint::for_profile($profile);

        $this->assertNull($hint);
    }
}
