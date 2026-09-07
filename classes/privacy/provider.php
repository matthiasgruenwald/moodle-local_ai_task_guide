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
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_ai_task_guide\conversation;
use local_ai_task_guide\local\anhangablage;
use local_ai_task_guide\local\datenbestand;
use local_ai_task_guide\local\lesevertrag;

/**
 * Privacy provider for the KI-Aufgabenhilfe (Issue #49, #113).
 *
 * The plugin keeps six tables:
 * - `local_ai_task_guide_conv` (Aufgabenchats, one row per student+activity, keyed by
 *   userid) and `local_ai_task_guide_msg` (student/bot messages, linked via
 *   conversationid) hold the personal data of the chatting students.
 * - `local_ai_task_guide_imgcheck` (Bildverständnis-Check) stores the AI diagnosis of an
 *   activity's images together with the triggering teacher (userid), the revalidating
 *   person (revalidatedby) and their note (revalidatenote). The diagnosis itself belongs
 *   to the activity, but the person references are personal data and are declared here.
 * - `local_ai_task_guide_profile` (Aufgabenprofil-Konfiguration einer Aktivitaet),
 *   `local_ai_task_guide_course` (Kurseinstellung) and `local_ai_task_guide_summary`
 *   (Unterrichts-Zusammenfassung) are keyed only by cmid/courseid — per-activity/per-course
 *   configuration or a teacher-authored summary. Their only person reference is the generic
 *   Moodle `usermodified` authorship column, which is declared here so the plugin's table
 *   coverage is complete; they are removed via the activity/course deletion path of the
 *   Datenbestand.
 *
 * All deletion paths delegate to {@see datenbestand}; the provider holds no delete calls of
 * its own, so export and deletion cannot drift apart.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\request\core_userlist_provider,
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

        $collection->add_database_table(
            'local_ai_task_guide_imgcheck',
            [
                'userid' => 'privacy:metadata:local_ai_task_guide_imgcheck:userid',
                'revalidatedby' => 'privacy:metadata:local_ai_task_guide_imgcheck:revalidatedby',
                'revalidatenote' => 'privacy:metadata:local_ai_task_guide_imgcheck:revalidatenote',
                'revalidatedtime' => 'privacy:metadata:local_ai_task_guide_imgcheck:revalidatedtime',
                'timecreated' => 'privacy:metadata:local_ai_task_guide_imgcheck:timecreated',
                'timemodified' => 'privacy:metadata:local_ai_task_guide_imgcheck:timemodified',
            ],
            'privacy:metadata:local_ai_task_guide_imgcheck'
        );

        $collection->add_database_table(
            'local_ai_task_guide_profile',
            [
                'usermodified' => 'privacy:metadata:local_ai_task_guide_profile:usermodified',
            ],
            'privacy:metadata:local_ai_task_guide_profile'
        );

        $collection->add_database_table(
            'local_ai_task_guide_summary',
            [
                'usermodified' => 'privacy:metadata:local_ai_task_guide_summary:usermodified',
            ],
            'privacy:metadata:local_ai_task_guide_summary'
        );

        $collection->add_database_table(
            'local_ai_task_guide_course',
            [
                'usermodified' => 'privacy:metadata:local_ai_task_guide_course:usermodified',
            ],
            'privacy:metadata:local_ai_task_guide_course'
        );

        $collection->add_subsystem_link(
            'core_files',
            [],
            'privacy:metadata:core_files'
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
     * Context discovery is delegated to {@see datenbestand::get_context_sql_for_user()}
     * so the provider contains no plugin table names outside the metadata declaration
     * (Issue #180).
     *
     * @param int $userid The user to search.
     * @return contextlist The contexts (one per activity) containing the user's Aufgabenbot data.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        foreach (datenbestand::get_context_sql_for_user($userid) as [$sql, $params]) {
            $contextlist->add_from_sql($sql, $params);
        }
        return $contextlist;
    }

    /**
     * Get the list of users who have data within a context.
     *
     * User discovery is delegated to {@see datenbestand::get_user_sql_in_context()}
     * so the provider contains no plugin table names outside the metadata declaration
     * (Issue #180).
     *
     * @param userlist $userlist The userlist to add the users to.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        foreach (datenbestand::get_user_sql_in_context($context) as [$field, $sql, $params]) {
            $userlist->add_from_sql($field, $sql, $params);
        }
    }

    /**
     * Export personal data for the given approved_contextlist.
     *
     * Messages are read via the Aufgabenchat-Lesevertrag (no own SQL for message data);
     * image-check records are read via the Datenbestand read-exit (no own SQL for checks).
     * Attachment files stored in the Moodle file system are exported alongside the
     * message metadata that references them.
     *
     * @param approved_contextlist $contextlist a list of contexts approved for export.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        if ($contextlist->count() === 0) {
            return;
        }

        $user = $contextlist->get_user();
        $userid = (int) $user->id;
        $subcontext = [get_string('pluginname', 'local_ai_task_guide')];

        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }

            $data = (object) [];
            $cmid = (int) $context->instanceid;

            // Messages via Lesevertrag (requester === owner: no capability check needed).
            $records = lesevertrag::get_message_records($cmid, $userid, $userid, $context);
            if (!empty($records)) {
                $conv = conversation::get_for_cmid_and_user($cmid, $userid);
                if ($conv !== null) {
                    $data->conversation = (object) [
                        'timecreated' => transform::datetime((int) $conv->get('timecreated')),
                        'timemodified' => transform::datetime((int) $conv->get('timemodified')),
                    ];
                }
                $data->messages = [];
                foreach ($records as $record) {
                    $data->messages[] = (object) [
                        'sender' => (string) $record->get('sender'),
                        'message' => (string) $record->get('message'),
                        'attachment' => (string) $record->get('attachment'),
                        'attachmenttype' => (string) $record->get('attachmenttype'),
                        'timecreated' => transform::datetime((int) $record->get('timecreated')),
                    ];
                    // Export the stored attachment file if one exists in the Anhangablage.
                    if ((string) $record->get('attachmenttype') !== '') {
                        writer::with_context($context)->export_area_files(
                            $subcontext,
                            anhangablage::COMPONENT,
                            anhangablage::FILEAREA,
                            (int) $record->get('id')
                        );
                    }
                }
            }

            // Image checks via the Datenbestand read-exit (no own SQL).
            $checks = datenbestand::get_imagechecks_for_user_in_activity($userid, $cmid);
            if (!empty($checks)) {
                $data->imagechecks = array_values(array_map(static function (\stdClass $check): \stdClass {
                    return (object) [
                        'diagnosis' => $check->diagnosis,
                        'suggestions' => $check->suggestions,
                        'status' => $check->status,
                        'revalidatedtime' => $check->revalidatedtime !== null
                            ? transform::datetime($check->revalidatedtime)
                            : null,
                        'revalidatenote' => $check->revalidatenote,
                        'timecreated' => transform::datetime($check->timecreated),
                        'timemodified' => transform::datetime($check->timemodified),
                    ];
                }, $checks));
            }

            if (count(get_object_vars($data)) === 0) {
                continue;
            }

            writer::with_context($context)->export_data($subcontext, $data);
        }
    }

    /**
     * Delete all data for all users in the specified context.
     *
     * @param \context $context the context to delete in.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if (!$context instanceof \context_module) {
            return;
        }

        datenbestand::delete_for_activity((int) $context->instanceid);
    }

    /**
     * Delete all user data for the specified user, in the specified contexts.
     *
     * Delegates to {@see datenbestand::delete_for_user_in_activity()} per approved
     * context so that a deletion approved only for activity A never touches the same
     * person's data in activity B (Issue #173).
     *
     * @param approved_contextlist $contextlist a list of contexts approved for deletion.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if ($contextlist->count() === 0) {
            return;
        }

        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }
            datenbestand::delete_for_user_in_activity($userid, (int) $context->instanceid);
        }
    }

    /**
     * Delete multiple users' data within a single context.
     *
     * Delegates to {@see datenbestand::delete_for_user_in_activity()} per user,
     * scoped to the approved context's activity (Issue #173).
     *
     * @param approved_userlist $userlist The approved context and user information to delete for.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }

        $cmid = (int) $context->instanceid;
        foreach ($userlist->get_userids() as $userid) {
            datenbestand::delete_for_user_in_activity((int) $userid, $cmid);
        }
    }
}
