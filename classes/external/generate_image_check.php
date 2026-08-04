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
 * External function: generate a Bildverständnis-Check for an activity (Issue #11, V1.x).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\external;

use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_ai_task_guide\image_check;
use local_ai_task_guide\local\activity_context_extractor;
use moodle_exception;

/**
 * generate_image_check: triggers an AI diagnosis of how the AI interprets
 * the activity's embedded images relative to the task description.
 *
 * Thin adapter over the Bildverständnis-Check module (Issue #154): validates
 * the request, calls the AI Manager and delegates prompt assembly, response
 * parsing, hashing and persistence to {@see image_check}. Uses the `itt`
 * purpose when at least one readable image exists (sends the first image),
 * otherwise falls back to `singleprompt` with text only.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_image_check extends external_api {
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
     * Generate and store a Bildverständnis-Check for an activity.
     *
     * @param int $cmid The course module id.
     * @return array The stored check in external structure shape.
     */
    public static function execute(int $cmid): array {
        global $USER, $DB;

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

        $activitycontext = activity_context_extractor::extract($cm);

        $texthash = image_check::compute_texthash($activitycontext);
        $imghashes = image_check::compute_imghashes($activitycontext);
        $contexthash = image_check::compute_contexthash($texthash, $imghashes);

        $result = self::request_diagnosis($activitycontext, $context->id);

        if ($result->get_code() !== 200) {
            throw new moodle_exception(
                'imagecheck_error_generic',
                'local_ai_task_guide',
                '',
                null,
                $result->get_errormessage()
            );
        }

        [$diagnosis, $suggestions] = image_check::parse_response($result->get_content());

        $check = image_check::store_for_cmid(
            $cmid,
            (int) $USER->id,
            $texthash,
            $imghashes,
            $contexthash,
            $diagnosis,
            json_encode($suggestions)
        );

        return self::check_to_external($check, $context);
    }

    /**
     * Describes the return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'The image check record id'),
            'cmid' => new external_value(PARAM_INT, 'The course module id'),
            'diagnosis' => new external_value(PARAM_RAW, 'The AI diagnosis text'),
            'suggestions' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'One prompt-improvement suggestion')
            ),
            'status' => new external_value(PARAM_ALPHA, 'current, stale or revalidated'),
            'timecreated' => new external_value(PARAM_INT, 'Unix timestamp of creation'),
        ]);
    }

    /**
     * Send the diagnosis request through local_ai_manager.
     *
     * @param \local_ai_task_guide\local\activity_context $activitycontext The extracted context.
     * @param int $contextid The Moodle context id.
     * @return \local_ai_manager\local\prompt_response
     */
    private static function request_diagnosis(
        \local_ai_task_guide\local\activity_context $activitycontext,
        int $contextid
    ): \local_ai_manager\local\prompt_response {
        $prompt = image_check::build_diagnosis_prompt($activitycontext);
        $readableimages = $activitycontext->readable_images();

        if (!empty($readableimages)) {
            $firstimage = reset($readableimages);
            $aimanager = new \local_ai_manager\manager('itt');
            return $aimanager->perform_request($prompt, 'local_ai_task_guide', $contextid, [
                'image' => $firstimage->datauri,
            ]);
        }

        $aimanager = new \local_ai_manager\manager('singleprompt');
        return $aimanager->perform_request($prompt, 'local_ai_task_guide', $contextid);
    }

    /**
     * Convert an image_check persistent to the external return shape.
     *
     * The diagnosis is exported display-formatted through
     * {@see image_check::format_diagnosis_for_display()} (same path as the bot
     * messages, Issue #136) — the image_check_result template renders it
     * unescaped, so raw Markdown markers never reach the teacher.
     *
     * @param image_check $check The stored check.
     * @param \context_module $context The activity context driving the display formatting.
     * @return array
     */
    private static function check_to_external(image_check $check, \context_module $context): array {
        $suggestions = json_decode((string) $check->get('suggestions'), true) ?? [];

        return [
            'id' => (int) $check->get('id'),
            'cmid' => (int) $check->get('cmid'),
            'diagnosis' => image_check::format_diagnosis_for_display((string) $check->get('diagnosis'), $context),
            'suggestions' => array_values($suggestions),
            'status' => (string) $check->get('status'),
            'timecreated' => (int) $check->get('timecreated'),
        ];
    }
}
