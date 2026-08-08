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
 * External function: send a text message to the Aufgabenbot and store the exchange.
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
use local_ai_task_guide\aufgabenbot;
use local_ai_task_guide\conversation;
use local_ai_task_guide\local\aufgabenchat_antwort;
use local_ai_task_guide\local\cm_resolver;
use local_ai_task_guide\message;

/**
 * send_message: handles a single student -> Aufgabenbot text exchange.
 *
 * Mirrors the request_ai pattern of block_ai_chat\external\request_ai (capability
 * check, context resolution, delegation to local_ai_manager) but talks to the
 * plugin-owned conversation store instead of the general Kursbot history — see
 * PRD: "The Aufgabenbot has its own multimodal conversation store, separate from
 * the general Kursbot history" and Issue #3 acceptance criteria.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_message extends external_api {
    /**
     * Describes the input parameters.
     *
     * @return external_function_parameters the parameters that the function accepts
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'The course module id of the activity'),
            'message' => new external_value(PARAM_RAW, 'The text message to send to the Aufgabenbot'),
            'attachment' => new external_value(PARAM_RAW, 'Optional attachment as a data URI', VALUE_DEFAULT, ''),
            'attachmenttype' => new external_value(PARAM_ALPHA, 'Optional attachment type (image or pdf)', VALUE_DEFAULT, ''),
            'contextlength' => new external_value(
                PARAM_INT,
                'Maximum number of prior messages sent as conversation context',
                VALUE_DEFAULT,
                conversation::DEFAULT_CONTEXT_LENGTH
            ),
        ]);
    }

    /**
     * Send a text message to the Aufgabenbot and return its reply.
     *
     * Enforces, in order: parameter validation/sanitizing, Moodle context
     * validation (sesskey is checked by the AJAX/webservice layer for
     * state-changing requests), the single {@see aufgabenbot::gate()} decision
     * (capability — students hold `use`, teachers with `manageprofile`/
     * `viewstudentchats` may also chat with the bot in their own role, issue
     * #22/#46 — plus active profile and Moodle visibility/availability, "keine
     * zweite Zugangsschiene", issue #149), non-empty/length-bounded input, and
     * — for teachers — the context length capped into
     * [1, {@see conversation::MAX_CONTEXT_LENGTH}] by the Gesprächsspeicher rule
     * (issue #147/#168).
     *
     * @param int $cmid The course module id of the activity.
     * @param string $message The text message to send.
     * @param string $attachment Optional attachment as a `data:<mimetype>;base64,...` URI, or '' for none.
     * @param string $attachmenttype Optional attachment type ({@see message::ATTACHMENTTYPE_IMAGE} or
     *                               {@see message::ATTACHMENTTYPE_PDF}), or '' for none.
     * @param int $contextlength Maximum number of prior messages sent as conversation context.
     * @return array The stored student message and the bot's reply.
     */
    public static function execute(
        int $cmid,
        string $message,
        string $attachment = '',
        string $attachmenttype = '',
        int $contextlength = conversation::DEFAULT_CONTEXT_LENGTH
    ): array {
        global $USER;

        [
            'cmid' => $cmid,
            'message' => $message,
            'attachment' => $attachment,
            'attachmenttype' => $attachmenttype,
            'contextlength' => $contextlength,
        ] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'message' => $message,
            'attachment' => $attachment,
            'attachmenttype' => $attachmenttype,
            'contextlength' => $contextlength,
        ]);

        $message = trim($message);
        $attachment = trim($attachment);

        [$cm, $context] = cm_resolver::resolve($cmid);

        $contextlength = has_capability('local/ai_task_guide:manageprofile', $context)
            ? conversation::cap_context_length($contextlength)
            : conversation::DEFAULT_CONTEXT_LENGTH;

        // The single "Aufgabenbot nutzbar?" gate (issue #149): capability, active
        // profile and Moodle visibility in one decision that hands over the
        // Aufgabenprofil — the previous defensive re-fetch is gone with it.
        $profile = aufgabenbot::gate($cm, (int) $USER->id);

        ['studentmessage' => $studentmessage, 'botmessage' => $botmessage] = aufgabenchat_antwort::execute(
            $cm,
            $context,
            $profile,
            (int) $USER->id,
            $message,
            $attachment,
            $attachmenttype,
            $contextlength
        );

        return [
            'studentmessage' => $studentmessage->export(),
            'botmessage' => $botmessage->export($context),
        ];
    }

    /**
     * Describes the return structure.
     *
     * @return external_single_structure the structure containing both stored messages
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'studentmessage' => message::export_structure(),
            'botmessage' => message::export_structure(),
        ]);
    }
}
