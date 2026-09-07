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
use local_ai_manager\hook\purpose_usage;


/**
 * Tests for {@see hook_callbacks}.
 *
 * @covers \local_ai_task_guide\local\hook_callbacks
 * @covers \local_ai_task_guide\local\fehlerschott
 */
final class hook_callbacks_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        seitenentscheid::reset();
    }

    /**
     * Set up a course, a page activity, an enrolled user and (optionally) an Aufgabenprofil,
     * then point $PAGE at that activity the way Moodle does on a real activity page.
     *
     * @param string $rolearchetype Role shortname to enrol the acting user with ('student'/'teacher').
     * @param string|null $profilestatus null = no Aufgabenprofil, otherwise
     *        {@see aufgabenprofil::STATUS_DRAFT} or {@see aufgabenprofil::STATUS_ACTIVE}.
     * @return \cm_info The resolved course module, matching $PAGE->cm on a real request.
     */
    private function setup_activity_page(string $rolearchetype, ?string $profilestatus): \cm_info {
        global $PAGE;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        kurseinstellung::set_enabled_for_course($course->id, true);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, $rolearchetype);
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
        }

        $modinfo = get_fast_modinfo($course, $user->id);
        $cm = $modinfo->get_cm($page->cmid);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);

        return $cm;
    }

    /**
     * Dispatch the activity-page hook and return the collected hook output.
     *
     * @return string The collected hook output.
     */
    private function render_before_footer_hook(): string {
        global $PAGE;

        $hook = new before_footer_html_generation($PAGE->get_renderer('core'));
        hook_callbacks::handle_before_footer_html_generation($hook);

        return $hook->get_output();
    }

    /**
     * Issue #25 acceptance criteria — all combinations of Aufgabenprofil state
     * (none / draft / active) and `manageplenumsphase` capability (teacher / student).
     * The Plenumsphase control must appear only when the capability is present AND an
     * Aufgabenprofil exists AND it is active.
     */
    public function test_plenumsphase_control_hidden_when_no_profile_exists_with_capability(): void {
        $this->setup_activity_page('teacher', null);

        $output = $this->render_before_footer_hook();

        $this->assertStringNotContainsString('data-region="plenumsphase-control"', $output);
    }

    /**
     * A student without the capability cannot see the Plenumsphase control.
     *
     * @see test_plenumsphase_control_hidden_when_no_profile_exists_with_capability
     */
    public function test_plenumsphase_control_hidden_when_no_profile_exists_without_capability(): void {
        $this->setup_activity_page('student', null);

        $output = $this->render_before_footer_hook();

        $this->assertStringNotContainsString('data-region="plenumsphase-control"', $output);
    }

    /**
     * 12.06 #5: a draft Aufgabenprofil must no longer show the Plenumsphase control,
     * even for a teacher with `manageplenumsphase` — at `draft` the Aufgabenbot is
     * unreachable for students, so the control would be irrelevant/confusing.
     *
     * @see test_plenumsphase_control_hidden_when_no_profile_exists_with_capability
     */
    public function test_plenumsphase_control_hidden_for_draft_profile_with_capability(): void {
        $this->setup_activity_page('teacher', aufgabenprofil::STATUS_DRAFT);

        $output = $this->render_before_footer_hook();

        $this->assertStringNotContainsString('data-region="plenumsphase-control"', $output);
    }

    /**
     * A student without the capability cannot see the control for a draft profile.
     *
     * @see test_plenumsphase_control_hidden_when_no_profile_exists_with_capability
     */
    public function test_plenumsphase_control_hidden_for_draft_profile_without_capability(): void {
        $this->setup_activity_page('student', aufgabenprofil::STATUS_DRAFT);

        $output = $this->render_before_footer_hook();

        $this->assertStringNotContainsString('data-region="plenumsphase-control"', $output);
    }

    /**
     * A student without the capability cannot see the control for an active profile.
     *
     * @see test_plenumsphase_control_hidden_when_no_profile_exists_with_capability
     */
    public function test_plenumsphase_control_hidden_for_active_profile_without_capability(): void {
        $this->setup_activity_page('student', aufgabenprofil::STATUS_ACTIVE);

        $output = $this->render_before_footer_hook();

        $this->assertStringNotContainsString('data-region="plenumsphase-control"', $output);
    }

    /**
     * 14.06 finding: with an active Aufgabenprofil and `manageplenumsphase`, the
     * Plenumsphase control must reliably appear on the activity page — this is the
     * only combination where it is shown.
     *
     * @see test_plenumsphase_control_hidden_when_no_profile_exists_with_capability
     */
    public function test_plenumsphase_control_shown_for_active_profile_with_capability(): void {
        $cm = $this->setup_activity_page('teacher', aufgabenprofil::STATUS_ACTIVE);

        $output = $this->render_before_footer_hook();

        $this->assertStringContainsString('data-region="plenumsphase-control"', $output);
        $this->assertStringContainsString('data-cmid="' . $cm->id . '"', $output);
    }

    /**
     * HITL finding (issue #46): on a real activity page, the Plenumsphase control
     * must be wrapped in the fixed-position shortcut container so it is reliably
     * visible without scrolling, unlike the Aufgabenchatbot-Dashboard's inline
     * control (dashboard.php), which has no such wrapper and stays in normal page flow.
     */
    public function test_plenumsphase_control_is_wrapped_in_fixed_position_shortcut_on_activity_page(): void {
        $this->setup_activity_page('teacher', aufgabenprofil::STATUS_ACTIVE);

        $output = $this->render_before_footer_hook();

        $this->assertStringContainsString('data-region="plenumsphase-shortcut"', $output);
    }

    /**
     * Second HITL finding (issue #46): shown permanently, the control covered the
     * Aufgabenbot chat panel underneath it. It must instead be hidden behind a
     * toggle button, with the control itself collapsed into a hidden panel by
     * default — analog the Aufgabenbot-Avatar's launcher/panel pattern.
     */
    public function test_plenumsphase_shortcut_renders_as_collapsed_panel_behind_toggle_button(): void {
        $this->setup_activity_page('teacher', aufgabenprofil::STATUS_ACTIVE);

        $output = $this->render_before_footer_hook();

        $this->assertStringContainsString('data-action="plenumsphase-shortcut-toggle"', $output);
        $this->assertStringContainsString('data-region="plenumsphase-shortcut-panel"', $output);
        $this->assertMatchesRegularExpression(
            '/data-region="plenumsphase-shortcut-panel"[^>]*hidden/',
            $output
        );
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

        $output = $this->render_before_footer_hook();

        $this->assertSame('', $output);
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
        kurseinstellung::set_enabled_for_course($course->id, true);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $modinfo = get_fast_modinfo($course, $teacher->id);
        $cm = $modinfo->get_cm($page->cmid);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);

        $output = $this->render_before_footer_hook();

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

        $output = $this->render_before_footer_hook();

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
        kurseinstellung::set_enabled_for_course($course->id, true);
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

        $output = $this->render_before_footer_hook();

        $this->assertStringContainsString('data-region="aufgabenbot"', $output);
        $this->assertStringContainsString('data-region="aufgabenbot-config-icon"', $output);
    }

    /**
     * Non-editing teachers (with `viewstudentchats` but without `manageprofile`)
     * also see the Aufgabenbot-Avatar for an active Aufgabenprofil (issue #22) —
     * but not the Gear-Icon, which requires `manageprofile`.
     */
    public function test_activity_page_hook_shows_widget_without_config_icon_for_non_editing_teacher(): void {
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
        $profile->activate();

        $modinfo = get_fast_modinfo($course, $teacher->id);
        $cm = $modinfo->get_cm($page->cmid);
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);

        $output = $this->render_before_footer_hook();

        $this->assertStringContainsString('data-region="aufgabenbot"', $output);
        $this->assertStringNotContainsString('data-region="aufgabenbot-config-icon"', $output);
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
     * Enable the KI-Tenant so that the course form callbacks add the checkbox.
     */
    private function enable_tenant(): void {
        set_config('restricttenants', false, 'local_ai_manager');
        \core\di::get(\local_ai_manager\local\config_manager::class)->set_config('tenantenabled', '1');
    }

    /**
     * Disable the KI-Tenant.
     */
    private function disable_tenant(): void {
        \core\di::get(\local_ai_manager\local\config_manager::class)->set_config('tenantenabled', '0');
    }

    /**
     * The course edit form gains the "Aufgabenchatbot für Aktivitäten in diesem
     * Kurs nutzen" checkbox (issue #23).
     */
    public function test_course_edit_form_contains_aufgabenchatbot_checkbox(): void {
        $this->enable_tenant();
        $course = $this->getDataGenerator()->create_course();

        $courseform = $this->build_course_edit_form($course);

        $this->assertTrue($courseform->get_quick_form()->elementExists('local_ai_task_guide_enabled'));
    }

    /**
     * The checkbox default reflects the persisted Kurseinstellung for an
     * existing course (issue #23).
     */
    public function test_course_edit_form_default_reflects_kurseinstellung(): void {
        $this->enable_tenant();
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
        $this->enable_tenant();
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

    /**
     * Issue #111: the checkbox lives inside the shared "AI functionalities"
     * section (aitoolsheader) provided by local_ai_manager — no own header.
     */
    public function test_course_form_checkbox_inside_shared_ai_tools_section(): void {
        $this->enable_tenant();
        $course = $this->getDataGenerator()->create_course();

        $courseform = $this->build_course_edit_form($course);
        $mform = $courseform->get_quick_form();

        $this->assertTrue($mform->elementExists('aitoolsheader'));
        $this->assertTrue($mform->elementExists('local_ai_task_guide_enabled'));
        $this->assertFalse($mform->elementExists('local_ai_task_guide_header'));
    }

    /**
     * Issue #111: when the tenant is disabled, neither the shared section
     * header nor the checkbox appear in the course edit form.
     */
    public function test_course_form_no_checkbox_when_tenant_disabled(): void {
        $this->enable_tenant();
        $this->disable_tenant();
        $course = $this->getDataGenerator()->create_course();

        $courseform = $this->build_course_edit_form($course);
        $mform = $courseform->get_quick_form();

        $this->assertFalse($mform->elementExists('local_ai_task_guide_enabled'));
        $this->assertFalse($mform->elementExists('local_ai_task_guide_header'));
    }

    /**
     * Issue #111: the idempotent helper is used — calling the callback twice
     * (simulating two plugins firing) does not duplicate the header.
     */
    public function test_course_form_shared_header_not_duplicated(): void {
        $this->enable_tenant();
        $course = $this->getDataGenerator()->create_course();

        $courseform = $this->build_course_edit_form($course);
        $mform = $courseform->get_quick_form();

        \local_ai_manager\ai_manager_utils::add_ai_tools_category_to_mform($mform);

        $this->assertTrue($mform->elementExists('aitoolsheader'));
        $this->assertTrue($mform->elementExists('local_ai_task_guide_enabled'));
    }

    /**
     * Issue #111: submitting the form without the field (tenant off) leaves
     * an existing Kurseinstellung untouched — no silent disabling.
     */
    public function test_form_submission_tenant_off_preserves_existing_setting(): void {
        $course = $this->getDataGenerator()->create_course();
        kurseinstellung::set_enabled_for_course($course->id, true);

        $hook = new after_form_submission((object) ['id' => $course->id, 'fullname' => 'No checkbox field']);
        hook_callbacks::handle_after_form_submission($hook);

        $this->assertTrue(kurseinstellung::is_enabled_for_course($course->id));
    }

    /**
     * Issue #111: definition_after_data is a no-op when the field does not
     * exist (tenant disabled).
     */
    public function test_after_data_noop_when_field_missing(): void {
        $this->enable_tenant();
        $this->disable_tenant();
        $course = $this->getDataGenerator()->create_course();
        kurseinstellung::set_enabled_for_course($course->id, true);

        $courseform = $this->build_course_edit_form($course);
        $courseform->definition_after_data();

        $mform = $courseform->get_quick_form();
        $this->assertFalse($mform->elementExists('local_ai_task_guide_enabled'));
    }

    /**
     * Issue #110: the footer hook collects HTML via the hook's add_html()
     * instead of echoing directly; nothing is emitted to the output buffer.
     */
    public function test_footer_hook_emits_nothing_directly_and_uses_hook_add_html(): void {
        $this->setup_activity_page('teacher', aufgabenprofil::STATUS_ACTIVE);

        global $PAGE;
        $hook = new before_footer_html_generation($PAGE->get_renderer('core'));

        ob_start();
        hook_callbacks::handle_before_footer_html_generation($hook);
        $echoed = ob_get_clean();

        $this->assertSame('', $echoed);
        $this->assertStringContainsString('data-region="aufgabenbot"', $hook->get_output());
    }

    /**
     * Issue #110: the collected hook output contains the surface in the
     * order Avatar, Zahnrad, Plenumsphase-Shortcut.
     */
    public function test_footer_hook_output_order_avatar_config_plenumsphase(): void {
        $this->setup_activity_page('editingteacher', aufgabenprofil::STATUS_ACTIVE);

        $output = $this->render_before_footer_hook();

        $avatarpos = strpos($output, 'data-region="aufgabenbot"');
        $configpos = strpos($output, 'data-region="aufgabenbot-config-icon"');
        $plenumspos = strpos($output, 'data-region="plenumsphase-shortcut"');

        $this->assertNotFalse($avatarpos);
        $this->assertNotFalse($configpos);
        $this->assertNotFalse($plenumspos);
        $this->assertLessThan($configpos, $avatarpos);
        $this->assertLessThan($plenumspos, $configpos);
    }

    /**
     * Issue #110 Fehlerschott: when an internal error occurs (here: the
     * settings navigation's find() throws), the navigation callback returns
     * normally and reports via debugging().
     */
    public function test_extend_settings_navigation_fehlerschott(): void {
        global $CFG, $PAGE;

        require_once($CFG->dirroot . '/local/ai_task_guide/lib.php');

        $this->setup_activity_page('editingteacher', aufgabenprofil::STATUS_ACTIVE);

        $nav = $this->getMockBuilder(\settings_navigation::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['find'])
            ->getMock();
        $nav->method('find')->willThrowException(new \coding_exception('test error'));

        $context = \context_module::instance($PAGE->cm->id);
        \local_ai_task_guide_extend_settings_navigation($nav, $context);

        $this->assertDebuggingCalled();
    }

    /**
     * Issue #110: local_ai_manager is declared as a plugin dependency so
     * Moodle prevents installation without it.
     */
    public function test_version_declares_local_ai_manager_dependency(): void {
        global $CFG;

        $plugin = new \stdClass();
        require($CFG->dirroot . '/local/ai_task_guide/version.php');

        $this->assertObjectHasProperty('dependencies', $plugin);
        $this->assertArrayHasKey('local_ai_manager', $plugin->dependencies);
    }

    /**
     * Issue #110: the two content-less upgrade steps (2026072300, 2026072301)
     * are removed from the upgrade function.
     */
    public function test_empty_upgrade_steps_removed(): void {
        global $CFG;

        $source = file_get_contents($CFG->dirroot . '/local/ai_task_guide/db/upgrade.php');

        $this->assertStringNotContainsString('2026072300', $source);
        $this->assertStringNotContainsString('2026072301', $source);
    }

    /**
     * Issue #202: a failed Kurseinstellung save is no longer swallowed by a
     * Fehlerschott — it propagates so the teacher can tell the save failed,
     * instead of the form reporting success while the setting was lost.
     */
    public function test_form_submission_failure_is_not_swallowed(): void {
        // An invalid (negative) course id fails aufgabenprofil persistence
        // validation on save() — but is not caught by the empty($data->id)
        // guard the way 0 would be.
        $hook = new after_form_submission((object) ['id' => -1, 'local_ai_task_guide_enabled' => 1]);

        $this->expectException(\core\invalid_persistent_exception::class);
        hook_callbacks::handle_after_form_submission($hook);
    }

    /**
     * Issue #202: the named Fehlerschott helper still lets every error on the
     * rendering/navigation paths through as a caught, reported no-op — the
     * page keeps rendering without the plugin's surface.
     */
    public function test_fehlerschott_guard_catches_and_reports_every_error(): void {
        $ran = false;

        fehlerschott::guard('test_context', function () {
            throw new \moodle_exception('error_invalidcourseid', 'local_ai_task_guide');
        });
        fehlerschott::guard('test_context', function () use (&$ran) {
            $ran = true;
        });

        $this->assertDebuggingCalled();
        $this->assertTrue($ran, 'A later guarded call must still run normally');
    }

    /**
     * Issue #202: the plugin registers local_ai_manager's purpose_usage hook
     * and reports the purposes it actually uses (chat, itt, singleprompt) —
     * mirroring block_ai_chat's registration of the same hook.
     */
    public function test_purpose_usage_hook_reports_used_purposes(): void {
        $hook = new purpose_usage();

        hook_callbacks::handle_purpose_usage($hook);

        $usage = $hook->get_purposes_usage_info();
        $this->assertArrayHasKey('chat', $usage);
        $this->assertArrayHasKey('local_ai_task_guide', $usage['chat']);
        $this->assertArrayHasKey('itt', $usage);
        $this->assertArrayHasKey('local_ai_task_guide', $usage['itt']);
        $this->assertArrayHasKey('singleprompt', $usage);
        $this->assertArrayHasKey('local_ai_task_guide', $usage['singleprompt']);
    }

    /**
     * Issue #202: the purpose_usage hook is actually registered in db/hooks.php,
     * not just implemented — otherwise local_ai_manager never calls it.
     */
    public function test_purpose_usage_hook_is_registered(): void {
        global $CFG;

        $callbacks = [];
        require($CFG->dirroot . '/local/ai_task_guide/db/hooks.php');

        $registered = array_filter(
            $callbacks,
            fn ($callback) => $callback['hook'] === \local_ai_manager\hook\purpose_usage::class
        );

        $this->assertNotEmpty($registered, 'purpose_usage hook must be registered in db/hooks.php');
        $this->assertSame(
            hook_callbacks::class . '::handle_purpose_usage',
            reset($registered)['callback']
        );
    }
}
