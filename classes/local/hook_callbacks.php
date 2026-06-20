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
 * Hook listener callbacks: inject the Aufgabenbot on activity pages.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use cm_info;
use context_module;
use core_course\hook\after_form_definition;
use core_course\hook\after_form_definition_after_data;
use core_course\hook\after_form_submission;
use local_ai_task_guide\aufgabenbot;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\kurseinstellung;

defined('MOODLE_INTERNAL') || die();

/**
 * hook_callbacks: decides per-request whether the Aufgabenbot is shown and renders it.
 *
 * Mirrors block_ai_chat\local\hook_callbacks::handle_before_footer_html_generation
 * (same hook, same injection point) but the decision is narrowly scoped to real
 * Moodle activity pages with an active Aufgabenprofil — see PRD: "The Aufgabenbot
 * appears only on real activity pages with an active Aufgabenprofil."
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {

    /**
     * Inject the Aufgabenbot widget into the footer of activity pages with an active Aufgabenprofil.
     *
     * Both gates from aufgabenbot::is_visible_for() apply: an active profile is
     * required AND the activity must be visible/available to the current user
     * (Acceptance criterion: "Bot erscheint nur bei aktivem Profil; verschwindet
     * bei draft, bei nicht sichtbarer/verfuegbarer Aktivitaet").
     *
     * @param \core\hook\output\before_footer_html_generation $hook the hook object
     */
    public static function handle_before_footer_html_generation(\core\hook\output\before_footer_html_generation $hook): void {
        global $PAGE, $USER;

        if (isguestuser() || !isloggedin()) {
            return;
        }

        $cm = $PAGE->cm;
        if ($cm === null) {
            return;
        }

        if (!kurseinstellung::is_enabled_for_course((int) $cm->course)) {
            return;
        }

        $context = context_module::instance($cm->id);

        self::inject_config_icon($cm, $context);
        self::inject_plenumsphase_control($cm, $context);

        if (!aufgabenbot::is_visible_for($cm, (int) $USER->id)) {
            return;
        }

        // Issue #22: teachers with manageprofile/viewstudentchats see the same
        // Aufgabenbot-Avatar as students, so they can test the bot in their own role.
        if (!aufgabenbot::can_use($context)) {
            return;
        }

        $profile = aufgabenprofil::get_for_cmid($cm->id);
        if ($profile === null) {
            // Defensive: aufgabenbot::is_visible_for() already checked this, but
            // never trust a re-fetch to be guaranteed non-null under concurrent edits.
            return;
        }

        $renderer = $PAGE->get_renderer('local_ai_task_guide');
        echo $renderer->render_aufgabenbot((int) $cm->id, $profile);
        $PAGE->requires->js_call_amd('local_ai_task_guide/aufgabenbot', 'init');
    }

    /**
     * Inject the Gear-Icon entry point to the Aufgabenprofil-Editor.
     *
     * Shown next to the Aufgabenbot-Avatar for teachers with `manageprofile`,
     * even before an Aufgabenprofil exists for the activity (issue #22) —
     * unlike the Avatar itself, which requires an active profile.
     *
     * @param cm_info $cm The course module the current page belongs to.
     * @param context_module $context The course module's context.
     */
    private static function inject_config_icon(cm_info $cm, context_module $context): void {
        global $PAGE;

        if (!has_capability('local/ai_task_guide:manageprofile', $context)) {
            return;
        }

        $renderer = $PAGE->get_renderer('local_ai_task_guide');
        echo $renderer->render_aufgabenbot_config_icon((int) $cm->id);
    }

    /**
     * Inject the Plenumsphase lock/unlock control directly on the activity page.
     *
     * This is the "Lehrer-Shortcut direkt an der Aktivitaet" entry point from
     * issue #7 — teachers with `manageplenumsphase` needn't open the
     * Lehreransicht just to start/end a Plenumsphase. Requires an active
     * Aufgabenprofil to exist: at `draft`, the Aufgabenbot is unreachable for
     * students anyway, so a Plenumsphase control would be irrelevant/confusing
     * (issue #25 acceptance criterion: "Bei draft-Profil erscheint die Control
     * NICHT mehr auf der Aktivitaetsseite").
     *
     * Rendered as a floating button that reveals the control in a collapsible
     * panel (issue #46 HITL finding): shown permanently, the control covered
     * the Aufgabenbot chat panel underneath it; hidden behind a button
     * (analog the Aufgabenbot-Avatar's launcher/panel pattern), the teacher
     * opens it only when needed.
     *
     * @param cm_info $cm The course module the current page belongs to.
     * @param context_module $context The course module's context.
     */
    private static function inject_plenumsphase_control(cm_info $cm, context_module $context): void {
        global $PAGE;

        if (!has_capability('local/ai_task_guide:manageplenumsphase', $context)) {
            return;
        }

        $profile = aufgabenprofil::get_for_cmid($cm->id);
        if ($profile === null || !$profile->is_active()) {
            return;
        }

        $returnurl = $PAGE->url;
        $renderer = $PAGE->get_renderer('local_ai_task_guide');
        echo $renderer->render_plenumsphase_shortcut((int) $cm->id, $profile, $returnurl);
        $PAGE->requires->js_call_amd('local_ai_task_guide/plenumsphase_shortcut', 'init');
    }

    /**
     * Form field name of the Kurseinstellung checkbox in the course edit form (issue #23).
     */
    private const COURSE_SETTING_FIELD = 'local_ai_task_guide_enabled';

    /**
     * Add the "Aufgabenchatbot für Aktivitäten in diesem Kurs nutzen" checkbox
     * to the course edit form.
     *
     * @param after_form_definition $hook The hook object.
     */
    public static function handle_after_form_definition(after_form_definition $hook): void {
        $mform = $hook->mform;

        $mform->addElement('header', 'local_ai_task_guide_header', get_string('coursesetting_header', 'local_ai_task_guide'));
        $mform->addElement(
            'advcheckbox',
            self::COURSE_SETTING_FIELD,
            get_string('coursesetting_enabled', 'local_ai_task_guide')
        );
        $mform->addHelpButton(self::COURSE_SETTING_FIELD, 'coursesetting_enabled', 'local_ai_task_guide');
        $mform->setDefault(self::COURSE_SETTING_FIELD, 0);
    }

    /**
     * Populate the Kurseinstellung checkbox with the course's current setting.
     *
     * @param after_form_definition_after_data $hook The hook object.
     */
    public static function handle_after_form_definition_after_data(after_form_definition_after_data $hook): void {
        $courseid = (int) ($hook->formwrapper->get_course()->id ?? 0);
        if ($courseid <= 0) {
            return;
        }

        $enabled = kurseinstellung::is_enabled_for_course($courseid) ? 1 : 0;
        $hook->mform->setDefault(self::COURSE_SETTING_FIELD, $enabled);
    }

    /**
     * Persist the Kurseinstellung checkbox value when the course edit form is saved.
     *
     * @param after_form_submission $hook The hook object.
     */
    public static function handle_after_form_submission(after_form_submission $hook): void {
        $data = $hook->get_data();
        if (empty($data->id) || !property_exists($data, self::COURSE_SETTING_FIELD)) {
            // This hook fires for every course create/update (e.g. generators,
            // restore, other plugins' forms), not just our course edit form.
            // Only act when our advcheckbox field was actually submitted.
            return;
        }

        kurseinstellung::set_enabled_for_course((int) $data->id, !empty($data->{self::COURSE_SETTING_FIELD}));
    }
}
