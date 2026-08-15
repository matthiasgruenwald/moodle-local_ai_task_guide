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
 * Unit tests for the get_plenumsphase_status external function.
 *
 * Issue #19 UAT (Phase 6) found that the Aufgabenbot widget only learns about a
 * Plenumsphase lock/unlock when the student happens to send a message or
 * reloads the page. This external function backs a JS poll that lets the
 * widget react to lock state changes started by a teacher elsewhere
 * ("nicht starre Seiten, sondern vernetzt").
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\external;

use local_ai_task_guide\aufgabenprofil;


/**
 * Tests for {@see get_plenumsphase_status}.
 *
 * @covers \local_ai_task_guide\external\get_plenumsphase_status
 * @covers \local_ai_task_guide\local\aufgabenbot_fassade
 */
final class get_plenumsphase_status_test extends \advanced_testcase {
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
     * Enrol a fresh student in the course and switch to them.
     *
     * @param \stdClass $course
     * @return \stdClass the student user
     */
    private function enrol_and_login_student(\stdClass $course): \stdClass {
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        return $student;
    }

    /**
     * Outside a Plenumsphase, the status reports `locked = false` (tracer bullet).
     */
    public function test_returns_unlocked_status_for_active_unlocked_profile(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);
        $this->enrol_and_login_student($course);

        $result = get_plenumsphase_status::execute($cmid);

        $this->assertFalse($result['locked']);
        $this->assertSame(0, $result['lockeduntil']);
    }

    /**
     * While a teacher has started the Plenumsphase, the status reports `locked = true`
     * — this is what lets the widget show the lock overlay without a page reload.
     */
    public function test_returns_locked_status_during_plenumsphase(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $profile = $this->activate_profile_for($cmid);
        $profile->lock();
        $this->enrol_and_login_student($course);

        $result = get_plenumsphase_status::execute($cmid);

        $this->assertTrue($result['locked']);
        // An unbounded lock carries no auto-unlock timestamp.
        $this->assertSame(0, $result['lockeduntil']);
    }

    /**
     * A timed Plenumsphase reports its auto-unlock timestamp alongside `locked`, so the
     * reactive widget can keep config.lockeduntil in sync while polling (Issue #122).
     */
    public function test_returns_lockeduntil_for_timed_plenumsphase(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $profile = $this->activate_profile_for($cmid);
        $before = time();
        $profile->lock(15);
        $this->enrol_and_login_student($course);

        $result = get_plenumsphase_status::execute($cmid);

        $this->assertTrue($result['locked']);
        $this->assertGreaterThanOrEqual($before + 15 * MINSECS, $result['lockeduntil']);
        $this->assertLessThanOrEqual(time() + 15 * MINSECS, $result['lockeduntil']);
    }

    /**
     * Once a timed Plenumsphase's auto-unlock timestamp lies in the past, the status
     * reports `locked = false` again — this is what lets the widget reload the page
     * once the Plenumsphase ends, without the student taking any action.
     *
     * Issue #140: the poll is a genuine read webservice — it reports the effective
     * state via the pure is_locked() check but must NOT persist the elapsed
     * auto-unlock (that clean-up belongs to the write paths).
     */
    public function test_reports_unlocked_after_autounlock_expires_without_persisting(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $profile = $this->activate_profile_for($cmid);
        $profile->lock(1);
        $profile->set('lockeduntil', time() - 1);
        $profile->save();
        $this->enrol_and_login_student($course);

        $result = get_plenumsphase_status::execute($cmid);

        $this->assertFalse($result['locked']);
        // Read-only: the stored lock row must NOT have been cleared by this call.
        $reloaded = new aufgabenprofil($profile->get('id'));
        $this->assertTrue((bool) $reloaded->get('locked'));
        $this->assertSame((int) $reloaded->get('lockeduntil'), $result['lockeduntil']);
    }

    /**
     * A user without the local/ai_task_guide:use capability is rejected, mirroring
     * send_message's capability gate.
     */
    public function test_user_without_capability_is_rejected(): void {
        global $DB;

        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);
        $this->enrol_and_login_student($course);

        $context = \context_module::instance($cmid);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('local/ai_task_guide:use', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->expectException(\required_capability_exception::class);
        get_plenumsphase_status::execute($cmid);
    }

    /**
     * Issue #46 HITL finding: a non-editing teacher holding only
     * `viewstudentchats` (not `use`) can also chat with the Aufgabenbot
     * (issue #22) and must be able to poll its lock status the same way
     * students do, mirroring send_message's capability gate.
     */
    public function test_teacher_with_viewstudentchats_only_can_poll_status(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->activate_profile_for($cmid);

        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'teacher');
        $this->setUser($teacher);

        $context = \context_module::instance($cmid);
        $this->assertFalse(has_capability('local/ai_task_guide:use', $context));
        $this->assertTrue(has_capability('local/ai_task_guide:viewstudentchats', $context));

        $result = get_plenumsphase_status::execute($cmid);

        $this->assertFalse($result['locked']);
    }

    /**
     * Issue #162 (spec #157 S13): an activity without any Aufgabenprofil is the
     * explicit "not locked" short-circuit — the poll must not fail on the
     * missing profile and must report an unlocked state.
     */
    public function test_missing_profile_is_reported_not_locked(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $this->enrol_and_login_student($course);

        $result = get_plenumsphase_status::execute($cmid);

        $this->assertFalse($result['locked']);
        $this->assertSame(0, $result['lockeduntil']);
    }

    /**
     * Issue #162 (spec #157 S13): an inactive (draft) Aufgabenprofil is part of
     * the same short-circuit — even a stale lock flag on a profile that was
     * never activated must report "not locked", since there is no active bot.
     */
    public function test_draft_profile_with_stale_lock_is_reported_not_locked(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei dieser Aufgabe.',
        ]);
        $profile->create();
        $profile->lock();
        $this->assertFalse($profile->is_active());
        $this->enrol_and_login_student($course);

        $result = get_plenumsphase_status::execute($cmid);

        $this->assertFalse($result['locked']);
        $this->assertSame(0, $result['lockeduntil']);
    }

    /**
     * Issue #162 (spec #157 S13): deactivating a previously locked profile must
     * flip the poll to "not locked" — the short-circuit covers inactive
     * profiles regardless of their lingering lock state.
     */
    public function test_deactivated_profile_with_stale_lock_is_reported_not_locked(): void {
        [$course, $cmid] = $this->create_course_with_activity();
        $profile = $this->activate_profile_for($cmid);
        $profile->lock();
        $profile->deactivate();
        $this->enrol_and_login_student($course);

        $result = get_plenumsphase_status::execute($cmid);

        $this->assertFalse($result['locked']);
        $this->assertSame(0, $result['lockeduntil']);
    }
}
