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
use local_ai_task_guide\conversation;
use local_ai_task_guide\local\avatar_library;
use local_ai_task_guide\local\cm_resolver;
use local_ai_task_guide\message;
use local_ai_task_guide\message_limit;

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
     * and the single {@see aufgabenbot::gate()} decision (capability, active
     * Aufgabenprofil and Moodle visibility, issue #149 — the widget only ever
     * exists for an active profile). Reports the Plenumsphase lock status
     * instead of throwing on it.
     *
     * @param int $cmid The course module id of the activity.
     * @return array The start state: identity, lock status, upload mode, daily limit,
     *               context-length default and the existing messages.
     */
    public static function execute(int $cmid): array {
        global $USER, $PAGE;

        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);

        [$cm, $context] = cm_resolver::resolve($cmid);

        $profile = aufgabenbot::gate($cm, (int) $USER->id);

        $title = trim((string) $profile->get('title'));
        $hint = trim((string) $profile->get('opener'));

        // Shared pure lock check (issue #140): aufgabenprofil::is_locked() is a
        // side-effect-free read predicate, so this function stays a genuine 'read'
        // webservice. Persisting an elapsed auto-unlock is left to the write paths
        // (send_message, plenumsphase.php).
        $locked = $profile->is_locked();
        $lockeduntil = (int) $profile->get('lockeduntil');

        // Shared message-limit model (issue #143): the single count of today's
        // student messages plus the configured daily limit — identical to what
        // the widget and the daily-usage webservice report.
        $dailyusage = message_limit::get_usage((int) $USER->id);

        return [
            'title' => $title !== '' ? $title : get_string('aufgabenbot_defaulttitle', 'local_ai_task_guide'),
            'iconurl' => avatar_library::get_url(trim((string) $profile->get('icon')), $PAGE->get_renderer('core'))->out(false),
            'hint' => $hint !== '' ? $hint : get_string('aufgabenbot_defaulthint', 'local_ai_task_guide'),
            'locked' => $locked,
            'lockeduntil' => $lockeduntil,
            'uploadmode' => (string) $profile->get('uploadmode'),
            'dailyused' => $dailyusage['used'],
            'dailylimit' => $dailyusage['limit'],
            'contextlength' => conversation::DEFAULT_CONTEXT_LENGTH,
            'messages' => self::export_messages($cmid, (int) $USER->id, $context),
        ];
    }

    /**
     * Export the current user's persisted messages for the activity, oldest first.
     *
     * Each message goes through the canonical exporter {@see message::export()}
     * (issue #142): bot text rendered through the display formatting, attachments
     * resolved through the Anhangablage — so the reloaded history looks identical
     * to freshly received messages from {@see send_message}. On top of the
     * canonical shape the reload projection derives the "KI-Antwort ausgeblieben"
     * note for orphaned student messages (issue #169) — read-time only; the live
     * send path stays canonical and never carries the note.
     *
     * @param int $cmid The course module id of the activity.
     * @param int $userid The current Moodle user id.
     * @param context_module $context The activity's module context (drives display formatting).
     * @return array[] Message external structures plus the orphaned note.
     */
    private static function export_messages(int $cmid, int $userid, context_module $context): array {
        $conversation = conversation::get_for_cmid_and_user($cmid, $userid);
        if ($conversation === null) {
            return [];
        }

        $messages = array_values(message::get_for_conversation((int) $conversation->get('id')));

        return array_map(
            function (message $message, bool $orphaned) use ($context): array {
                $export = $message->export($context);
                $export['orphanednote'] = $orphaned
                    ? get_string('aufgabenbot_orphanednote', 'local_ai_task_guide')
                    : '';

                return $export;
            },
            $messages,
            message::orphaned_flags($messages)
        );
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
            // The reload projection extends the canonical message shape (issue #142)
            // with exactly the read-time derived orphaned note (issue #169); the live
            // send path returns the canonical structure unchanged.
            'messages' => new external_multiple_structure(
                new external_single_structure(array_merge(
                    message::export_structure()->keys,
                    [
                        'orphanednote' => new external_value(
                            PARAM_RAW,
                            'Localized note for an orphaned student message (no bot reply followed), empty for none'
                        ),
                    ]
                )),
                'Existing conversation messages'
            ),
        ]);
    }
}
