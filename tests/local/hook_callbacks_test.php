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
 * Tests for activity-page hook callbacks.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;
use core\hook\output\before_footer_html_generation;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see hook_callbacks}.
 *
 * @covers \local_ai_task_guide\local\hook_callbacks
 */
final class hook_callbacks_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * The activity page hook receives Moodle's resolved cm_info object via $PAGE->cm.
     *
     * Teachers with `manageplenumsphase` should see the activity-page shortcut
     * without a TypeError from the Plenumsphase injection helper.
     */
    public function test_activity_page_hook_accepts_cm_info_when_rendering_plenumsphase_control(): void {
        global $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'teacher');
        $this->setUser($teacher);

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $page->cmid,
            'prompt' => 'Hilf bei dieser Aufgabe.',
        ]);
        $profile->create();

        $modinfo = get_fast_modinfo($course, $teacher->id);
        $cm = $modinfo->get_cm($page->cmid);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);

        ob_start();
        try {
            $hook = new before_footer_html_generation($PAGE->get_renderer('core'));
            hook_callbacks::handle_before_footer_html_generation($hook);
            $output = ob_get_clean();
        } catch (\Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }

        $this->assertStringContainsString('data-region="plenumsphase-control"', $output);
        $this->assertStringContainsString('data-cmid="' . $cm->id . '"', $output);
    }

    /**
     * Teachers with `manageprofile` see the Gear-Icon next to the Aufgabenbot-Avatar
     * even when no Aufgabenprofil exists yet for the activity (issue #22) — unlike
     * the Avatar itself, which requires an active profile.
     */
    public function test_activity_page_hook_shows_config_icon_for_manageprofile_without_profile(): void {
        global $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $modinfo = get_fast_modinfo($course, $teacher->id);
        $cm = $modinfo->get_cm($page->cmid);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);

        ob_start();
        try {
            $hook = new before_footer_html_generation($PAGE->get_renderer('core'));
            hook_callbacks::handle_before_footer_html_generation($hook);
            $output = ob_get_clean();
        } catch (\Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }

        $this->assertStringContainsString('data-region="aufgabenbot-config-icon"', $output);
        $this->assertStringContainsString('cmid=' . $cm->id, $output);
    }

    /**
     * Students (without `manageprofile`) must not see the Gear-Icon.
     */
    public function test_activity_page_hook_hides_config_icon_without_manageprofile(): void {
        global $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $modinfo = get_fast_modinfo($course, $student->id);
        $cm = $modinfo->get_cm($page->cmid);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);

        ob_start();
        try {
            $hook = new before_footer_html_generation($PAGE->get_renderer('core'));
            hook_callbacks::handle_before_footer_html_generation($hook);
            $output = ob_get_clean();
        } catch (\Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }

        $this->assertStringNotContainsString('data-region="aufgabenbot-config-icon"', $output);
    }

    /**
     * Teachers with `manageprofile` can see and use the Aufgabenbot-Avatar/Chat-Widget
     * for an active Aufgabenprofil — same view as students — so they can test the bot
     * in their own role without switching to the student role (issue #22).
     */
    public function test_activity_page_hook_shows_aufgabenbot_widget_for_teacher_with_manageprofile(): void {
        global $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $page->cmid,
            'prompt' => 'Hilf bei dieser Aufgabe.',
        ]);
        $profile->create();
        $profile->activate();

        $modinfo = get_fast_modinfo($course, $teacher->id);
        $cm = $modinfo->get_cm($page->cmid);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);

        ob_start();
        try {
            $hook = new before_footer_html_generation($PAGE->get_renderer('core'));
            hook_callbacks::handle_before_footer_html_generation($hook);
            $output = ob_get_clean();
        } catch (\Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }

        $this->assertStringContainsString('data-region="aufgabenbot"', $output);
        $this->assertStringContainsString('data-region="aufgabenbot-config-icon"', $output);
    }

    /**
     * Non-editing teachers (with `viewstudentchats` but without `manageprofile`)
     * also see the Aufgabenbot-Avatar for an active Aufgabenprofil (issue #22) —
     * but not the Gear-Icon, which requires `manageprofile`.
     */
    public function test_activity_page_hook_shows_aufgabenbot_widget_without_config_icon_for_teacher_with_viewstudentchats_only(): void {
        global $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'teacher');
        $this->setUser($teacher);

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $page->cmid,
            'prompt' => 'Hilf bei dieser Aufgabe.',
        ]);
        $profile->create();
        $profile->activate();

        $modinfo = get_fast_modinfo($course, $teacher->id);
        $cm = $modinfo->get_cm($page->cmid);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);

        ob_start();
        try {
            $hook = new before_footer_html_generation($PAGE->get_renderer('core'));
            hook_callbacks::handle_before_footer_html_generation($hook);
            $output = ob_get_clean();
        } catch (\Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }

        $this->assertStringContainsString('data-region="aufgabenbot"', $output);
        $this->assertStringNotContainsString('data-region="aufgabenbot-config-icon"', $output);
    }

}
