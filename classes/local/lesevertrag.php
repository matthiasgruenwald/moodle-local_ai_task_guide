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
 * Aufgabenchat-Lesevertrag: authorised read access to a person's Aufgabenchat.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use context_module;
use local_ai_task_guide\conversation;
use local_ai_task_guide\message;
use required_capability_exception;

/**
 * lesevertrag: the single authorised read path for an Aufgabenchat.
 *
 * Answers exactly one question: "Give me the messages of this person in this
 * activity, in canonical display form, if the requesting person is allowed to
 * see them." Two separate parameters — who asks ({@see $requesterid}) and whose
 * chat is asked for ({@see $ownerid}) — so a teacher can read a student's chat
 * without the call site having to re-implement the permission decision.
 *
 * The orphaned-student-message note (Issue #169) is derived on read here, not
 * stored anywhere — the canonical {@see message::export()} shape stays note-free.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lesevertrag {
    /**
     * Return the messages of $ownerid in $cmid, in canonical display form, oldest first.
     *
     * Access rule: if the requester is not the owner they must hold
     * `local/ai_task_guide:viewstudentchats` in $context.
     * A non-existent Aufgabenchat returns an empty array, not an error.
     * Each item is the canonical {@see message::export()} shape extended with
     * the read-time `orphanednote` derivation (Issue #169).
     *
     * @param int            $cmid        Course module id of the activity.
     * @param int            $ownerid     User id whose chat is requested.
     * @param int            $requesterid User id making the request.
     * @param context_module $context     Module context for display formatting and capability check.
     * @return array[] Canonical message shapes with 'orphanednote', oldest first.
     * @throws required_capability_exception When a foreign chat is requested without the right.
     */
    public static function get_messages(
        int $cmid,
        int $ownerid,
        int $requesterid,
        context_module $context
    ): array {
        if ($ownerid !== $requesterid) {
            require_capability('local/ai_task_guide:viewstudentchats', $context, $requesterid);
        }

        $conversation = conversation::get_for_cmid_and_user($cmid, $ownerid);
        if ($conversation === null) {
            return [];
        }

        $messages = array_values(message::get_for_conversation((int) $conversation->get('id')));
        $orphaned = message::orphaned_flags($messages);

        return array_map(
            static function (message $msg, bool $is_orphaned) use ($context): array {
                $export = $msg->export($context);
                $export['orphanednote'] = $is_orphaned
                    ? get_string('aufgabenbot_orphanednote', 'local_ai_task_guide')
                    : '';

                return $export;
            },
            $messages,
            $orphaned
        );
    }
}
