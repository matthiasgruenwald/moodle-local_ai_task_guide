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

use core_course\hook\after_form_definition;
use core_course\hook\after_form_definition_after_data;
use core_course\hook\after_form_submission;
use local_ai_manager\ai_manager_utils;
use local_ai_manager\hook\purpose_usage;
use local_ai_task_guide\kurseinstellung;

/**
 * hook_callbacks: decides per-request whether the Aufgabenbot is shown and renders it.
 *
 * Mirrors block_ai_chat\local\hook_callbacks::handle_before_footer_html_generation
 * (same hook, same injection point) but the decision is narrowly scoped to real
 * Moodle activity pages with an active Aufgabenprofil — see PRD: "The Aufgabenbot
 * appears only on real activity pages with an active Aufgabenprofil."
 *
 * The rendering/navigation callbacks run behind the named {@see fehlerschott}
 * helper (Issue #202); the Kurseinstellung write path is deliberately excluded
 * from it so a failed save surfaces instead of disappearing. Also registers
 * local_ai_manager's purpose_usage hook (Issue #202), mirroring block_ai_chat's
 * registration of the same hook.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Inject the Aufgabenbot widget into the footer of activity pages with an active Aufgabenprofil.
     *
     * The single aufgabenbot::gate() decision (issue #149) applies via the
     * Seitenentscheid: the capability, an active profile AND the activity being
     * visible/available to the current user (Acceptance criterion: "Bot erscheint
     * nur bei aktivem Profil; verschwindet bei draft, bei nicht
     * sichtbarer/verfuegbarer Aktivitaet").
     *
     * Fehlerschott: every error is caught, reported via debugging() and the
     * page renders normally without the Aufgabenbot surface (issue #110).
     *
     * @param \core\hook\output\before_footer_html_generation $hook the hook object
     */
    public static function handle_before_footer_html_generation(\core\hook\output\before_footer_html_generation $hook): void {
        fehlerschott::guard('before_footer', function () use ($hook) {
            global $PAGE, $USER;

            if (isguestuser() || !isloggedin()) {
                return;
            }

            $cm = $PAGE->cm;
            if ($cm === null) {
                return;
            }

            $entscheid = seitenentscheid::for_page($cm, (int) $USER->id);

            $renderer = $PAGE->get_renderer('local_ai_task_guide');
            $html = '';

            if ($entscheid->showaufgabenbot) {
                $html .= $renderer->render_aufgabenbot((int) $cm->id, $entscheid->profile);
                $PAGE->requires->js_call_amd('local_ai_task_guide/reactive_init', 'init', [(int) $cm->id]);
            }

            if ($entscheid->showconfigicon) {
                $html .= $renderer->render_aufgabenbot_config_icon((int) $cm->id);
            }

            if ($entscheid->showplenumsphase) {
                $html .= $renderer->render_plenumsphase_shortcut((int) $cm->id, $entscheid->profile, $PAGE->url);
                $PAGE->requires->js_call_amd('local_ai_task_guide/plenumsphase_shortcut', 'init');
            }

            $hook->add_html($html);
        });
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
        fehlerschott::guard('after_form_definition', function () use ($hook) {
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
        });
    }

    /**
     * Populate the Kurseinstellung checkbox with the course's current setting.
     *
     * @param after_form_definition_after_data $hook The hook object.
     */
    public static function handle_after_form_definition_after_data(after_form_definition_after_data $hook): void {
        fehlerschott::guard('after_form_definition_after_data', function () use ($hook) {
            if (!$hook->mform->elementExists(self::COURSE_SETTING_FIELD)) {
                return;
            }

            $courseid = (int) ($hook->formwrapper->get_course()->id ?? 0);
            if ($courseid <= 0) {
                return;
            }

            $enabled = kurseinstellung::is_enabled_for_course($courseid) ? 1 : 0;
            $hook->mform->setDefault(self::COURSE_SETTING_FIELD, $enabled);
        });
    }

    /**
     * Persist the Kurseinstellung checkbox value when the course edit form is saved.
     *
     * Deliberately outside the Fehlerschott (issue #202): a failed write must not
     * disappear behind a silently successful form submission — a teacher who ticks
     * the checkbox and has the save fail must be able to tell. A failure here
     * propagates and surfaces as a visible error.
     *
     * @param after_form_submission $hook The hook object.
     */
    public static function handle_after_form_submission(after_form_submission $hook): void {
        $data = $hook->get_data();
        if (empty($data->id) || !property_exists($data, self::COURSE_SETTING_FIELD)) {
            return;
        }

        kurseinstellung::set_enabled_for_course((int) $data->id, !empty($data->{self::COURSE_SETTING_FIELD}));
    }

    /**
     * Report the purposes this plugin uses to the KI-Manager's purpose usage overview
     * (Issue #202) — mirrors block_ai_chat's registration of the same hook.
     *
     * @param purpose_usage $hook The purpose_usage hook object.
     */
    public static function handle_purpose_usage(purpose_usage $hook): void {
        $hook->set_component_displayname('local_ai_task_guide', get_string('pluginname', 'local_ai_task_guide'));
        $hook->add_purpose_usage_description(
            'chat',
            'local_ai_task_guide',
            get_string('purposeplacedescription_aufgabenchat', 'local_ai_task_guide')
        );
        $hook->add_purpose_usage_description(
            'itt',
            'local_ai_task_guide',
            get_string('purposeplacedescription_bildcheck', 'local_ai_task_guide')
        );
        $hook->add_purpose_usage_description(
            'singleprompt',
            'local_ai_task_guide',
            get_string('purposeplacedescription_singleprompt', 'local_ai_task_guide')
        );
    }
}
