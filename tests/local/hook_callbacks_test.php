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
use local_ai_task_guide\kurseinstellung;
use core\hook\output\before_footer_html_generation;
use core_course\hook\after_form_submission;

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
        kurseinstellung::set_enabled_for_course($course->id, true);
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
     * Without the Kurseinstellung, the activity-page hook must inject nothing
     * at all — neither the Plenumsphase control nor the Aufgabenbot widget
     * (issue #23).
     */
    public function test_activity_page_hook_injects_nothing_when_course_setting_disabled(): void {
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
            'status' => 'active',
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

        $this->assertSame('', $output);
    }

    /**
     * Build a testable course edit form for the given course.
     *
     * @param \stdClass $course
     * @return \testable_course_edit_form
     */
    private function build_course_edit_form(\stdClass $course): \testable_course_edit_form {
        global $CFG, $DB, $PAGE;

        require_once($CFG->dirroot . '/course/tests/fixtures/testable_course_edit_form.php');

        $category = $DB->get_record('course_categories', ['id' => $course->category]);
        $args = [
            'course' => $course,
            'category' => $category,
            'editoroptions' => [
                'context' => \context_course::instance($course->id),
                'subdirs' => 0,
            ],
            'returnto' => new \moodle_url('/'),
            'returnurl' => new \moodle_url('/'),
        ];

        $PAGE->set_course($course);

        return new \testable_course_edit_form(null, $args);
    }

    /**
     * The course edit form gains the "Aufgabenchatbot für Aktivitäten in diesem
     * Kurs nutzen" checkbox (issue #23).
     */
    public function test_course_edit_form_contains_aufgabenchatbot_checkbox(): void {
        $course = $this->getDataGenerator()->create_course();

        $courseform = $this->build_course_edit_form($course);

        $this->assertTrue($courseform->get_quick_form()->elementExists('local_ai_task_guide_enabled'));
    }

    /**
     * The checkbox default reflects the persisted Kurseinstellung for an
     * existing course (issue #23).
     */
    public function test_course_edit_form_default_reflects_kurseinstellung(): void {
        $course = $this->getDataGenerator()->create_course();
        kurseinstellung::set_enabled_for_course($course->id, true);

        $courseform = $this->build_course_edit_form($course);
        $courseform->definition_after_data();

        $mform = $courseform->get_quick_form();
        $this->assertEquals(1, $mform->_defaultValues['local_ai_task_guide_enabled']);
    }

    /**
     * New courses without a Kurseinstellung default the checkbox to unchecked
     * (opt-in, issue #23).
     */
    public function test_course_edit_form_default_is_disabled_without_kurseinstellung(): void {
        $course = $this->getDataGenerator()->create_course();

        $courseform = $this->build_course_edit_form($course);
        $courseform->definition_after_data();

        $mform = $courseform->get_quick_form();
        $this->assertEquals(0, $mform->_defaultValues['local_ai_task_guide_enabled']);
    }

    /**
     * Submitting the course edit form with the checkbox ticked enables the
     * Aufgabenchatbot for that course (issue #23).
     */
    public function test_form_submission_enables_kurseinstellung(): void {
        $course = $this->getDataGenerator()->create_course();

        $hook = new after_form_submission((object) ['id' => $course->id, 'local_ai_task_guide_enabled' => 1]);
        hook_callbacks::handle_after_form_submission($hook);

        $this->assertTrue(kurseinstellung::is_enabled_for_course($course->id));
    }

    /**
     * Submitting the course edit form with the checkbox unticked disables the
     * Aufgabenchatbot for that course (issue #23).
     */
    public function test_form_submission_disables_kurseinstellung(): void {
        $course = $this->getDataGenerator()->create_course();
        kurseinstellung::set_enabled_for_course($course->id, true);

        $hook = new after_form_submission((object) ['id' => $course->id, 'local_ai_task_guide_enabled' => 0]);
        hook_callbacks::handle_after_form_submission($hook);

        $this->assertFalse(kurseinstellung::is_enabled_for_course($course->id));
    }

    /**
     * The after_form_submission hook also fires for course creations/updates
     * that have nothing to do with our course edit form (e.g. generators,
     * restore, other plugins' forms) — those must not touch the
     * Kurseinstellung (issue #23).
     */
    public function test_form_submission_without_course_setting_field_does_not_change_kurseinstellung(): void {
        $course = $this->getDataGenerator()->create_course();
        kurseinstellung::set_enabled_for_course($course->id, true);

        $hook = new after_form_submission((object) ['id' => $course->id, 'fullname' => 'Updated name']);
        hook_callbacks::handle_after_form_submission($hook);

        $this->assertTrue(kurseinstellung::is_enabled_for_course($course->id));
    }
}
