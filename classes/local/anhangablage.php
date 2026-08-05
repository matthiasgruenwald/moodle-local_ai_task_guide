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
 * Anhangablage: stores new chat attachments in the Moodle File API and reads
 * them back as data URIs (Issue #114).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use context_module;
use local_ai_task_guide\message;
use moodle_exception;
use stored_file;

/**
 * anhangablage: the single module that stores a new Aufgabenchat attachment as a
 * Moodle file and hands it back out as a `data:` URI again.
 *
 * New attachments arrive as a `data:<mimetype>;base64,...` URI (the format
 * `local_ai_manager` expects at the AI interface — that interface is unchanged)
 * and are stored as a real file in the plugin's own component and file area, in
 * the module context of the activity, so uninstalling the plugin removes the
 * files too. Reading reverses this: for a message the module returns the `data:`
 * URI again, bit-identical, so the chat display and the AI path keep working
 * without change. Legacy attachments still stored in the message TEXT column are
 * read straight from that column — two read paths coexist deliberately until
 * Issue #115 resolves them.
 *
 * The existing attachment rule (at most one attachment per message, allowed kinds
 * per Upload-Modus, maximum decodable size and allowed mimetypes) does NOT live
 * here — it stays in {@see attachment_policy} and the {@see message} persistent.
 * This module only stores and serves the bytes.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class anhangablage {
    /** The plugin component the files belong to. */
    public const COMPONENT = 'local_ai_task_guide';

    /** The file area holding the Aufgabenchat attachments. */
    public const FILEAREA = 'attachment';

    /**
     * Store an attachment data URI as a file belonging to a message.
     *
     * Idempotent: any file already stored for the message is replaced, so storing
     * twice never leaves two files behind.
     *
     * @param string $datauri The attachment as a `data:<mimetype>;base64,...` URI.
     * @param context_module $context The module context of the message's activity.
     * @param int $messageid The message id the file belongs to (used as the file item id).
     * @return void
     * @throws moodle_exception When the data URI is malformed or its payload is not valid base64.
     */
    public static function store(string $datauri, context_module $context, int $messageid): void {
        if (!preg_match('/^data:([^;,]+);base64,(.*)$/s', $datauri, $matches)) {
            throw new moodle_exception('error_invalidattachment', 'local_ai_task_guide');
        }
        $content = base64_decode($matches[2], true);
        if ($content === false) {
            throw new moodle_exception('error_invalidattachment', 'local_ai_task_guide');
        }

        $mimetype = $matches[1];
        $extension = mimeinfo('extension', $mimetype);
        if ($extension === '' || $extension === null) {
            $extension = 'bin';
        }

        $fs = get_file_storage();
        $fs->delete_area_files($context->id, self::COMPONENT, self::FILEAREA, $messageid);
        $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => self::COMPONENT,
            'filearea' => self::FILEAREA,
            'itemid' => $messageid,
            'filepath' => '/',
            'filename' => 'attachment.' . $extension,
            'mimetype' => $mimetype,
        ], $content);
    }

    /**
     * Return the attachment of a message as a `data:` URI.
     *
     * Single read path (Issue #115): the attachment is reconstructed from the stored
     * file in the Anhangablage. The legacy TEXT column is no longer consulted — the
     * migration moved every valid Bestandsanhang into the filepool and emptied the
     * column. A message without any attachment yields an empty string.
     *
     * @param message $message The message whose attachment is requested.
     * @return string The attachment data URI, or '' when the message has none.
     */
    public static function data_uri_for_message(message $message): string {
        if ((string) $message->get('attachmenttype') === '') {
            return '';
        }

        $file = self::file_for_message($message);
        if ($file === null) {
            return '';
        }

        return 'data:' . $file->get_mimetype() . ';base64,' . base64_encode($file->get_content());
    }

    /**
     * Migrate legacy Bestandsanhaenge from the message TEXT column into the filepool.
     *
     * Upgrade step (Issue #115): for every message whose attachment column is filled,
     * a file is created in the Anhangablage and the column is emptied, so afterwards
     * exactly one storage location and one read path remain. The work runs in batches
     * and reports progress through the Moodle upgrade output (mtrace), so an upgrade
     * over several thousand attachments visibly advances instead of looking stuck.
     * A row whose column content is not a valid data URI (or whose activity context is
     * gone) is skipped and counted rather than aborting the upgrade — one broken record
     * must not block a whole school installation; its column is left untouched so the
     * raw bytes are not destroyed. The column itself is NOT dropped here — it stays in
     * the schema (empty) to keep a way back; dropping it is a later, separate step.
     *
     * @param int $batchsize Number of rows processed per batch (and per progress line).
     * @return array{migrated: int, skipped: int} How many rows were migrated and skipped.
     */
    public static function migrate_legacy_attachments(int $batchsize = 200): array {
        global $DB, $CFG;
        require_once($CFG->libdir . '/upgradelib.php');

        $migrated = 0;
        $skipped = 0;
        $lastid = 0;

        do {
            \upgrade_set_timeout(60);

            $sql = "SELECT m.id, m.attachment, c.cmid
                      FROM {local_ai_task_guide_msg} m
                      JOIN {local_ai_task_guide_conv} c ON c.id = m.conversationid
                     WHERE " . $DB->sql_isnotempty('local_ai_task_guide_msg', 'm.attachment', true, true) . "
                           AND m.id > :lastid
                  ORDER BY m.id ASC";
            $batch = $DB->get_records_sql($sql, ['lastid' => $lastid], 0, $batchsize);

            foreach ($batch as $record) {
                $lastid = (int) $record->id;
                $context = context_module::instance((int) $record->cmid, IGNORE_MISSING);

                // A row that cannot be migrated (its activity context is gone, or the
                // column content is not a valid data URI) is skipped and counted, never
                // fatal — its column stays untouched so the raw bytes are preserved.
                if ($context === false) {
                    $skipped++;
                    continue;
                }

                try {
                    self::store((string) $record->attachment, $context, (int) $record->id);
                } catch (\Throwable $e) {
                    $skipped++;
                    continue;
                }

                $DB->set_field('local_ai_task_guide_msg', 'attachment', '', ['id' => $record->id]);
                $migrated++;
            }

            if (!empty($batch)) {
                \mtrace("Anhangablage-Migration: $migrated migriert, $skipped uebersprungen (letzte Nachricht-ID $lastid) ...");
            }
        } while (count($batch) === $batchsize);

        return ['migrated' => $migrated, 'skipped' => $skipped];
    }

    /**
     * Whether a user may access a message's stored attachment file.
     *
     * The same rule as the chat display, no second access channel: the person the
     * conversation belongs to, or a teacher holding the right to see student chats
     * (`viewstudentchats`) in the file's own activity context. The message must
     * actually belong to the given context, so an item id from another activity
     * cannot be served under a context the requester happens to have access to.
     *
     * @param int $messageid The message id (the file item id).
     * @param context_module $context The module context the file is served from.
     * @param int $userid The user requesting access.
     * @return bool True if the user may access the file.
     */
    public static function can_access_message(int $messageid, context_module $context, int $userid): bool {
        global $DB;

        $conversationid = $DB->get_field('local_ai_task_guide_msg', 'conversationid', ['id' => $messageid]);
        if ($conversationid === false) {
            return false;
        }

        $conversation = $DB->get_record('local_ai_task_guide_conv', ['id' => $conversationid], 'cmid, userid');
        if ($conversation === false) {
            return false;
        }

        if ((int) $conversation->cmid !== (int) $context->instanceid) {
            return false;
        }

        if ((int) $conversation->userid === $userid) {
            return true;
        }

        return has_capability('local/ai_task_guide:viewstudentchats', $context, $userid);
    }

    /**
     * Remove every attachment file of an activity.
     *
     * Idempotent: a second call on an already empty area is a no-op, and a missing
     * context (the activity is already gone) is silently ignored.
     *
     * @param int $cmid The course module id of the activity.
     * @return void
     */
    public static function delete_for_activity(int $cmid): void {
        $context = context_module::instance($cmid, IGNORE_MISSING);
        if ($context === false) {
            return;
        }

        get_file_storage()->delete_area_files($context->id, self::COMPONENT, self::FILEAREA);
    }

    /**
     * Remove the attachment files of specific messages within an activity.
     *
     * Used by the Datenbestand on person deletion, where the activity contexts
     * stay alive and only the person's own message files must go. Idempotent.
     *
     * @param int $cmid The course module id of the activity the messages belong to.
     * @param int[] $messageids The message ids whose files are removed.
     * @return void
     */
    public static function delete_for_messages(int $cmid, array $messageids): void {
        if (empty($messageids)) {
            return;
        }

        $context = context_module::instance($cmid, IGNORE_MISSING);
        if ($context === false) {
            return;
        }

        $fs = get_file_storage();
        foreach ($messageids as $messageid) {
            $fs->delete_area_files($context->id, self::COMPONENT, self::FILEAREA, (int) $messageid);
        }
    }

    /**
     * Load the stored attachment file of a message, if any.
     *
     * @param message $message The message.
     * @return stored_file|null The file, or null when none is stored (or the activity is gone).
     */
    private static function file_for_message(message $message): ?stored_file {
        global $DB;

        $cmid = $DB->get_field('local_ai_task_guide_conv', 'cmid', ['id' => $message->get('conversationid')]);
        if ($cmid === false) {
            return null;
        }

        $context = context_module::instance((int) $cmid, IGNORE_MISSING);
        if ($context === false) {
            return null;
        }

        $files = get_file_storage()->get_area_files(
            $context->id,
            self::COMPONENT,
            self::FILEAREA,
            (int) $message->get('id'),
            'id',
            false
        );
        $file = reset($files);

        return $file === false ? null : $file;
    }
}
