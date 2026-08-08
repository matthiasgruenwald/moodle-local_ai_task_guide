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
 * Unit tests for the CM/context resolver (Issue #160 Slice S3, Issue #177 Slice S6).
 *
 * Covers both entry points:
 * - resolve() for External Functions: "gültige cmid", "ungültige cmid", "Zugang-Verhalten".
 * - resolve_for_page() for Seiten-Controller: same invariants, require_login path.
 * Also asserts that no External Function bypasses the resolver directly.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

/**
 * Tests for {@see cm_resolver}.
 *
 * @covers \local_ai_task_guide\local\cm_resolver
 */
final class cm_resolver_test extends \advanced_testcase {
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
     * @param array $moduleoverrides Overrides for create_module().
     * @return array{0: \stdClass, 1: int} course, cmid
     */
    private function create_course_with_activity(array $moduleoverrides = []): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', array_merge(['course' => $course->id], $moduleoverrides));

        return [$course, (int) $page->cmid];
    }

    /**
     * A valid cmid resolves to the user-scoped cm_info and the activity's module
     * context — the same pair the external functions previously built themselves.
     */
    public function test_valid_cmid_resolves_to_cm_and_context(): void {
        [$course, $cmid] = $this->create_course_with_activity();

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        [$cm, $context] = cm_resolver::resolve($cmid);

        $this->assertInstanceOf(\cm_info::class, $cm);
        $this->assertSame($cmid, (int) $cm->id);
        $this->assertSame('page', $cm->modname);
        $this->assertSame((int) $course->id, (int) $cm->course);
        $this->assertTrue($cm->uservisible);

        $this->assertInstanceOf(\context_module::class, $context);
        $this->assertSame(CONTEXT_MODULE, $context->contextlevel);
        $this->assertSame($cmid, (int) $context->instanceid);
        $this->assertSame(\context_module::instance($cmid)->id, $context->id);
    }

    /**
     * An unknown cmid is rejected with the very same exception the previous
     * per-function course-module lookups threw (MUST_EXIST) — behaviour preserved.
     */
    public function test_unknown_cmid_throws_missing_record_exception(): void {
        $this->expectException(\dml_missing_record_exception::class);
        cm_resolver::resolve(999999999);
    }

    /**
     * A user without course access is rejected by the context validation before
     * any Modinfo work happens — "keine zweite Zugangsschiene" preserved.
     */
    public function test_user_without_course_access_is_rejected(): void {
        [$course, $cmid] = $this->create_course_with_activity();

        $outsider = $this->getDataGenerator()->create_user();
        $this->setUser($outsider);

        $this->expectException(\require_login_exception::class);
        cm_resolver::resolve($cmid);
    }

    /**
     * A hidden activity is rejected by the context validation (require_login,
     * "Activity is hidden"), exactly as the previous duplicated blocks did via
     * {@see \core_external\external_api::validate_context()} — behaviour preserved.
     */
    public function test_hidden_activity_is_rejected(): void {
        [$course, $cmid] = $this->create_course_with_activity(['visible' => 0]);

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(\require_login_exception::class);
        $this->expectExceptionMessageMatches('/hidden/i');
        cm_resolver::resolve($cmid);
    }

    // -----------------------------------------------------------------------
    // resolve_for_page() — Seiten-Controller entry point (Issue #177)
    // -----------------------------------------------------------------------

    /**
     * An enrolled teacher with the required capability gets cm_info + context.
     */
    public function test_resolve_for_page_valid_returns_cm_and_context(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        [$cm, $context] = cm_resolver::resolve_for_page($cmid, 'local/ai_task_guide:viewstudentchats');

        $this->assertInstanceOf(\cm_info::class, $cm);
        $this->assertSame($cmid, (int) $cm->id);
        $this->assertInstanceOf(\context_module::class, $context);
        $this->assertSame($cmid, (int) $context->instanceid);
    }

    /**
     * An unknown cmid throws the same dml_missing_record_exception as the webservice entry.
     */
    public function test_resolve_for_page_unknown_cmid_throws(): void {
        $teacher = $this->getDataGenerator()->create_user();
        $this->setUser($teacher);

        $this->expectException(\dml_missing_record_exception::class);
        cm_resolver::resolve_for_page(999999999, 'local/ai_task_guide:viewstudentchats');
    }

    /**
     * A user without course enrolment is rejected by require_login.
     */
    public function test_resolve_for_page_unenrolled_user_is_rejected(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $outsider = $this->getDataGenerator()->create_user();
        $this->setUser($outsider);

        // Moodle 5.0 changed require_login() to throw moodle_exception for unenrolled users.
        $this->expectException(\moodle_exception::class);
        cm_resolver::resolve_for_page($cmid, 'local/ai_task_guide:viewstudentchats');
    }

    /**
     * An enrolled user who lacks the required capability is rejected.
     */
    public function test_resolve_for_page_missing_capability_is_rejected(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        cm_resolver::resolve_for_page($cmid, 'local/ai_task_guide:viewstudentchats');
    }

    // -----------------------------------------------------------------------
    // Structural: no External Function bypasses the resolver
    // -----------------------------------------------------------------------

    /**
     * No file in classes/external/ calls validate_context() directly —
     * all webservices must go through cm_resolver::resolve() instead.
     *
     * This guards against regressions where a new external function copies the
     * old "four-line preamble" instead of using the resolver (Issue #177 AC).
     */
    public function test_no_external_function_bypasses_resolver(): void {
        $dir = __DIR__ . '/../../classes/external';
        $files = glob($dir . '/*.php');
        $this->assertNotEmpty($files, 'classes/external/ must contain at least one file');

        foreach ($files as $file) {
            $source = file_get_contents($file);
            $this->assertStringNotContainsString(
                'validate_context(',
                $source,
                basename($file) . ' calls validate_context() directly — use cm_resolver::resolve() instead'
            );
        }
    }
}
