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

use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_ai_manager\local\prompt_response;
use local_ai_task_guide\aufgabenbot;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\local\activity_context;
use local_ai_task_guide\local\activity_context_extractor;
use local_ai_task_guide\local\prompt_builder;
use local_ai_task_guide\message;
use moodle_exception;

defined('MOODLE_INTERNAL') || die();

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
        ]);
    }

    /**
     * Send a text message to the Aufgabenbot and return its reply.
     *
     * Enforces, in order: parameter validation/sanitizing, Moodle context
     * validation (sesskey is checked by the AJAX/webservice layer for
     * state-changing requests), the `local/ai_task_guide:use` capability, the
     * Aufgabenbot visibility gate (active profile + Moodle visibility/availability
     * — "keine zweite Zugangsschiene"), and non-empty/length-bounded input.
     *
     * @param int $cmid The course module id of the activity.
     * @param string $message The text message to send.
     * @return array The stored student message and the bot's reply.
     */
    public static function execute(int $cmid, string $message): array {
        global $USER;

        ['cmid' => $cmid, 'message' => $message] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'message' => $message,
        ]);

        $message = trim($message);

        $course = self::get_course_module($cmid)->get_course();
        $modinfo = get_fast_modinfo($course, $USER->id);
        $cm = $modinfo->get_cm($cmid);

        $context = context_module::instance($cm->id);
        self::validate_context($context);

        require_capability('local/ai_task_guide:use', $context);

        if (!aufgabenbot::is_visible_for($cm, (int) $USER->id)) {
            throw new moodle_exception('aufgabenbot_error_noaccess', 'local_ai_task_guide');
        }

        if ($message === '') {
            throw new moodle_exception('aufgabenbot_emptymessage', 'local_ai_task_guide');
        }
        if (\core_text::strlen($message) > message::MAX_MESSAGE_LENGTH) {
            throw new moodle_exception('aufgabenbot_messagetoolong', 'local_ai_task_guide', message::MAX_MESSAGE_LENGTH);
        }

        $profile = aufgabenprofil::get_for_cmid($cm->id);

        $conversation = conversation::get_or_create_for_cmid_and_user($cm->id, (int) $USER->id);

        $studentmessage = self::store_message($conversation, message::SENDER_STUDENT, $message);

        $history = array_map(
            fn(message $msg) => [
                'sender' => $msg->get('sender') === message::SENDER_BOT ? 'assistant' : 'user',
                'message' => $msg->get('message'),
            ],
            message::get_for_conversation((int) $conversation->get('id'))
        );

        $activitycontext = activity_context_extractor::extract($cm);

        $result = $activitycontext->has_readable_images()
            ? self::request_image_aware_reply($activitycontext, $profile, $history, $message, $context->id)
            : self::request_text_reply($activitycontext, $profile, $history, $message, $context->id);

        if ($result->get_code() !== 200) {
            throw new moodle_exception('aufgabenbot_error_generic', 'local_ai_task_guide', '', null, $result->get_errormessage());
        }

        $botmessage = self::store_message($conversation, message::SENDER_BOT, $result->get_content());

        return [
            'studentmessage' => self::message_to_external($studentmessage),
            'botmessage' => self::message_to_external($botmessage),
        ];
    }

    /**
     * Resolve the course module for a cmid without a user context (used to fetch the course only).
     *
     * @param int $cmid The course module id.
     * @return \cm_info The course module info object (resolved for the current user's course view).
     */
    private static function get_course_module(int $cmid): \cm_info {
        global $DB;

        $cmrecord = $DB->get_record('course_modules', ['id' => $cmid], 'id, course', MUST_EXIST);
        $modinfo = get_fast_modinfo($cmrecord->course);

        return $modinfo->get_cm($cmid);
    }

    /**
     * Send the request through the `chat` purpose's text-only conversationcontext flow.
     *
     * Used whenever the activity has no readable embedded images (see class docblock
     * of {@see prompt_builder} for why `chat` and `itt` are mutually exclusive paths).
     *
     * @param activity_context $activitycontext The extracted Aktivitaetskontext.
     * @param aufgabenprofil $profile The active Aufgabenprofil.
     * @param array $history Prior messages as [['sender' => ..., 'message' => ...], ...], oldest first.
     * @param string $message The student's current message.
     * @param int $contextid The Moodle context id of the activity.
     * @return prompt_response The AI manager's response.
     */
    private static function request_text_reply(
        activity_context $activitycontext,
        aufgabenprofil $profile,
        array $history,
        string $message,
        int $contextid
    ): prompt_response {
        $conversationcontext = prompt_builder::build_conversation_context($profile, $activitycontext, $history);

        $aimanager = new \local_ai_manager\manager('chat');

        return $aimanager->perform_request($message, 'local_ai_task_guide', $contextid, [
            'conversationcontext' => $conversationcontext,
        ]);
    }

    /**
     * Send the request through the `itt` purpose's single-image flow.
     *
     * Used whenever the activity has at least one readable embedded image: the `itt`
     * purpose only understands one `prompttext` plus one `image` data URI and does not
     * understand `conversationcontext` (see class docblock of {@see prompt_builder} and
     * Issue #4 comment "Erkenntnisse aus Spike #1"), so the system prompt, history and
     * current message are folded into a single combined prompt text instead.
     *
     * @param activity_context $activitycontext The extracted Aktivitaetskontext.
     * @param aufgabenprofil $profile The active Aufgabenprofil.
     * @param array $history Prior messages as [['sender' => ..., 'message' => ...], ...], oldest first.
     * @param string $message The student's current message.
     * @param int $contextid The Moodle context id of the activity.
     * @return prompt_response The AI manager's response.
     */
    private static function request_image_aware_reply(
        activity_context $activitycontext,
        aufgabenprofil $profile,
        array $history,
        string $message,
        int $contextid
    ): prompt_response {
        $combinedprompt = prompt_builder::build_image_aware_prompt($profile, $activitycontext, $history, $message);
        $image = $activitycontext->readable_images()[0];

        $aimanager = new \local_ai_manager\manager('itt');

        return $aimanager->perform_request($combinedprompt, 'local_ai_task_guide', $contextid, [
            'image' => $image->datauri,
        ]);
    }

    /**
     * Persist a message to the conversation store.
     *
     * @param conversation $conversation The conversation to append to.
     * @param string $sender The sender (message::SENDER_STUDENT or message::SENDER_BOT).
     * @param string $text The message text.
     * @return message The persisted message.
     */
    private static function store_message(conversation $conversation, string $sender, string $text): message {
        $message = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => $sender,
            'message' => $text,
        ]);
        $message->create();

        return $message;
    }

    /**
     * Convert a message persistent into the external function return shape.
     *
     * @param message $message The message to convert.
     * @return array The external structure representation.
     */
    private static function message_to_external(message $message): array {
        return [
            'id' => (int) $message->get('id'),
            'sender' => $message->get('sender'),
            'message' => $message->get('message'),
            'timecreated' => (int) $message->get('timecreated'),
        ];
    }

    /**
     * Describes the structure of a single message in the response.
     *
     * @return external_single_structure the message structure
     */
    private static function message_structure(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Message id'),
            'sender' => new external_value(PARAM_ALPHA, 'Sender: student or bot'),
            'message' => new external_value(PARAM_RAW, 'Message text'),
            'timecreated' => new external_value(PARAM_INT, 'Unix timestamp the message was created at'),
        ]);
    }

    /**
     * Describes the return structure.
     *
     * @return external_single_structure the structure containing both stored messages
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'studentmessage' => self::message_structure(),
            'botmessage' => self::message_structure(),
        ]);
    }
}
