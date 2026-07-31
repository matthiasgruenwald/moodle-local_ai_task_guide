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
 * External function: deliver the Aufgabenchat widget's full start state on page load.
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
use local_ai_task_guide\aufgabenbot;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\local\anhangablage;
use local_ai_task_guide\local\avatar_library;
use local_ai_task_guide\message;
use moodle_exception;

/**
 * get_initial_state: hands the Aufgabenchat widget everything it needs to render
 * its start state in a single round trip on page load.
 *
 * Bundles what the widget otherwise assembled from the server-rendered template
 * plus several separate polls: the Profil-Identität (Titel, Avatar-URL, Opener/Hint),
 * the Plenumsphase lock status (locked, lockeduntil), the Upload-Modus, the
 * Tageslimit (used, limit), the Context-Length-Default and the conversation's
 * existing messages, formatted for display. Read-only — unlike {@see send_message}
 * it must NOT throw on a locked profile, it reports the lock so the widget can
 * show its overlay.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_initial_state extends external_api {
    /**
     * Describes the input parameters.
     *
     * @return external_function_parameters the parameters that the function accepts
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'The course module id of the activity'),
        ]);
    }

    /**
     * Return the widget's full start state for the given activity.
     *
     * Enforces, in order: parameter validation, Moodle context validation (which
     * already rejects hidden/inaccessible activities — "keine zweite Zugangsschiene"),
     * the {@see aufgabenbot::can_use()} capability gate, and an active Aufgabenprofil
     * (the widget only ever exists for an active profile). Reports the Plenumsphase
     * lock status instead of throwing on it.
     *
     * @param int $cmid The course module id of the activity.
     * @return array The start state: identity, lock status, upload mode, daily limit,
     *               context-length default and the existing messages.
     */
    public static function execute(int $cmid): array {
        global $DB, $USER, $PAGE;

        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);

        $context = context_module::instance($cmid);
        self::validate_context($context);

        if (!aufgabenbot::can_use($context)) {
            throw new \required_capability_exception($context, 'local/ai_task_guide:use', 'nopermissions', '');
        }

        $profile = aufgabenprofil::get_for_cmid($cmid);
        if ($profile === null || !$profile->is_active()) {
            throw new moodle_exception('aufgabenbot_error_noaccess', 'local_ai_task_guide');
        }

        $title = trim((string) $profile->get('title'));
        $hint = trim((string) $profile->get('opener'));

        // Read-only lock state: unlike aufgabenprofil::is_locked() this does NOT
        // persist an elapsed auto-unlock, so the function stays a genuine 'read'
        // webservice (get_plenumsphase_status is 'write' precisely because it
        // calls the side-effecting is_locked()). The lazy persist happens on the
        // next write-capable call; the reported state is identical either way.
        $lockeduntil = (int) $profile->get('lockeduntil');
        $locked = (bool) $profile->get('locked') && !($lockeduntil > 0 && time() >= $lockeduntil);

        $midnight = usergetmidnight(time());
        $dailylimit = (int) (get_config('local_ai_task_guide', 'daily_limit') ?: 10);
        $dailyused = (int) $DB->count_records_sql(
            "SELECT COUNT(*)
               FROM {local_ai_task_guide_msg} m
               JOIN {local_ai_task_guide_conv} c ON c.id = m.conversationid
              WHERE c.userid = :userid
                AND m.sender = :sender
                AND m.timecreated >= :midnight",
            ['userid' => $USER->id, 'sender' => message::SENDER_STUDENT, 'midnight' => $midnight]
        );

        return [
            'title' => $title !== '' ? $title : get_string('aufgabenbot_defaulttitle', 'local_ai_task_guide'),
            'iconurl' => avatar_library::get_url(trim((string) $profile->get('icon')), $PAGE->get_renderer('core'))->out(false),
            'hint' => $hint !== '' ? $hint : get_string('aufgabenbot_defaulthint', 'local_ai_task_guide'),
            'locked' => $locked,
            'lockeduntil' => $lockeduntil,
            'uploadmode' => (string) $profile->get('uploadmode'),
            'dailyused' => $dailyused,
            'dailylimit' => $dailylimit,
            'contextlength' => send_message::DEFAULT_CONTEXT_LENGTH,
            'messages' => self::export_messages($cmid, (int) $USER->id, $context),
        ];
    }

    /**
     * Export the current user's persisted messages for the activity, oldest first.
     *
     * Bot messages are rendered through {@see message::format_for_display()} and
     * attachments resolved through {@see anhangablage::data_uri_for_message()}, the
     * same two helpers the live projection and {@see send_message} use, so the
     * reloaded history looks identical to freshly received messages.
     *
     * @param int $cmid The course module id of the activity.
     * @param int $userid The current Moodle user id.
     * @param context_module $context The activity's module context (drives display formatting).
     * @return array[] Message external structures.
     */
    private static function export_messages(int $cmid, int $userid, context_module $context): array {
        $conversation = conversation::get_for_cmid_and_user($cmid, $userid);
        if ($conversation === null) {
            return [];
        }

        return array_map(function (message $message) use ($context): array {
            $sender = (string) $message->get('sender');
            $text = (string) $message->get('message');
            if ($sender === message::SENDER_BOT) {
                $text = message::format_for_display($text, $context);
            }

            return [
                'id' => (int) $message->get('id'),
                'sender' => $sender,
                'message' => $text,
                'attachment' => anhangablage::data_uri_for_message($message),
                'attachmenttype' => (string) $message->get('attachmenttype'),
                'timecreated' => (int) $message->get('timecreated'),
            ];
        }, message::get_for_conversation((int) $conversation->get('id')));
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
            'attachment' => new external_value(PARAM_RAW, 'Attachment as a data URI, or empty string for none'),
            'attachmenttype' => new external_value(PARAM_ALPHA, 'Attachment type (image or pdf), or empty string for none'),
            'timecreated' => new external_value(PARAM_INT, 'Unix timestamp the message was created at'),
        ]);
    }

    /**
     * Describes the return structure.
     *
     * @return external_single_structure the structure containing the full start state
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'title' => new external_value(PARAM_RAW, 'Display title of the Aufgabenbot'),
            'iconurl' => new external_value(PARAM_RAW, 'URL of the resolved avatar image'),
            'hint' => new external_value(PARAM_RAW, 'Opener/hint line shown to students'),
            'locked' => new external_value(PARAM_BOOL, 'Whether the Plenumsphase currently locks the Aufgabenbot'),
            'lockeduntil' => new external_value(PARAM_INT, 'Unix timestamp of the auto-unlock, or 0 for none'),
            'uploadmode' => new external_value(PARAM_ALPHA, 'Upload mode: off, images or files'),
            'dailyused' => new external_value(PARAM_INT, 'Number of student messages sent today'),
            'dailylimit' => new external_value(PARAM_INT, 'Configured daily message limit'),
            'contextlength' => new external_value(PARAM_INT, 'Default number of prior messages sent as context'),
            'messages' => new external_multiple_structure(self::message_structure(), 'Existing conversation messages'),
        ]);
    }
}
