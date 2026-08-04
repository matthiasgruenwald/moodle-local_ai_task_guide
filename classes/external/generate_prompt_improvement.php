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
 * External function: generate an AI improvement suggestion for the Aufgabenprompt.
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
use local_ai_task_guide\local\activity_context_extractor;
use local_ai_task_guide\local\prompt_builder;
use moodle_exception;

/**
 * generate_prompt_improvement: triggers the „Prüfen & verbessern" generation
 * (Issue #155, spec #148 candidate 4).
 *
 * Thin adapter over the existing prompt-builder entry point: validates the
 * request, enforces the manageprofile capability and the non-empty
 * Aufgabenprompt guard, builds the improvement prompt, calls the AI Manager's
 * `singleprompt` purpose and sanitizes the suggestion behind the seam so the
 * teacher comparison view (and an accepted prompt) stays plain text. The
 * explicit accept remains with the sesskey-guarded page script; a mere page
 * view no longer triggers AI cost.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_prompt_improvement extends external_api {
    /**
     * Describes the input parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'The course module id of the activity'),
        ]);
    }

    /**
     * Generate an AI improvement suggestion for the activity's Aufgabenprompt.
     *
     * @param int $cmid The course module id.
     * @return array Original and sanitized improvement suggestion in external structure shape.
     */
    public static function execute(int $cmid): array {
        global $DB;

        ['cmid' => $cmid] = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid]
        );

        $cmrecord = $DB->get_record('course_modules', ['id' => $cmid], 'id, course', MUST_EXIST);
        $modinfo = get_fast_modinfo($cmrecord->course);
        $cm = $modinfo->get_cm($cmid);
        $context = context_module::instance($cm->id);
        self::validate_context($context);

        require_capability('local/ai_task_guide:manageprofile', $context);

        $profile = aufgabenprofil::get_for_cmid($cmid);
        $currentprompt = $profile !== null ? (string) $profile->get('prompt') : '';
        if (trim($currentprompt) === '') {
            throw new moodle_exception('improve_prompt_error_noprompt', 'local_ai_task_guide');
        }

        $result = self::request_improvement($cm, $context->id, $currentprompt);

        if ($result->get_code() !== 200) {
            throw new moodle_exception(
                'improve_prompt_error_generic',
                'local_ai_task_guide',
                '',
                null,
                $result->get_errormessage()
            );
        }

        return [
            'originalprompt' => $currentprompt,
            'improvedprompt' => prompt_builder::sanitize_improvement_response($result->get_content()),
        ];
    }

    /**
     * Send the improvement generation request through the `singleprompt` purpose.
     *
     * A single-shot, non-conversational generation — the canonical
     * local_ai_manager purpose for this shape, mirroring
     * {@see \local_ai_task_guide\external\generate_summary::execute()}.
     *
     * @param \cm_info $cm The course module info object.
     * @param int $contextid The Moodle context id of the activity.
     * @param string $currentprompt The current Aufgabenprompt to improve.
     * @return \local_ai_manager\local\prompt_response The AI manager's response.
     */
    private static function request_improvement(
        \cm_info $cm,
        int $contextid,
        string $currentprompt
    ): \local_ai_manager\local\prompt_response {
        $activitycontext = activity_context_extractor::extract($cm);
        $prompt = prompt_builder::build_improvement_prompt($activitycontext, $currentprompt);

        $aimanager = new \local_ai_manager\manager('singleprompt');

        return $aimanager->perform_request($prompt, 'local_ai_task_guide', $contextid);
    }

    /**
     * Describes the return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'originalprompt' => new external_value(PARAM_RAW, 'The current Aufgabenprompt of the profile'),
            'improvedprompt' => new external_value(PARAM_RAW, 'The sanitized AI improvement suggestion'),
        ]);
    }
}
