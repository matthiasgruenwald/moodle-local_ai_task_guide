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
 * Capability matrix tests for the Aufgabenchatbot-Dashboard (issue #6).
 *
 * Issue #6 explicitly calls for "Capability-Tests pro Rolle (student / teacher
 * ohne editing / editingteacher / manager) decken erlaubte/verbotene Aktionen
 * ab". {@see \local_ai_task_guide\external\generate_summary_test} already covers
 * the `generatesummary` gate from the external-function angle (capability
 * exception thrown, "nothing to summarize" guard); this suite complements it by
 * checking the *combination* of all three Aufgabenchatbot-Dashboard-relevant
 * capabilities (`viewstudentchats`, `generatesummary`, `manageprofile`) per role
 * in one place — exactly the matrix `dashboard.php` consults to decide what to
 * show (header actions, available tabs) and what to gate (activate/deactivate,
 * Zusammenfassung generation).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;


/**
 * Tests for the Aufgabenchatbot-Dashboard's capability matrix.
 *
 * Exercises Moodle's capability framework against the definitions in
 * `db/access.php` rather than any single plugin class — there is no class to
 * name in a covers annotation for a role/capability matrix.
 *
 * @coversNothing
 */
final class dashboard_access_test extends \advanced_testcase {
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
     * Assert the Aufgabenchatbot-Dashboard capability matrix for one user against one context.
     *
     * @param \context_module $context
     * @param \stdClass $user
     * @param bool $viewstudentchats expected `viewstudentchats` capability
     * @param bool $generatesummary expected `generatesummary` capability
     * @param bool $manageprofile expected `manageprofile` capability
     */
    private function assert_capability_matrix(
        \context_module $context,
        \stdClass $user,
        bool $viewstudentchats,
        bool $generatesummary,
        bool $manageprofile
    ): void {
        $this->assertSame(
            $viewstudentchats,
            has_capability('local/ai_task_guide:viewstudentchats', $context, $user),
            'local/ai_task_guide:viewstudentchats'
        );
        $this->assertSame(
            $generatesummary,
            has_capability('local/ai_task_guide:generatesummary', $context, $user),
            'local/ai_task_guide:generatesummary'
        );
        $this->assertSame(
            $manageprofile,
            has_capability('local/ai_task_guide:manageprofile', $context, $user),
            'local/ai_task_guide:manageprofile'
        );
    }

    /**
     * Students hold none of the Aufgabenchatbot-Dashboard capabilities — "Schueler
     * sehen fremde Chats nicht" presupposes they cannot reach the
     * Aufgabenchatbot-Dashboard (its page-level gate is `viewstudentchats`) at all.
     */
    public function test_student_holds_no_dashboard_capability(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->enrol($course, 'student');
        $context = \context_module::instance($cmid);

        $this->assert_capability_matrix($context, $student, false, false, false);
    }

    /**
     * Teachers without editing rights can read Schuelerchats and (re-)generate
     * Zusammenfassungen, but cannot manage Aufgabenprofile (acceptance criterion:
     * "Lehrkraefte ohne Bearbeitungsrechte koennen Chats lesen und
     * Zusammenfassungen generieren, aber keine Aufgabenprofile bearbeiten").
     */
    public function test_teacher_without_editing_rights_can_read_and_summarize_but_not_manage_profile(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $teacher = $this->enrol($course, 'teacher');
        $context = \context_module::instance($cmid);

        $this->assert_capability_matrix($context, $teacher, true, true, false);
    }

    /**
     * Editing teachers hold all three Aufgabenchatbot-Dashboard capabilities,
     * including Aufgabenprofil management — they are the "gemeinsamer Editor" audience.
     */
    public function test_editingteacher_holds_all_dashboard_capabilities(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $teacher = $this->enrol($course, 'editingteacher');
        $context = \context_module::instance($cmid);

        $this->assert_capability_matrix($context, $teacher, true, true, true);
    }

    /**
     * Managers hold all three Aufgabenchatbot-Dashboard capabilities via the
     * manager archetype, even without an explicit course-module enrolment — mirrors
     * {@see \local_ai_task_guide\external\generate_summary_test::test_manager_holds_capability_via_archetype}
     * but checks the full matrix in one place.
     */
    public function test_manager_holds_all_dashboard_capabilities_via_archetype(): void {
        global $DB;

        [$course, $cmid] = $this->create_course_with_activity();
        $manager = $this->getDataGenerator()->create_user();
        $context = \context_module::instance($cmid);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($roleid, $manager->id, \context_course::instance($course->id)->id);

        $this->assert_capability_matrix($context, $manager, true, true, true);
    }
}
