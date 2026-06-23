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
 * Capability matrix tests for the Plenumsphase lock/unlock control (issue #7).
 *
 * `local/ai_task_guide:manageplenumsphase` gates `plenumsphase.php` and the
 * rendering of {@see \local_ai_task_guide\output\plenumsphase_control} on both
 * entry points (activity-page shortcut and Aufgabenchatbot-Dashboard). It is
 * intentionally granted to *all* teacher archetypes — including non-editing
 * teachers — since starting/ending a Plenumsphase is a classroom-management
 * action, not content editing (unlike `manageprofile`, see {@see dashboard_access_test}).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for the `manageplenumsphase` capability matrix.
 *
 * @coversNothing
 */
final class plenumsphase_access_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course with a visible page activity, returning course and cmid.
     *
     * @return array{0: \stdClass, 1: int} course, cmid
     */
    private function create_course_with_activity(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        return [$course, (int) $page->cmid];
    }

    /**
     * Students cannot start or end a Plenumsphase — they are exactly the
     * audience it is meant to restrict.
     */
    public function test_student_cannot_manage_plenumsphase(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $context = \context_module::instance($cmid);

        $this->assertFalse(has_capability('local/ai_task_guide:manageplenumsphase', $context, $student));
    }

    /**
     * Teachers without editing rights can still start/end the Plenumsphase —
     * unlike `manageprofile`, this is classroom management, not content editing,
     * so the capability is granted to the plain `teacher` archetype too.
     */
    public function test_teacher_without_editing_rights_can_manage_plenumsphase(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'teacher');
        $context = \context_module::instance($cmid);

        $this->assertTrue(has_capability('local/ai_task_guide:manageplenumsphase', $context, $teacher));
    }

    /**
     * Editing teachers hold the capability too.
     */
    public function test_editingteacher_can_manage_plenumsphase(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $context = \context_module::instance($cmid);

        $this->assertTrue(has_capability('local/ai_task_guide:manageplenumsphase', $context, $teacher));
    }

    /**
     * Managers hold the capability via the manager archetype, even without an
     * explicit course-module enrolment.
     */
    public function test_manager_can_manage_plenumsphase_via_archetype(): void {
        global $DB;

        [$course, $cmid] = $this->create_course_with_activity();
        $manager = $this->getDataGenerator()->create_user();
        $context = \context_module::instance($cmid);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($roleid, $manager->id, \context_course::instance($course->id)->id);

        $this->assertTrue(has_capability('local/ai_task_guide:manageplenumsphase', $context, $manager));
    }
}
