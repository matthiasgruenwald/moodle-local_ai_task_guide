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
 * External function: manually (re-)generate the Unterrichts-Zusammenfassung of an activity.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\external;

use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\local\schuelerchat_overview;
use local_ai_task_guide\local\summary_builder;
use local_ai_task_guide\summary;
use moodle_exception;

/**
 * generate_summary: handles a manual Unterrichts-Zusammenfassung (re-)generation request.
 *
 * Mirrors the gating structure of {@see \local_ai_task_guide\external\send_message}
 * (capability check, context validation, delegation to local_ai_manager, isolated
 * AI request method) but is teacher-facing, single-shot and explicitly
 * manually-triggered — "kein Auto-Refresh" (Issue #6 / PRD story 44: "I want to
 * update the Zusammenfassung manually, so that I control when AI costs occur").
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_summary extends external_api {
    /**
     * Describes the input parameters.
     *
     * @return external_function_parameters the parameters that the function accepts
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'The course module id of the activity'),
            'summaryfocusoverride' => new external_value(
                PARAM_RAW,
                'One-time Zusammenfassungs-Schwerpunkt override for this run (Issue #63). Empty ' .
                    'string means explicitly none; null falls back to the profile default.',
                VALUE_DEFAULT,
                null,
                NULL_ALLOWED
            ),
        ]);
    }

    /**
     * (Re-)generate and store the Unterrichts-Zusammenfassung for an activity.
     *
     * Enforces, in order: parameter validation, Moodle context validation, the
     * `local/ai_task_guide:generatesummary` capability, and a "nothing to
     * summarize yet" guard — the latter exists specifically to avoid spending
     * AI cost on an empty summary (Acceptance criterion: "Zusammenfassung ist
     * direkt zugaenglich" presupposes there is something worth summarizing).
     *
     * @param int $cmid The course module id of the activity.
     * @param string|null $summaryfocusoverride One-time Schwerpunkt override (Issue #63);
     *                                           null falls back to the profile default, an
     *                                           empty string means explicitly none.
     * @return array The stored Zusammenfassung in external structure shape.
     */
    public static function execute(int $cmid, ?string $summaryfocusoverride = null): array {
        global $USER;

        ['cmid' => $cmid, 'summaryfocusoverride' => $summaryfocusoverride] = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'summaryfocusoverride' => $summaryfocusoverride]
        );

        $cm = self::get_course_module($cmid);
        $context = context_module::instance($cm->id);
        self::validate_context($context);

        require_capability('local/ai_task_guide:generatesummary', $context);

        $groups = schuelerchat_overview::for_cmid($cmid);
        if (empty($groups)) {
            throw new moodle_exception('dashboard_summary_error_nochats', 'local_ai_task_guide');
        }

        $summaryfocus = self::resolve_effective_summaryfocus($cmid, $summaryfocusoverride);
        $result = self::request_summary($cm->name, $groups, $context->id, $summaryfocus);

        if ($result->get_code() !== 200) {
            throw new moodle_exception(
                'dashboard_summary_error_generic',
                'local_ai_task_guide',
                '',
                null,
                $result->get_errormessage()
            );
        }

        $summary = summary::store_for_cmid($cmid, $result->get_content(), $summaryfocus);

        return self::summary_to_external($summary);
    }

    /**
     * Resolve the course module for a cmid.
     *
     * @param int $cmid The course module id.
     * @return \cm_info The course module info object.
     */
    private static function get_course_module(int $cmid): \cm_info {
        global $DB;

        $cmrecord = $DB->get_record('course_modules', ['id' => $cmid], 'id, course', MUST_EXIST);
        $modinfo = get_fast_modinfo($cmrecord->course);

        return $modinfo->get_cm($cmid);
    }

    /**
     * Send the Zusammenfassung generation request through the `singleprompt` purpose.
     *
     * A single-shot, non-conversational generation — unlike the Aufgabenbot's
     * ongoing chat ({@see send_message}), there is no history to maintain and
     * `singleprompt` is local_ai_manager's canonical purpose for exactly this
     * shape (see local_ai_manager devdocs "Using the local_ai_manager as AI
     * backend plugin").
     *
     * @param string $activitytitle The activity's display title.
     * @param \stdClass[] $groups Schuelerchat groups, see {@see schuelerchat_overview::for_cmid()}.
     * @param int $contextid The Moodle context id of the activity.
     * @param string $summaryfocus Zusammenfassungs-Schwerpunkt to weight the prompt with, or empty.
     * @return \local_ai_manager\local\prompt_response The AI manager's response.
     */
    private static function request_summary(
        string $activitytitle,
        array $groups,
        int $contextid,
        string $summaryfocus
    ): \local_ai_manager\local\prompt_response {
        $prompt = summary_builder::build_prompt($activitytitle, $groups, $summaryfocus);

        $aimanager = new \local_ai_manager\manager('singleprompt');

        return $aimanager->perform_request($prompt, 'local_ai_task_guide', $contextid);
    }

    /**
     * Resolve the Zusammenfassungs-Schwerpunkt default persisted on the activity's
     * Aufgabenprofil, if any.
     *
     * This Slice deliberately reads only the persisted profile default — no UI
     * element on this external function allows a per-run override (that follows
     * in Issue #63).
     *
     * @param int $cmid The course module id of the activity.
     * @return string The Schwerpunkt text, or an empty string if none is configured.
     */
    private static function resolve_summaryfocus(int $cmid): string {
        $profile = aufgabenprofil::get_for_cmid($cmid);

        return $profile !== null ? (string) $profile->get('summaryfocus') : '';
    }

    /**
     * Resolve the Zusammenfassungs-Schwerpunkt actually used for this generation run.
     *
     * A one-time override (Issue #63) always wins over the persisted profile
     * default, WYSIWYG — an explicitly empty override means "no Schwerpunkt for
     * this run", not a silent fallback to the default. Only a genuinely absent
     * override (null) falls back to {@see resolve_summaryfocus()}. The persisted
     * profile default itself is never modified by this resolution.
     *
     * @param int $cmid The course module id of the activity.
     * @param string|null $override The submitted override, or null if none was given.
     * @return string The Schwerpunkt text to use for this generation.
     */
    private static function resolve_effective_summaryfocus(int $cmid, ?string $override): string {
        return $override ?? self::resolve_summaryfocus($cmid);
    }

    /**
     * Convert a summary persistent into the external function return shape.
     *
     * @param summary $summary The Zusammenfassung to convert.
     * @return array The external structure representation.
     */
    private static function summary_to_external(summary $summary): array {
        return [
            'cmid' => (int) $summary->get('cmid'),
            'content' => $summary->get('content'),
            'creatorname' => fullname(\core_user::get_user((int) $summary->get('usermodified'))),
            'timemodified' => (int) $summary->get('timemodified'),
        ];
    }

    /**
     * Describes the return structure.
     *
     * @return external_single_structure the structure describing the stored Zusammenfassung
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the activity'),
            'content' => new external_value(PARAM_RAW, 'The generated Zusammenfassung text'),
            'creatorname' => new external_value(PARAM_TEXT, "The creator's display name"),
            'timemodified' => new external_value(PARAM_INT, 'Unix timestamp of the latest generation'),
        ]);
    }
}
