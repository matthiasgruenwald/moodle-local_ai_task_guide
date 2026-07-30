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

use context_module;
use core_course\hook\after_form_definition;
use core_course\hook\after_form_definition_after_data;
use core_course\hook\after_form_submission;
use local_ai_manager\ai_manager_utils;
use local_ai_task_guide\aufgabenbot;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\kurseinstellung;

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
     * Fehlerschott: every error is caught, reported via debugging() and the
     * page renders normally without the Aufgabenbot surface (issue #110).
     *
     * @param \core\hook\output\before_footer_html_generation $hook the hook object
     */
    public static function handle_before_footer_html_generation(\core\hook\output\before_footer_html_generation $hook): void {
        try {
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
            $renderer = $PAGE->get_renderer('local_ai_task_guide');
            $html = '';

            if (aufgabenbot::is_visible_for($cm, (int) $USER->id) && aufgabenbot::can_use($context)) {
                $profile = aufgabenprofil::get_for_cmid($cm->id);
                $html .= $renderer->render_aufgabenbot((int) $cm->id, $profile);
                $PAGE->requires->js_call_amd('local_ai_task_guide/aufgabenbot', 'init');
            }

            if (has_capability('local/ai_task_guide:manageprofile', $context)) {
                $html .= $renderer->render_aufgabenbot_config_icon((int) $cm->id);
            }

            if (has_capability('local/ai_task_guide:manageplenumsphase', $context)) {
                $profile = aufgabenprofil::get_for_cmid($cm->id);
                if ($profile !== null && $profile->is_active()) {
                    $html .= $renderer->render_plenumsphase_shortcut((int) $cm->id, $profile, $PAGE->url);
                    $PAGE->requires->js_call_amd('local_ai_task_guide/plenumsphase_shortcut', 'init');
                }
            }

            $hook->add_html($html);
        } catch (\Throwable $e) {
            debugging('local_ai_task_guide before_footer: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Form field name of the Kurseinstellung checkbox in the course edit form (issue #23).
     */
    private const COURSE_SETTING_FIELD = 'local_ai_task_guide_enabled';

    /**
     * Add the "Aufgabenchatbot für Aktivitäten in diesem Kurs nutzen" checkbox
     * to the course edit form inside the shared "AI functionalities" section.
     *
     * The checkbox only appears when the KI-Tenant is enabled — same gate as
     * block_ai_chat (issue #111).
     *
     * @param after_form_definition $hook The hook object.
     */
    public static function handle_after_form_definition(after_form_definition $hook): void {
        try {
            $configmanager = \core\di::get(\local_ai_manager\local\config_manager::class);
            if (!$configmanager->is_tenant_enabled()) {
                return;
            }

            $mform = $hook->mform;
            ai_manager_utils::add_ai_tools_category_to_mform($mform);
            $mform->addElement(
                'advcheckbox',
                self::COURSE_SETTING_FIELD,
                get_string('coursesetting_enabled', 'local_ai_task_guide')
            );
            $mform->addHelpButton(self::COURSE_SETTING_FIELD, 'coursesetting_enabled', 'local_ai_task_guide');
            $mform->setDefault(self::COURSE_SETTING_FIELD, 0);
        } catch (\Throwable $e) {
            debugging('local_ai_task_guide after_form_definition: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Populate the Kurseinstellung checkbox with the course's current setting.
     *
     * @param after_form_definition_after_data $hook The hook object.
     */
    public static function handle_after_form_definition_after_data(after_form_definition_after_data $hook): void {
        try {
            if (!$hook->mform->elementExists(self::COURSE_SETTING_FIELD)) {
                return;
            }

            $courseid = (int) ($hook->formwrapper->get_course()->id ?? 0);
            if ($courseid <= 0) {
                return;
            }

            $enabled = kurseinstellung::is_enabled_for_course($courseid) ? 1 : 0;
            $hook->mform->setDefault(self::COURSE_SETTING_FIELD, $enabled);
        } catch (\Throwable $e) {
            debugging('local_ai_task_guide after_form_definition_after_data: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Persist the Kurseinstellung checkbox value when the course edit form is saved.
     *
     * @param after_form_submission $hook The hook object.
     */
    public static function handle_after_form_submission(after_form_submission $hook): void {
        try {
            $data = $hook->get_data();
            if (empty($data->id) || !property_exists($data, self::COURSE_SETTING_FIELD)) {
                return;
            }

            kurseinstellung::set_enabled_for_course((int) $data->id, !empty($data->{self::COURSE_SETTING_FIELD}));
        } catch (\Throwable $e) {
            debugging('local_ai_task_guide after_form_submission: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
