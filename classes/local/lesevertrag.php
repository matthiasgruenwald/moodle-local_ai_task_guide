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
 * Two public entry points for two consumer types:
 * - {@see get_messages()} for the Webservice adapter (get_initial_state): returns
 *   canonical export arrays with pre-formatted text and orphaned-note derivation.
 * - {@see get_message_records()} for the Teacher-View adapter (Aufgabenchatbot-Dashboard,
 *   Issue #178): returns raw message objects for further processing by the renderable.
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
        $messages = self::load_authorized_records($cmid, $ownerid, $requesterid, $context);
        $orphaned = message::orphaned_flags($messages);

        return array_map(
            static function (message $msg, bool $orphanedflag) use ($context): array {
                $export = $msg->export($context);
                $export['orphanednote'] = $orphanedflag
                    ? get_string('aufgabenbot_orphanednote', 'local_ai_task_guide')
                    : '';

                return $export;
            },
            $messages,
            $orphaned
        );
    }

    /**
     * Return the raw message records of $ownerid in $cmid, oldest first.
     *
     * Same access rule as {@see get_messages()}: foreign chats require
     * `local/ai_task_guide:viewstudentchats`. Returns message objects rather
     * than export arrays — for consumers (e.g. the Aufgabenchatbot-Dashboard
     * teacher view, Issue #178) that build their own rendering on top of
     * the raw records rather than the Webservice export shape.
     *
     * @param int            $cmid        Course module id of the activity.
     * @param int            $ownerid     User id whose chat is requested.
     * @param int            $requesterid User id making the request.
     * @param context_module $context     Module context for the capability check.
     * @return message[] message objects, oldest first; empty array if no Aufgabenchat exists.
     * @throws required_capability_exception When a foreign chat is requested without the right.
     */
    public static function get_message_records(
        int $cmid,
        int $ownerid,
        int $requesterid,
        context_module $context
    ): array {
        return self::load_authorized_records($cmid, $ownerid, $requesterid, $context);
    }

    /**
     * Authorize and load message records; shared by both public entry points.
     *
     * @param int            $cmid
     * @param int            $ownerid
     * @param int            $requesterid
     * @param context_module $context
     * @return message[]
     * @throws required_capability_exception
     */
    private static function load_authorized_records(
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

        return array_values(message::get_for_conversation((int) $conversation->get('id')));
    }
}
