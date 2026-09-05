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
 * Domain operation: Aufgabenchat-Antwort erzeugen.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use cm_info;
use context_module;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\message;
use local_ai_task_guide\message_limit;
use moodle_exception;

/**
 * aufgabenchat_antwort: the domain operation for replying to one student message.
 *
 * Takes an already-gated profile and an already-resolved context — capability
 * enforcement stays with the adapter ({@see \local_ai_task_guide\external\send_message}).
 * The context length is derived from the capability by the adapter and passed in.
 *
 * Covers: lock check, empty/long message guard, attachment rule (validated before
 * anything is stored), conversation get/create, history, student-message persist,
 * activity-context extraction, text vs. image-aware AI path selection, AI guard,
 * bot-message persist.
 *
 * Returns the two stored domain objects so the adapter can convert them to the
 * Webservice shape.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aufgabenchat_antwort {
    /**
     * Execute the Aufgabenchat-Antwort operation.
     *
     * @param cm_info        $cm             Course module info (for conversation and activity context).
     * @param context_module $context        Module context (for AI request context id).
     * @param aufgabenprofil $profile        The active profile, already through aufgabenbot::gate().
     * @param int            $userid         The student's Moodle user id.
     * @param string         $message        The student's message text (may be empty if attachment given).
     * @param string         $attachment     Attachment data URI, or empty string for none.
     * @param string         $attachmenttype Attachment type constant or empty string.
     * @param int            $contextlength  Maximum number of prior messages sent as context.
     * @return array{studentmessage: message, botmessage: message} Both persisted domain objects.
     * @throws moodle_exception On lock, empty input, message too long, invalid attachment, or AI failure.
     */
    public static function execute(
        cm_info $cm,
        context_module $context,
        aufgabenprofil $profile,
        int $userid,
        string $message,
        string $attachment,
        string $attachmenttype,
        int $contextlength
    ): array {
        // Plenumsphase: send path sweeps elapsed auto-unlock, then enforces lock.
        $profile->sweep_expired_lock();
        if ($profile->is_locked()) {
            throw new moodle_exception('aufgabenbot_error_locked', 'local_ai_task_guide');
        }

        // Daily message limit: enforced here so every send path (not only the widget's
        // greyed-out controls) is capped by the same canonical usage/limit as the start state.
        $usage = message_limit::get_usage($userid);
        if ($usage['used'] >= $usage['limit']) {
            throw new moodle_exception('aufgabenbot_error_dailylimit', 'local_ai_task_guide');
        }

        if ($message === '' && $attachment === '') {
            throw new moodle_exception('aufgabenbot_emptymessage', 'local_ai_task_guide');
        }
        if (\core_text::strlen($message) > message::MAX_MESSAGE_LENGTH) {
            throw new moodle_exception('aufgabenbot_messagetoolong', 'local_ai_task_guide', message::MAX_MESSAGE_LENGTH);
        }

        // Validate attachment against upload mode before anything is stored.
        attachment_policy::validate($attachment, $attachmenttype, $profile);

        $conv = conversation::get_or_create_for_cmid_and_user($cm->id, $userid);
        $history = $conv->history($contextlength);

        $studentmessage = $conv->append_message(message::SENDER_STUDENT, $message, $attachment, $attachmenttype);

        $activitycontext = activity_context_extractor::extract($cm);
        $image = attachment_policy::resolve_image_for_reply($attachment, $activitycontext);

        $aitext = $image !== null
            ? self::request_image_aware_reply($activitycontext, $profile, $history, $message, $context->id, $image)
            : self::request_text_reply($activitycontext, $profile, $history, $message, $context->id);

        $botmessage = $conv->append_message(message::SENDER_BOT, $aitext);

        return ['studentmessage' => $studentmessage, 'botmessage' => $botmessage];
    }

    /**
     * Text-only path: send via the `chat` purpose with conversation context.
     *
     * @param activity_context $activitycontext
     * @param aufgabenprofil   $profile
     * @param array            $history
     * @param string           $message
     * @param int              $contextid
     * @return string The AI's finished reply text.
     * @throws \moodle_exception On AI failure.
     */
    private static function request_text_reply(
        activity_context $activitycontext,
        aufgabenprofil $profile,
        array $history,
        string $message,
        int $contextid
    ): string {
        $conversationcontext = prompt_builder::build_conversation_context($profile, $activitycontext, $history);

        return \core\di::get(ki_anfrage::class)->antwort_im_gespraech(
            $message,
            $conversationcontext,
            $contextid,
            'aufgabenbot_error_generic'
        );
    }

    /**
     * Image-aware path: send via the `itt` purpose with a single image.
     *
     * @param activity_context $activitycontext
     * @param aufgabenprofil   $profile
     * @param array            $history
     * @param string           $message
     * @param int              $contextid
     * @param string           $imagedatauri
     * @return string The AI's finished reply text.
     * @throws \moodle_exception On AI failure.
     */
    private static function request_image_aware_reply(
        activity_context $activitycontext,
        aufgabenprofil $profile,
        array $history,
        string $message,
        int $contextid,
        string $imagedatauri
    ): string {
        $combinedprompt = prompt_builder::build_image_aware_prompt($profile, $activitycontext, $history, $message);

        return \core\di::get(ki_anfrage::class)->antwort_zu_bild(
            $combinedprompt,
            $imagedatauri,
            $contextid,
            'aufgabenbot_error_generic'
        );
    }
}
