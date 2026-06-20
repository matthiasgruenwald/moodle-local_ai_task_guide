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
 * Unit tests for the Aufgabenbot visibility resolution.
 *
 * Covers acceptance criterion "Bot erscheint nur bei aktivem Profil; verschwindet
 * bei draft, bei nicht sichtbarer/verfuegbarer Aktivitaet" from issue #3.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

defined('MOODLE_INTERNAL') || die();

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
     * Create a course, a visible page activity in it, and a student enrolled in the course.
     *
     * @param array $moduleoverrides Overrides for create_module() (e.g. 'visible' => 0).
     * @return array{0: \stdClass, 1: \cm_info, 2: \stdClass} course, cm_info, student
     */
    private function create_course_with_activity_and_student(array $moduleoverrides = []): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', array_merge(['course' => $course->id], $moduleoverrides));
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');

        $modinfo = get_fast_modinfo($course, $student->id);
        $cm = $modinfo->get_cm($page->cmid);

        return [$course, $cm, $student];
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
     * No Aufgabenprofil at all -> bot is not visible, regardless of activity visibility.
     */
    public function test_bot_hidden_when_no_profile_exists(): void {
        [, $cm, $student] = $this->create_course_with_activity_and_student();

        $this->assertFalse(aufgabenbot::has_active_profile((int) $cm->id));
        $this->assertFalse(aufgabenbot::is_visible_for($cm, (int) $student->id));
    }

    /**
     * A draft Aufgabenprofil keeps the bot hidden (Acceptance criterion: "verschwindet bei draft").
     */
    public function test_bot_hidden_when_profile_is_draft(): void {
        [, $cm, $student] = $this->create_course_with_activity_and_student();

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cm->id, 'title' => 'Entwurf']);
        $profile->create();

        $this->assertSame(aufgabenprofil::STATUS_DRAFT, $profile->get('status'));
        $this->assertFalse(aufgabenbot::has_active_profile((int) $cm->id));
        $this->assertFalse(aufgabenbot::is_visible_for($cm, (int) $student->id));
    }

    /**
     * An active Aufgabenprofil on a visible/available activity makes the bot visible.
     */
    public function test_bot_visible_when_profile_active_and_activity_accessible(): void {
        [, $cm, $student] = $this->create_course_with_activity_and_student();
        $this->activate_profile_for((int) $cm->id);

        $this->assertTrue(aufgabenbot::has_active_profile((int) $cm->id));
        $this->assertTrue($cm->uservisible);
        $this->assertTrue(aufgabenbot::is_visible_for($cm, (int) $student->id));
    }

    /**
     * An active profile on a hidden activity must not show the bot — no second access channel
     * (PRD: "must use Moodle visibility and availability rules").
     */
    public function test_bot_hidden_when_activity_is_hidden_despite_active_profile(): void {
        [, $cm, $student] = $this->create_course_with_activity_and_student(['visible' => 0]);
        $this->activate_profile_for((int) $cm->id);

        $this->assertTrue(aufgabenbot::has_active_profile((int) $cm->id));
        $this->assertFalse($cm->uservisible);
        $this->assertFalse(aufgabenbot::is_visible_for($cm, (int) $student->id));
    }

    /**
     * Returning an active profile to draft hides the bot again, but keeps the profile data
     * (PRD story 18 / CONTEXT.md "Profilstatus").
     */
    public function test_bot_disappears_after_deactivation_but_profile_data_persists(): void {
        [, $cm, $student] = $this->create_course_with_activity_and_student();
        $profile = $this->activate_profile_for((int) $cm->id);
        $this->assertTrue(aufgabenbot::is_visible_for($cm, (int) $student->id));

        $profile->deactivate();

        $this->assertFalse(aufgabenbot::is_visible_for($cm, (int) $student->id));
        $reloaded = aufgabenprofil::get_for_cmid((int) $cm->id);
        $this->assertNotNull($reloaded);
        $this->assertSame(aufgabenprofil::STATUS_DRAFT, $reloaded->get('status'));
        $this->assertSame('Hilf bei dieser Aufgabe.', $reloaded->get('prompt'));
    }

    /**
     * A teacher (with editing capability) on a visible activity is also gated by the same rules:
     * the resolver itself does not special-case roles — capability enforcement happens at the
     * external function/hook layer (Acceptance criterion: "Capability local/ai_task_guide:use
     * korrekt durchgesetzt").
     */
    public function test_visibility_resolution_is_role_agnostic_and_relies_on_uservisible(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');

        $this->activate_profile_for($page->cmid);

        $modinfo = get_fast_modinfo($course, $teacher->id);
        $cm = $modinfo->get_cm($page->cmid);

        $this->assertTrue(aufgabenbot::is_visible_for($cm, (int) $teacher->id));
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
