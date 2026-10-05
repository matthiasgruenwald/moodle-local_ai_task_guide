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
 * Unit tests for the single "Aufgabenbot nutzbar?" gate (issue #149).
 *
 * Covers the acceptance criterion "Bot erscheint nur bei aktivem Profil;
 * verschwindet bei draft, bei nicht sichtbarer/verfuegbarer Aktivitaet"
 * (issue #3) plus the capability gate ("Capability local/ai_task_guide:use
 * korrekt durchgesetzt") for every denial the consumers can hit: aktiv/draft,
 * versteckte Aktivität, fehlende Capability.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;


/**
 * Tests for {@see aufgabenbot}.
 *
 * @covers \local_ai_task_guide\aufgabenbot
 */
final class aufgabenbot_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course, a page activity in it, and a user enrolled with the given role.
     *
     * @param string $role The enrolment role shortname.
     * @param array $moduleoverrides Overrides for create_module() (e.g. 'visible' => 0).
     * @return array{0: \stdClass, 1: \cm_info, 2: \stdClass} course, cm_info, user
     */
    private function create_course_with_activity_and_user(string $role = 'student', array $moduleoverrides = []): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', array_merge(['course' => $course->id], $moduleoverrides));
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, $role);

        $modinfo = get_fast_modinfo($course, $user->id);
        $cm = $modinfo->get_cm($page->cmid);

        return [$course, $cm, $user];
    }

    /**
     * Activate an Aufgabenprofil for the given activity with a non-empty prompt.
     *
     * @param int $cmid
     * @return aufgabenprofil
     */
    private function activate_profile_for(int $cmid): aufgabenprofil {
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei dieser Aufgabe.',
        ]);
        $profile->create();
        $profile->activate();

        return $profile;
    }

    /**
     * No Aufgabenprofil at all -> the gate denies with noaccess.
     */
    public function test_gate_denies_when_no_profile_exists(): void {
        [, $cm, $user] = $this->create_course_with_activity_and_user();
        $this->setUser($user);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_error_noaccess', 'local_ai_task_guide'), '/') . '/'
        );
        aufgabenbot::gate($cm, (int) $user->id);
    }

    /**
     * A draft Aufgabenprofil keeps the bot unusable (Acceptance criterion: "verschwindet bei draft").
     */
    public function test_gate_denies_when_profile_is_draft(): void {
        [, $cm, $user] = $this->create_course_with_activity_and_user();
        $profile = new aufgabenprofil(0, (object) ['cmid' => $cm->id, 'title' => 'Entwurf']);
        $profile->create();
        $this->setUser($user);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_error_noaccess', 'local_ai_task_guide'), '/') . '/'
        );
        aufgabenbot::gate($cm, (int) $user->id);
    }

    /**
     * An active Aufgabenprofil on a visible/available activity passes the gate
     * and hands back exactly that profile.
     */
    public function test_gate_passes_and_returns_the_active_profile(): void {
        [, $cm, $user] = $this->create_course_with_activity_and_user();
        $profile = $this->activate_profile_for((int) $cm->id);
        $this->setUser($user);

        $gated = aufgabenbot::gate($cm, (int) $user->id);

        $this->assertSame((int) $profile->get('id'), (int) $gated->get('id'));
        $this->assertSame((int) $cm->id, (int) $gated->get('cmid'));
        $this->assertTrue($gated->is_active());
    }

    /**
     * An active profile on a hidden activity must not pass the gate — no second access
     * channel (PRD: "must use Moodle visibility and availability rules").
     */
    public function test_gate_denies_hidden_activity_despite_active_profile(): void {
        [, $cm, $user] = $this->create_course_with_activity_and_user('student', ['visible' => 0]);
        $this->activate_profile_for((int) $cm->id);
        $this->setUser($user);
        $this->assertFalse($cm->uservisible);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches(
            '/' . preg_quote(get_string('aufgabenbot_error_noaccess', 'local_ai_task_guide'), '/') . '/'
        );
        aufgabenbot::gate($cm, (int) $user->id);
    }

    /**
     * Returning an active profile to draft closes the gate again, but keeps the profile
     * data (PRD story 18 / GLOSSARY.md "Profilstatus").
     */
    public function test_gate_denies_after_deactivation_but_profile_data_persists(): void {
        [, $cm, $user] = $this->create_course_with_activity_and_user();
        $profile = $this->activate_profile_for((int) $cm->id);
        $this->setUser($user);
        $this->assertInstanceOf(aufgabenprofil::class, aufgabenbot::gate($cm, (int) $user->id));

        $profile->deactivate();

        try {
            aufgabenbot::gate($cm, (int) $user->id);
            $this->fail('The gate must deny after the profile was deactivated.');
        } catch (\moodle_exception $e) {
            $this->assertSame('aufgabenbot_error_noaccess', $e->errorcode);
        }

        $reloaded = aufgabenprofil::get_for_cmid((int) $cm->id);
        $this->assertNotNull($reloaded);
        $this->assertSame(aufgabenprofil::STATUS_DRAFT, $reloaded->get('status'));
        $this->assertSame('Hilf bei dieser Aufgabe.', $reloaded->get('prompt'));
    }

    /**
     * Issue #46 HITL finding: a non-editing teacher holding only `viewstudentchats`
     * (not `use`) passes the gate via the capability OR-condition (issue #22).
     */
    public function test_gate_passes_for_teacher_with_only_viewstudentchats_capability(): void {
        [, $cm, $teacher] = $this->create_course_with_activity_and_user('teacher');
        $this->activate_profile_for((int) $cm->id);
        $this->setUser($teacher);

        $context = \context_module::instance($cm->id);
        $this->assertFalse(has_capability('local/ai_task_guide:use', $context));
        $this->assertTrue(has_capability('local/ai_task_guide:viewstudentchats', $context));

        $this->assertInstanceOf(aufgabenprofil::class, aufgabenbot::gate($cm, (int) $teacher->id));
    }

    /**
     * A user without any of the three capabilities fails the gate with a
     * capability exception (Acceptance criterion: "Capability local/ai_task_guide:use
     * korrekt durchgesetzt").
     */
    public function test_gate_denies_missing_capability_with_required_capability_exception(): void {
        global $DB;

        [, $cm, $user] = $this->create_course_with_activity_and_user();
        $this->activate_profile_for((int) $cm->id);
        $this->setUser($user);

        $context = \context_module::instance($cm->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('local/ai_task_guide:use', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->expectException(\required_capability_exception::class);
        aufgabenbot::gate($cm, (int) $user->id);
    }

    /**
     * The capability check comes first: without the capability the gate throws the
     * capability exception even when there is no profile at all.
     */
    public function test_gate_capability_denial_takes_precedence_over_missing_profile(): void {
        global $DB;

        [, $cm, $user] = $this->create_course_with_activity_and_user();
        $this->setUser($user);

        $context = \context_module::instance($cm->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('local/ai_task_guide:use', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->expectException(\required_capability_exception::class);
        aufgabenbot::gate($cm, (int) $user->id);
    }

    /**
     * A student holding only `local/ai_task_guide:use` can use the Aufgabenbot.
     */
    public function test_can_use_true_for_student_with_use_capability(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $context = \context_course::instance($course->id);
        $this->assertTrue(aufgabenbot::can_use($context));
    }

    /**
     * Issue #46 HITL finding: a non-editing teacher holding only
     * `viewstudentchats` (not `use`) must still be able to use the Aufgabenbot
     * in their own role (issue #22) — `can_use()` must apply the same
     * OR-condition the activity-page widget visibility already used.
     */
    public function test_can_use_true_for_teacher_with_only_viewstudentchats_capability(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'teacher');
        $this->setUser($teacher);

        $context = \context_course::instance($course->id);
        $this->assertFalse(has_capability('local/ai_task_guide:use', $context));
        $this->assertTrue(has_capability('local/ai_task_guide:viewstudentchats', $context));
        $this->assertTrue(aufgabenbot::can_use($context));
    }

    /**
     * A user without any of the three capabilities cannot use the Aufgabenbot.
     */
    public function test_can_use_false_without_any_relevant_capability(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $this->setUser($user);

        // Not enrolled in the course at all -> holds none of the three capabilities.
        $context = \context_course::instance($course->id);
        $this->assertFalse(aufgabenbot::can_use($context));
    }
}
