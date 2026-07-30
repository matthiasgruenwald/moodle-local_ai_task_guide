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
 * Tests for local_ai_task_guide navigation callbacks.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;


/**
 * Tests for callbacks in lib.php.
 *
 * @covers ::local_ai_task_guide_extend_settings_navigation
 */
final class lib_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        \local_ai_task_guide\local\seitenentscheid::reset();
    }

    /**
     * Editing teachers can open the Aufgabenprofil-Editor directly from the
     * activity settings navigation ("Mehr" menu) — issue #46 HITL finding:
     * the floating Gear-Icon (issue #22) was the only entry point, and a
     * page reachable solely through a floating button (not via navigation)
     * felt disorienting.
     */
    public function test_activity_settings_navigation_contains_profile_editor_for_editing_teacher(): void {
        global $CFG, $PAGE;

        require_once($CFG->dirroot . '/local/ai_task_guide/lib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        \local_ai_task_guide\kurseinstellung::set_enabled_for_course($course->id, true);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $modinfo = get_fast_modinfo($course, $teacher->id);
        $cm = $modinfo->get_cm($page->cmid);
        $context = \context_module::instance($cm->id);
        $PAGE->set_cm($cm, $course);
        $PAGE->set_context($context);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);

        \local_ai_task_guide_extend_settings_navigation($PAGE->settingsnav, $context);
        $modulesettings = $PAGE->settingsnav->find('modulesettings', \navigation_node::TYPE_SETTING);
        $node = $modulesettings->get('local_ai_task_guide_profile_editor');

        $this->assertInstanceOf(\navigation_node::class, $node);
        $this->assertStringContainsString('/local/ai_task_guide/manage_profile.php', (string) $node->action);
        $this->assertSame($cm->id, $node->action->param('cmid'));
    }

    /**
     * Non-editing teachers must not receive an Aufgabenprofil editing entry.
     */
    public function test_activity_settings_navigation_hides_profile_editor_without_capability(): void {
        global $CFG, $PAGE;

        require_once($CFG->dirroot . '/local/ai_task_guide/lib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        \local_ai_task_guide\kurseinstellung::set_enabled_for_course($course->id, true);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'teacher');
        $this->setUser($teacher);

        $modinfo = get_fast_modinfo($course, $teacher->id);
        $cm = $modinfo->get_cm($page->cmid);
        $context = \context_module::instance($cm->id);
        $PAGE->set_cm($cm, $course);
        $PAGE->set_context($context);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);

        \local_ai_task_guide_extend_settings_navigation($PAGE->settingsnav, $context);
        $modulesettings = $PAGE->settingsnav->find('modulesettings', \navigation_node::TYPE_SETTING);

        $this->assertFalse($modulesettings->get('local_ai_task_guide_profile_editor'));
    }

    /**
     * Non-editing teachers can open the Aufgabenchatbot-Dashboard from the activity settings navigation.
     */
    public function test_activity_settings_navigation_contains_dashboard_for_teacher(): void {
        global $CFG, $PAGE;

        require_once($CFG->dirroot . '/local/ai_task_guide/lib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        \local_ai_task_guide\kurseinstellung::set_enabled_for_course($course->id, true);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'teacher');
        $this->setUser($teacher);

        $modinfo = get_fast_modinfo($course, $teacher->id);
        $cm = $modinfo->get_cm($page->cmid);
        $context = \context_module::instance($cm->id);
        $PAGE->set_cm($cm, $course);
        $PAGE->set_context($context);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);

        \local_ai_task_guide_extend_settings_navigation($PAGE->settingsnav, $context);
        $modulesettings = $PAGE->settingsnav->find('modulesettings', \navigation_node::TYPE_SETTING);
        $node = $modulesettings->get('local_ai_task_guide_dashboard');

        $this->assertInstanceOf(\navigation_node::class, $node);
        $this->assertStringContainsString('/local/ai_task_guide/dashboard.php', (string) $node->action);
        $this->assertSame($cm->id, $node->action->param('cmid'));
        $this->assertFalse($modulesettings->get('local_ai_task_guide_profile_editor'));
    }

    /**
     * Teachers can open the Kurs-Cockpit from the course administration ("Mehr") menu —
     * issue #19 UAT Phase 7 found no entry point existed at all.
     */
    public function test_course_navigation_contains_cockpit_link_for_teacher(): void {
        global $CFG;

        require_once($CFG->dirroot . '/local/ai_task_guide/lib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        \local_ai_task_guide\kurseinstellung::set_enabled_for_course($course->id, true);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'teacher');
        $this->setUser($teacher);

        $context = \context_course::instance($course->id);
        $coursenode = \navigation_node::create('Kurseinstellungen', null, \navigation_node::TYPE_COURSE, null, 'courseadmin');

        \local_ai_task_guide_extend_navigation_course($coursenode, $course, $context);
        $node = $coursenode->get('local_ai_task_guide_course_cockpit');

        $this->assertInstanceOf(\navigation_node::class, $node);
        $this->assertStringContainsString('/local/ai_task_guide/course_cockpit.php', (string) $node->action);
        $this->assertSame($course->id, $node->action->param('courseid'));
    }

    /**
     * Students must not see the Kurs-Cockpit link, mirroring the page's own
     * viewstudentchats capability gate.
     */
    public function test_course_navigation_hides_cockpit_link_without_capability(): void {
        global $CFG;

        require_once($CFG->dirroot . '/local/ai_task_guide/lib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $context = \context_course::instance($course->id);
        $coursenode = \navigation_node::create('Kurseinstellungen', null, \navigation_node::TYPE_COURSE, null, 'courseadmin');

        \local_ai_task_guide_extend_navigation_course($coursenode, $course, $context);

        $this->assertFalse($coursenode->get('local_ai_task_guide_course_cockpit'));
    }

    /**
     * Without the Kurseinstellung, the activity settings navigation must not
     * gain any local_ai_task_guide entries, even for an editing teacher who
     * holds both manageprofile and viewstudentchats (issue #23).
     */
    public function test_activity_settings_navigation_hides_entries_when_course_setting_disabled(): void {
        global $CFG, $PAGE;

        require_once($CFG->dirroot . '/local/ai_task_guide/lib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $modinfo = get_fast_modinfo($course, $teacher->id);
        $cm = $modinfo->get_cm($page->cmid);
        $context = \context_module::instance($cm->id);
        $PAGE->set_cm($cm, $course);
        $PAGE->set_context($context);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);

        \local_ai_task_guide_extend_settings_navigation($PAGE->settingsnav, $context);
        $modulesettings = $PAGE->settingsnav->find('modulesettings', \navigation_node::TYPE_SETTING);

        $this->assertFalse($modulesettings->get('local_ai_task_guide_profile_editor'));
        $this->assertFalse($modulesettings->get('local_ai_task_guide_dashboard'));
    }

    /**
     * Without the Kurseinstellung, the Kurs-Cockpit link must not appear in
     * the course administration menu, even for a teacher with
     * viewstudentchats (issue #23).
     */
    public function test_course_navigation_hides_cockpit_link_when_course_setting_disabled(): void {
        global $CFG;

        require_once($CFG->dirroot . '/local/ai_task_guide/lib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'teacher');
        $this->setUser($teacher);

        $context = \context_course::instance($course->id);
        $coursenode = \navigation_node::create('Kurseinstellungen', null, \navigation_node::TYPE_COURSE, null, 'courseadmin');

        \local_ai_task_guide_extend_navigation_course($coursenode, $course, $context);

        $this->assertFalse($coursenode->get('local_ai_task_guide_course_cockpit'));
    }
}
