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
 * Uses the `itt` purpose when at least one readable image exists (sends the
 * first image), otherwise falls back to `singleprompt` with text only.
 * Stores the result with context hashes so stale checks can be detected.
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

        $texthash = sha1($activitycontext->get_description());
        $imghashlist = array_map(
            static fn($img) => sha1($img->get_datauri()),
            array_filter($activitycontext->get_images(), static fn($img) => $img->is_readable())
        );
        $imghashes = json_encode(array_values($imghashlist));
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

        [$diagnosis, $suggestions] = self::parse_response($result->get_content());

        $check = image_check::store_for_cmid(
            $cmid,
            (int) $USER->id,
            $texthash,
            $imghashes,
            $contexthash,
            $diagnosis,
            json_encode($suggestions)
        );

        return self::check_to_external($check);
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
        $prompt = self::build_diagnosis_prompt($activitycontext);
        $readableimages = array_filter(
            $activitycontext->get_images(),
            static fn($img) => $img->is_readable()
        );

        if (!empty($readableimages)) {
            $firstimage = reset($readableimages);
            $aimanager = new \local_ai_manager\manager('itt');
            return $aimanager->perform_request($prompt, 'local_ai_task_guide', $contextid, [
                'image' => $firstimage->get_datauri(),
            ]);
        }

        $aimanager = new \local_ai_manager\manager('singleprompt');
        return $aimanager->perform_request($prompt, 'local_ai_task_guide', $contextid);
    }

    /**
     * Build the diagnosis prompt sent to the AI.
     *
     * @param \local_ai_task_guide\local\activity_context $activitycontext The extracted context.
     * @return string
     */
    private static function build_diagnosis_prompt(
        \local_ai_task_guide\local\activity_context $activitycontext
    ): string {
        $description = $activitycontext->get_description();
        $imagecount = count(array_filter(
            $activitycontext->get_images(),
            static fn($img) => $img->is_readable()
        ));

        $prompt = "Du bist ein didaktischer Assistent für Moodle-Aktivitäten.\n\n";
        $prompt .= "Aufgabenbeschreibung der Aktivität:\n\"\"\"\n" . trim($description) . "\n\"\"\"\n\n";

        if ($imagecount > 0) {
            $prompt .= "Die Aktivität enthält {$imagecount} eingebettete(s) Bild(er). ";
            $prompt .= "Das erste Bild ist dieser Anfrage beigefügt.\n\n";
            $prompt .= "Beschreibe, wie du das Bild im Verhältnis zur Aufgabenstellung interpretierst. ";
        } else {
            $prompt .= "Die Aktivität enthält keine eingebetteten Bilder.\n\n";
            $prompt .= "Beschreibe, wie du die Aufgabenstellung interpretierst. ";
        }

        $prompt .= "Mache konkrete Vorschläge, welche Ergänzungen im Aufgabenprompt des Aufgabenbots ";
        $prompt .= "helfen würden, damit der Bot die Aufgabe besser versteht und Schüler:innen gezielter helfen kann.\n\n";
        $prompt .= "Format deiner Antwort:\n";
        $prompt .= "1. DIAGNOSE: Ein Absatz mit deiner Interpretation.\n";
        $prompt .= "2. VORSCHLAEGE: Eine nummerierte Liste konkreter Promptergänzungen ";
        $prompt .= "(jede auf einer eigenen Zeile, beginnend mit '1. ', '2. ' usw.).";

        return $prompt;
    }

    /**
     * Parse the AI response into diagnosis text and suggestion strings.
     *
     * @param string $content The raw AI response.
     * @return array{0: string, 1: string[]} [diagnosis, suggestions]
     */
    private static function parse_response(string $content): array {
        $diagnosis = $content;
        $suggestions = [];

        if (preg_match('/DIAGNOSE[:\s]*(.*?)(?=VORSCHLAEGE[:\s]*|$)/si', $content, $diagmatch)) {
            $diagnosis = trim($diagmatch[1]);
        }

        if (preg_match('/VORSCHLAEGE[:\s]*(.*)/si', $content, $suggmatch)) {
            $lines = explode("\n", trim($suggmatch[1]));
            foreach ($lines as $line) {
                $line = trim(preg_replace('/^\d+[\.\)]\s*/', '', trim($line)));
                if ($line !== '') {
                    $suggestions[] = $line;
                }
            }
        }

        return [trim($diagnosis), $suggestions];
    }

    /**
     * Convert an image_check persistent to the external return shape.
     *
     * @param image_check $check The stored check.
     * @return array
     */
    private static function check_to_external(image_check $check): array {
        $suggestions = json_decode((string) $check->get('suggestions'), true) ?? [];

        return [
            'id' => (int) $check->get('id'),
            'cmid' => (int) $check->get('cmid'),
            'diagnosis' => (string) $check->get('diagnosis'),
            'suggestions' => array_values($suggestions),
            'status' => (string) $check->get('status'),
            'timecreated' => (int) $check->get('timecreated'),
        ];
    }
}
