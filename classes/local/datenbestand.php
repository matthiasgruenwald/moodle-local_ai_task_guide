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
 * Datenbestand: the single module that knows which data belongs to an activity,
 * a course or a person, and removes it (Issue #112).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

/**
 * datenbestand: deletion contract for the four Moodle-owned owners of plugin data.
 *
 * Four entry points — activity, course, person, person × activity — wired to the
 * matching Moodle core deletion events via {@see observers} (first three) and the
 * Privacy-API provider (all four). The module fires no events of its own and writes
 * no log entries: deletion is the consequence of a Moodle action that is already
 * logged. Every entry point is idempotent (safe to call again on an already empty
 * inventory) and deletes inside a delegated transaction.
 *
 * Zuordnung: Aktivität → Aufgabenprofil, Aufgabenchats samt Nachrichten,
 * Unterrichts-Zusammenfassung, Bildverständnis-Check. Kurs → alle Aktivitäten des
 * Kurses plus die Kurseinstellung. Person → deren Aufgabenchats samt Nachrichten;
 * Bildverständnis-Checks dieser Person werden anonymisiert statt gelöscht, weil sie
 * zur Aufgabe gehören und nicht zur Person. Person × Aktivität → wie Person, aber
 * beschränkt auf genau diese Aktivität (Privacy-Scope). Angehängte Dateien
 * (Anhangablage, Issue #114) werden mit den jeweiligen Nachrichten entfernt, sodass
 * nach dem Löschen keine Dateien im Filepool zurückbleiben.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class datenbestand {
    /**
     * Remove all plugin data that belongs to a single activity.
     *
     * Idempotent: a second call on an already empty inventory is a no-op. Runs in
     * a delegated transaction so it nests safely inside the course deletion.
     *
     * @param int $cmid The course module id of the activity.
     * @return void
     */
    public static function delete_for_activity(int $cmid): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();

        $convids = $DB->get_fieldset_select(
            'local_ai_task_guide_conv',
            'id',
            'cmid = :cmid',
            ['cmid' => $cmid]
        );
        if (!empty($convids)) {
            [$insql, $inparams] = $DB->get_in_or_equal($convids, SQL_PARAMS_NAMED);
            $DB->delete_records_select('local_ai_task_guide_msg', "conversationid {$insql}", $inparams);
        }
        $DB->delete_records('local_ai_task_guide_conv', ['cmid' => $cmid]);
        $DB->delete_records('local_ai_task_guide_profile', ['cmid' => $cmid]);
        $DB->delete_records('local_ai_task_guide_summary', ['cmid' => $cmid]);
        $DB->delete_records('local_ai_task_guide_imgcheck', ['cmid' => $cmid]);

        anhangablage::delete_for_activity($cmid);

        $transaction->allow_commit();
    }

    /**
     * Remove all plugin data that belongs to a course: every activity of the
     * course plus the Kurseinstellung.
     *
     * Called from the before_course_deleted hook while the course modules still
     * exist, so the activity loop cleans every activity of the course. Called again
     * from the course_deleted event the modules are already purged, making the loop
     * a no-op and leaving only the Kurseinstellung; both calls are idempotent.
     *
     * @param int $courseid The course id.
     * @return void
     */
    public static function delete_for_course(int $courseid): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();

        $cmids = $DB->get_fieldset_select('course_modules', 'id', 'course = :courseid', ['courseid' => $courseid]);
        foreach ($cmids as $cmid) {
            self::delete_for_activity((int) $cmid);
        }
        $DB->delete_records('local_ai_task_guide_course', ['courseid' => $courseid]);

        $transaction->allow_commit();
    }

    /**
     * Remove the plugin data that belongs to a person in exactly one activity.
     *
     * Fourth entry point (Issue #173): like {@see delete_for_user()} but scoped to a
     * single activity, so a Privacy-API deletion approved only for activity A never
     * touches the same person's chats in activity B. Idempotent and transactional.
     *
     * @param int $userid The user id.
     * @param int $cmid  The course module id of the activity.
     * @return void
     */
    public static function delete_for_user_in_activity(int $userid, int $cmid): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();

        $conversations = $DB->get_records(
            'local_ai_task_guide_conv',
            ['userid' => $userid, 'cmid' => $cmid],
            '',
            'id, cmid'
        );
        if (!empty($conversations)) {
            $convids = array_map('intval', array_keys($conversations));
            $messageids = $DB->get_fieldset_select(
                'local_ai_task_guide_msg',
                'id',
                'conversationid IN (' . implode(',', $convids) . ')'
            );
            anhangablage::delete_for_messages($cmid, $messageids);
            [$insql, $inparams] = $DB->get_in_or_equal($convids, SQL_PARAMS_NAMED);
            $DB->delete_records_select('local_ai_task_guide_msg', "conversationid {$insql}", $inparams);
            $DB->delete_records('local_ai_task_guide_conv', ['userid' => $userid, 'cmid' => $cmid]);
        }

        $DB->set_field('local_ai_task_guide_imgcheck', 'userid', 0, ['userid' => $userid, 'cmid' => $cmid]);
        $DB->set_field('local_ai_task_guide_imgcheck', 'revalidatedby', null, ['revalidatedby' => $userid, 'cmid' => $cmid]);
        $DB->set_field('local_ai_task_guide_imgcheck', 'usermodified', 0, ['usermodified' => $userid, 'cmid' => $cmid]);

        $transaction->allow_commit();
    }

    /**
     * Remove the plugin data that belongs to a person: their Aufgabenchats samt
     * Nachrichten. Bildverständnis-Checks triggered by this person are anonymized
     * rather than deleted, because they belong to the activity, not the person.
     * The activities themselves stay untouched.
     *
     * @param int $userid The user id.
     * @return void
     */
    public static function delete_for_user(int $userid): void {
        global $DB;

        $transaction = $DB->start_delegated_transaction();

        $conversations = $DB->get_records('local_ai_task_guide_conv', ['userid' => $userid], '', 'id, cmid');
        foreach ($conversations as $conversation) {
            $messageids = $DB->get_fieldset_select(
                'local_ai_task_guide_msg',
                'id',
                'conversationid = :conversationid',
                ['conversationid' => $conversation->id]
            );
            anhangablage::delete_for_messages((int) $conversation->cmid, $messageids);
        }

        $convids = array_map('intval', array_keys($conversations));
        if (!empty($convids)) {
            [$insql, $inparams] = $DB->get_in_or_equal($convids, SQL_PARAMS_NAMED);
            $DB->delete_records_select('local_ai_task_guide_msg', "conversationid {$insql}", $inparams);
        }
        $DB->delete_records('local_ai_task_guide_conv', ['userid' => $userid]);

        $DB->set_field('local_ai_task_guide_imgcheck', 'userid', 0, ['userid' => $userid]);
        $DB->set_field('local_ai_task_guide_imgcheck', 'revalidatedby', null, ['revalidatedby' => $userid]);
        $DB->set_field('local_ai_task_guide_imgcheck', 'usermodified', 0, ['usermodified' => $userid]);

        $transaction->allow_commit();
    }

    /**
     * Return the Bildverständnis-Check records that a person triggered in one activity.
     *
     * Read-only exit point for the Privacy provider export: gives the provider all
     * image-check data for this person in this activity without it writing its own SQL.
     *
     * @param int $userid The user id.
     * @param int $cmid   The course module id of the activity.
     * @return \stdClass[] Image-check records, one per row; empty array if none exist.
     */
    public static function get_imagechecks_for_user_in_activity(int $userid, int $cmid): array {
        global $DB;

        return array_values($DB->get_records('local_ai_task_guide_imgcheck', ['cmid' => $cmid, 'userid' => $userid]));
    }

    /**
     * Return the SQL queries (as [sql, params] pairs) that identify all module contexts
     * containing plugin data for the given user.
     *
     * Centralises plugin table knowledge for the Privacy provider's context-finding
     * step (Issue #180): the provider calls these SQL pieces via contextlist::add_from_sql()
     * without knowing which tables hold the data.
     *
     * Covers both the conversation table (chats) and the image-check table
     * (as triggering teacher or revalidating person).
     *
     * @param int $userid The user id.
     * @return array[] Array of [sql, params] pairs, each suitable for contextlist::add_from_sql().
     */
    public static function get_context_sql_for_user(int $userid): array {
        return [
            [
                "SELECT c.id
                   FROM {context} c
             INNER JOIN {local_ai_task_guide_conv} conv ON conv.cmid = c.instanceid
                  WHERE c.contextlevel = :contextlevel
                        AND conv.userid = :userid",
                ['contextlevel' => CONTEXT_MODULE, 'userid' => $userid],
            ],
            [
                "SELECT c.id
                   FROM {context} c
             INNER JOIN {local_ai_task_guide_imgcheck} ic ON ic.cmid = c.instanceid
                  WHERE c.contextlevel = :contextlevel
                        AND (ic.userid = :userid OR ic.revalidatedby = :revalidatedby)",
                ['contextlevel' => CONTEXT_MODULE, 'userid' => $userid, 'revalidatedby' => $userid],
            ],
        ];
    }

    /**
     * Return the SQL queries (as [userid_field, sql, params] triples) that identify all
     * users with plugin data in the given module context.
     *
     * Centralises plugin table knowledge for the Privacy provider's user-finding step
     * (Issue #180): the provider calls these SQL pieces via userlist::add_from_sql()
     * without knowing which tables hold the data.
     *
     * Covers chatting students (conv table) and the triggering/revalidating persons
     * (imgcheck table).
     *
     * @param \context_module $context The module context to search.
     * @return array[] Array of [field, sql, params] triples, each suitable for userlist::add_from_sql().
     */
    public static function get_user_sql_in_context(\context_module $context): array {
        $params = ['contextlevel' => CONTEXT_MODULE, 'contextid' => $context->id];
        return [
            [
                'userid',
                "SELECT conv.userid
                   FROM {local_ai_task_guide_conv} conv
             INNER JOIN {context} c ON c.instanceid = conv.cmid
                  WHERE c.contextlevel = :contextlevel
                        AND c.id = :contextid",
                $params,
            ],
            [
                'userid',
                "SELECT ic.userid
                   FROM {local_ai_task_guide_imgcheck} ic
             INNER JOIN {context} c ON c.instanceid = ic.cmid
                  WHERE c.contextlevel = :contextlevel
                        AND c.id = :contextid",
                $params,
            ],
            [
                'userid',
                "SELECT ic.revalidatedby AS userid
                   FROM {local_ai_task_guide_imgcheck} ic
             INNER JOIN {context} c ON c.instanceid = ic.cmid
                  WHERE c.contextlevel = :contextlevel
                        AND c.id = :contextid
                        AND ic.revalidatedby IS NOT NULL",
                $params,
            ],
        ];
    }
}
