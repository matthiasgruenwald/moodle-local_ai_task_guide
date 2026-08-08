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
 * Tests for the Seitenentscheid: one visibility decision per page build.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\kurseinstellung;

/**
 * Tests for {@see seitenentscheid}.
 *
 * @covers \local_ai_task_guide\local\seitenentscheid
 */
final class seitenentscheid_test extends \advanced_testcase {
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        seitenentscheid::reset();
    }

    /**
     * Data provider: visibility matrix across role, profile status, activity visibility and lock state.
     *
     * @return array<string, array{string, ?string, bool, bool, bool, bool, bool}>
     */
    public static function visibility_matrix_provider(): array {
        $cases = [];
        $roles = ['student', 'teacher', 'editingteacher'];
        $profiles = [null, aufgabenprofil::STATUS_DRAFT, aufgabenprofil::STATUS_ACTIVE];
        $visibilities = [true, false];
        $locks = [false, true];

        foreach ($roles as $role) {
            foreach ($profiles as $profile) {
                foreach ($visibilities as $visible) {
                    foreach ($locks as $locked) {
                        $uservisible = $visible || $role !== 'student';
                        $canuse = true;
                        $active = $profile === aufgabenprofil::STATUS_ACTIVE;
                        $hasmanageplenums = $role === 'editingteacher' || $role === 'teacher';

                        $expectedbot = $active && $uservisible && $canuse;
                        $expectedconfig = $role === 'editingteacher';
                        $expectedplenums = $hasmanageplenums && $active;

                        $label = sprintf(
                            '%s/%s/vis%d/lock%d',
                            $role,
                            $profile ?? 'none',
                            $visible ? 1 : 0,
                            $locked ? 1 : 0
                        );
                        $cases[$label] = [
                            $role, $profile, $visible, $locked,
                            $expectedbot, $expectedconfig, $expectedplenums,
                        ];
                    }
                }
            }
        }

        return $cases;
    }

    /**
     * The visibility matrix produces exactly the previous behaviour for every combination.
     *
     * @dataProvider visibility_matrix_provider
     * @param string $role Role name.
     * @param string|null $profilestatus Profile status or null.
     * @param bool $visible Activity visible flag.
     * @param bool $locked Profile lock flag.
     * @param bool $expectedbot Expected bot visibility.
     * @param bool $expectedconfig Expected config visibility.
     * @param bool $expectedplenums Expected plenums visibility.
     */
    public function test_visibility_matrix(
        string $role,
        ?string $profilestatus,
        bool $visible,
        bool $locked,
        bool $expectedbot,
        bool $expectedconfig,
        bool $expectedplenums
    ): void {
        global $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        kurseinstellung::set_enabled_for_course($course->id, true);
        $page = $generator->create_module('page', [
            'course' => $course->id,
            'visible' => $visible ? 1 : 0,
        ]);
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, $role);
        $this->setUser($user);

        if ($profilestatus !== null) {
            $profile = new aufgabenprofil(0, (object) [
                'cmid' => $page->cmid,
                'prompt' => 'Hilf bei dieser Aufgabe.',
            ]);
            $profile->create();
            if ($profilestatus === aufgabenprofil::STATUS_ACTIVE) {
                $profile->activate();
            }
            if ($locked) {
                $profile->lock();
            }
        }

        $modinfo = get_fast_modinfo($course, $user->id);
        $cm = $modinfo->get_cm($page->cmid);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);

        $entscheid = seitenentscheid::for_page($cm, (int) $user->id);

        $this->assertSame($expectedbot, $entscheid->showaufgabenbot);
        $this->assertSame($expectedconfig, $entscheid->showconfigicon);
        $this->assertSame($expectedplenums, $entscheid->showplenumsphase);

        if ($profilestatus !== null) {
            $this->assertNotNull($entscheid->profile);
        } else {
            $this->assertNull($entscheid->profile);
        }
    }

    public function test_for_page_returns_same_instance_on_second_call(): void {
        global $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        kurseinstellung::set_enabled_for_course($course->id, true);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $modinfo = get_fast_modinfo($course, $user->id);
        $cm = $modinfo->get_cm($page->cmid);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);

        $first = seitenentscheid::for_page($cm, (int) $user->id);
        $second = seitenentscheid::for_page($cm, (int) $user->id);

        $this->assertSame($first, $second);
    }

    public function test_course_setting_loaded_once_across_calls(): void {
        global $CFG, $DB, $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        kurseinstellung::set_enabled_for_course($course->id, true);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'editingteacher');
        $this->setUser($user);

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $page->cmid,
            'prompt' => 'Hilf bei dieser Aufgabe.',
        ]);
        $profile->create();
        $profile->activate();

        $modinfo = get_fast_modinfo($course, $user->id);
        $cm = $modinfo->get_cm($page->cmid);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);

        $context = \context_module::instance($cm->id);
        has_capability('local/ai_task_guide:manageprofile', $context);
        has_capability('local/ai_task_guide:manageplenumsphase', $context);
        has_capability('local/ai_task_guide:use', $context);

        $CFG->perfdebug = 15;
        $readsbefore = $DB->perf_get_reads();

        seitenentscheid::for_page($cm, (int) $user->id);

        $readsafterfirst = $DB->perf_get_reads();

        seitenentscheid::for_page($cm, (int) $user->id);

        $readsaftersecond = $DB->perf_get_reads();

        $this->assertLessThanOrEqual(3, $readsafterfirst - $readsbefore);
        $this->assertSame(0, $readsaftersecond - $readsafterfirst);
    }

    public function test_disabled_course_yields_all_false(): void {
        global $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'editingteacher');
        $this->setUser($user);

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $page->cmid,
            'prompt' => 'Hilf bei dieser Aufgabe.',
        ]);
        $profile->create();
        $profile->activate();

        $modinfo = get_fast_modinfo($course, $user->id);
        $cm = $modinfo->get_cm($page->cmid);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);

        $entscheid = seitenentscheid::for_page($cm, (int) $user->id);

        $this->assertFalse($entscheid->showaufgabenbot);
        $this->assertFalse($entscheid->showconfigicon);
        $this->assertFalse($entscheid->showplenumsphase);
        $this->assertNull($entscheid->profile);
    }

    public function test_is_course_enabled_uses_cache(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        kurseinstellung::set_enabled_for_course($course->id, true);

        $this->assertTrue(seitenentscheid::is_course_enabled((int) $course->id));

        kurseinstellung::set_enabled_for_course($course->id, false);

        $this->assertTrue(seitenentscheid::is_course_enabled((int) $course->id));

        seitenentscheid::reset();

        $this->assertFalse(seitenentscheid::is_course_enabled((int) $course->id));
    }

    public function test_reset_clears_decision_cache(): void {
        global $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        kurseinstellung::set_enabled_for_course($course->id, true);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $modinfo = get_fast_modinfo($course, $user->id);
        $cm = $modinfo->get_cm($page->cmid);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);

        $first = seitenentscheid::for_page($cm, (int) $user->id);
        seitenentscheid::reset();
        $second = seitenentscheid::for_page($cm, (int) $user->id);

        $this->assertNotSame($first, $second);
    }
}
