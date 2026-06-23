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
 * Capability matrix tests for the Kurs-Cockpit (issue #8).
 *
 * `course_cockpit.php` gates page access with `viewstudentchats` checked at
 * course context, and uses `manageprofile` (also at course context) to decide
 * whether to render edit links. This suite verifies the expected capability
 * matrix per role mirrors the established Aufgabenchatbot-Dashboard behavior,
 * adapted to course-level checks.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for the Kurs-Cockpit capability matrix at course context.
 *
 * @coversNothing
 */
final class course_cockpit_access_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course, returning it.
     *
     * @return \stdClass course
     */
    private function create_course(): \stdClass {
        return $this->getDataGenerator()->create_course();
    }

    /**
     * Enrol a user with the given role into the course.
     *
     * @param \stdClass $course
     * @param string $role
     * @return \stdClass the enrolled user
     */
    private function enrol(\stdClass $course, string $role): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, $role);

        return $user;
    }

    /**
     * Students cannot access the Kurs-Cockpit — `viewstudentchats` is
     * explicitly not granted to the student archetype, so the page-level gate
     * blocks them outright.
     */
    public function test_student_cannot_view_cockpit(): void {
        $course = $this->create_course();
        $student = $this->enrol($course, 'student');
        $context = \context_course::instance($course->id);

        $this->assertFalse(has_capability('local/ai_task_guide:viewstudentchats', $context, $student));
    }

    /**
     * Teachers without editing rights can view the Kurs-Cockpit (the summary
     * overview is read-only for them) but cannot see edit links — they lack
     * `manageprofile`, exactly as in the Aufgabenchatbot-Dashboard.
     */
    public function test_teacher_without_editing_can_view_but_not_manage_profile(): void {
        $course = $this->create_course();
        $teacher = $this->enrol($course, 'teacher');
        $context = \context_course::instance($course->id);

        $this->assertTrue(has_capability('local/ai_task_guide:viewstudentchats', $context, $teacher));
        $this->assertFalse(has_capability('local/ai_task_guide:manageprofile', $context, $teacher));
    }

    /**
     * Editing teachers can view the Kurs-Cockpit and see edit links — they hold
     * both `viewstudentchats` and `manageprofile`.
     */
    public function test_editingteacher_can_view_and_manage_profile(): void {
        $course = $this->create_course();
        $teacher = $this->enrol($course, 'editingteacher');
        $context = \context_course::instance($course->id);

        $this->assertTrue(has_capability('local/ai_task_guide:viewstudentchats', $context, $teacher));
        $this->assertTrue(has_capability('local/ai_task_guide:manageprofile', $context, $teacher));
    }

    /**
     * Managers hold both capabilities via the manager archetype even without an
     * explicit enrolment — consistent with the Aufgabenchatbot-Dashboard matrix.
     */
    public function test_manager_can_view_and_manage_profile_via_archetype(): void {
        global $DB;

        $course = $this->create_course();
        $manager = $this->getDataGenerator()->create_user();
        $context = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($roleid, $manager->id, $context->id);

        $this->assertTrue(has_capability('local/ai_task_guide:viewstudentchats', $context, $manager));
        $this->assertTrue(has_capability('local/ai_task_guide:manageprofile', $context, $manager));
    }
}
