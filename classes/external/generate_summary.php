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

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_ai_task_guide\local\cm_resolver;
use local_ai_task_guide\local\zusammenfassung_erzeugen;
use local_ai_task_guide\summary;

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

        [$cm, $context] = cm_resolver::resolve($cmid);

        require_capability('local/ai_task_guide:generatesummary', $context);

        $summary = zusammenfassung_erzeugen::execute($cmid, $cm->name, $context, $summaryfocusoverride);

        return self::summary_to_external($summary);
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
