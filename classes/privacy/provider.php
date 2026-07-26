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
 * Privacy Subsystem implementation for local_ai_task_guide.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;

/**
 * Privacy provider for the Aufgabenbot conversation/message store (Issue #49).
 *
 * Personal data lives in `local_ai_task_guide_conv` (one row per student+activity,
 * keyed by userid) and `local_ai_task_guide_msg` (student/bot messages, linked via
 * conversationid). `local_ai_task_guide_profile` (Aufgabenprofil-Konfiguration einer
 * Aktivitaet) and `local_ai_task_guide_course` (Kurseinstellung) are keyed only by
 * cmid/courseid — they store per-activity/per-course configuration, not data tied to
 * an individual user, and are therefore intentionally not declared as personal data
 * here. `local_ai_task_guide_summary` (Unterrichts-Zusammenfassung) holds a
 * teacher-authored, manually overwritten summary keyed by cmid as well; its
 * `usermodified` is the generic Moodle authorship column already covered by core's
 * own usermodified privacy handling, not personal data of this plugin.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Return the fields which contain personal data.
     *
     * @param collection $collection a reference to the collection to use to store the metadata.
     * @return collection the updated collection of metadata items.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'local_ai_task_guide_conv',
            [
                'cmid' => 'privacy:metadata:local_ai_task_guide_conv:cmid',
                'userid' => 'privacy:metadata:local_ai_task_guide_conv:userid',
                'timecreated' => 'privacy:metadata:local_ai_task_guide_conv:timecreated',
                'timemodified' => 'privacy:metadata:local_ai_task_guide_conv:timemodified',
            ],
            'privacy:metadata:local_ai_task_guide_conv'
        );

        $collection->add_database_table(
            'local_ai_task_guide_msg',
            [
                'conversationid' => 'privacy:metadata:local_ai_task_guide_msg:conversationid',
                'sender' => 'privacy:metadata:local_ai_task_guide_msg:sender',
                'message' => 'privacy:metadata:local_ai_task_guide_msg:message',
                'attachment' => 'privacy:metadata:local_ai_task_guide_msg:attachment',
                'attachmenttype' => 'privacy:metadata:local_ai_task_guide_msg:attachmenttype',
                'timecreated' => 'privacy:metadata:local_ai_task_guide_msg:timecreated',
            ],
            'privacy:metadata:local_ai_task_guide_msg'
        );

        $collection->add_external_location_link(
            'ki_service',
            [
                'message' => 'privacy:metadata:external_location:message',
            ],
            'privacy:metadata:external_location'
        );

        return $collection;
    }

    /**
     * Get the list of contexts that contain user information for the specified user.
     *
     * @param int $userid The user to search.
     * @return contextlist The contexts (one per activity) containing the user's Aufgabenbot data.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT c.id
                  FROM {context} c
            INNER JOIN {local_ai_task_guide_conv} conv ON conv.cmid = c.instanceid
                 WHERE c.contextlevel = :contextlevel
                       AND conv.userid = :userid";

        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, [
            'contextlevel' => CONTEXT_MODULE,
            'userid' => $userid,
        ]);

        return $contextlist;
    }

    /**
     * Export personal data for the given approved_contextlist.
     *
     * @param approved_contextlist $contextlist a list of contexts approved for export.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        if ($contextlist->count() === 0) {
            return;
        }

        $user = $contextlist->get_user();

        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }

            $conv = $DB->get_record('local_ai_task_guide_conv', ['cmid' => $context->instanceid, 'userid' => $user->id]);
            if (!$conv) {
                continue;
            }

            $messages = $DB->get_records('local_ai_task_guide_msg', ['conversationid' => $conv->id], 'timecreated ASC');

            $data = (object) [
                'conversation' => (object) [
                    'timecreated' => transform::datetime($conv->timecreated),
                    'timemodified' => transform::datetime($conv->timemodified),
                ],
                'messages' => array_values(array_map(static function ($message): \stdClass {
                    return (object) [
                        'sender' => $message->sender,
                        'message' => $message->message,
                        'attachment' => $message->attachment,
                        'attachmenttype' => $message->attachmenttype,
                        'timecreated' => transform::datetime($message->timecreated),
                    ];
                }, $messages)),
            ];

            writer::with_context($context)->export_data([get_string('pluginname', 'local_ai_task_guide')], $data);
        }
    }

    /**
     * Delete all data for all users in the specified context.
     *
     * @param \context $context the context to delete in.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;

        if (!$context instanceof \context_module) {
            return;
        }

        $convids = $DB->get_fieldset_select(
            'local_ai_task_guide_conv',
            'id',
            'cmid = :cmid',
            ['cmid' => $context->instanceid]
        );
        if (empty($convids)) {
            return;
        }

        [$insql, $inparams] = $DB->get_in_or_equal($convids, SQL_PARAMS_NAMED);
        $DB->delete_records_select('local_ai_task_guide_msg', "conversationid {$insql}", $inparams);
        $DB->delete_records('local_ai_task_guide_conv', ['cmid' => $context->instanceid]);
    }

    /**
     * Delete all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist a list of contexts approved for deletion.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;

        if ($contextlist->count() === 0) {
            return;
        }

        $userid = $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }

            $conv = $DB->get_record('local_ai_task_guide_conv', ['cmid' => $context->instanceid, 'userid' => $userid]);
            if (!$conv) {
                continue;
            }

            $DB->delete_records('local_ai_task_guide_msg', ['conversationid' => $conv->id]);
            $DB->delete_records('local_ai_task_guide_conv', ['id' => $conv->id]);
        }
    }
}
