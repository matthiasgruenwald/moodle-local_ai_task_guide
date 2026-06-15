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
 * Unit tests for the per-course Aufgabenchatbot setting.
 *
 * Covers issue #23 acceptance criteria: navigation entries appear only when
 * the per-course setting is enabled, and the migration sets the correct
 * default for existing courses with Aufgabenprofile.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see kurseinstellung}.
 *
 * @covers \local_ai_task_guide\kurseinstellung
 */
final class kurseinstellung_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * New courses default to disabled — opt-in (issue #23).
     */
    public function test_is_enabled_for_course_defaults_to_false(): void {
        $course = $this->getDataGenerator()->create_course();

        $this->assertFalse(kurseinstellung::is_enabled_for_course($course->id));
    }

    /**
     * Enabling and disabling the setting persists across lookups.
     */
    public function test_set_enabled_for_course_persists_value(): void {
        $course = $this->getDataGenerator()->create_course();

        kurseinstellung::set_enabled_for_course($course->id, true);
        $this->assertTrue(kurseinstellung::is_enabled_for_course($course->id));

        kurseinstellung::set_enabled_for_course($course->id, false);
        $this->assertFalse(kurseinstellung::is_enabled_for_course($course->id));
    }

    /**
     * Migration enables the setting for existing courses with at least one
     * Aufgabenprofil, and leaves courses without one disabled (issue #23
     * acceptance criterion "Migration setzt Default korrekt").
     */
    public function test_migrate_existing_courses_with_profiles_enables_only_courses_with_profile(): void {
        $generator = $this->getDataGenerator();

        $coursewithprofile = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $coursewithprofile->id]);
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $page->cmid,
            'prompt' => 'Hilf bei dieser Aufgabe.',
        ]);
        $profile->create();

        $coursewithoutprofile = $generator->create_course();

        kurseinstellung::migrate_existing_courses_with_profiles();

        $this->assertTrue(kurseinstellung::is_enabled_for_course($coursewithprofile->id));
        $this->assertFalse(kurseinstellung::is_enabled_for_course($coursewithoutprofile->id));
    }

    /**
     * Migration does not override a setting an admin already configured explicitly.
     */
    public function test_migrate_existing_courses_with_profiles_does_not_override_explicit_setting(): void {
        $generator = $this->getDataGenerator();

        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $page->cmid,
            'prompt' => 'Hilf bei dieser Aufgabe.',
        ]);
        $profile->create();

        kurseinstellung::set_enabled_for_course($course->id, false);

        kurseinstellung::migrate_existing_courses_with_profiles();

        $this->assertFalse(kurseinstellung::is_enabled_for_course($course->id));
    }
}
