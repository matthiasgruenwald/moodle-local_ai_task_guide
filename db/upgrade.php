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
 * Upgrade steps for local_ai_task_guide.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Run the upgrade steps for local_ai_task_guide.
 *
 * @param int $oldversion The version we are upgrading from.
 * @return bool Always true on success.
 */
function xmldb_local_ai_task_guide_upgrade(int $oldversion): bool {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026060705) {
        $table = new xmldb_table('local_ai_task_guide_msg');

        $attachment = new xmldb_field('attachment', XMLDB_TYPE_TEXT, null, null, null, null, null, 'message');
        if (!$dbman->field_exists($table, $attachment)) {
            $dbman->add_field($table, $attachment);
        }

        $attachmenttype = new xmldb_field('attachmenttype', XMLDB_TYPE_CHAR, '20', null, null, null, null, 'attachment');
        if (!$dbman->field_exists($table, $attachmenttype)) {
            $dbman->add_field($table, $attachmenttype);
        }

        upgrade_plugin_savepoint(true, 2026060705, 'local', 'ai_task_guide');
    }

    if ($oldversion < 2026060706) {
        $table = new xmldb_table('local_ai_task_guide_summary');

        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('content', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('cmid', XMLDB_KEY_FOREIGN_UNIQUE, ['cmid'], 'course_modules', ['id']);
            $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026060706, 'local', 'ai_task_guide');
    }

    if ($oldversion < 2026060707) {
        $table = new xmldb_table('local_ai_task_guide_profile');

        $locked = new xmldb_field('locked', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'mathmode');
        if (!$dbman->field_exists($table, $locked)) {
            $dbman->add_field($table, $locked);
        }

        $lockeduntil = new xmldb_field('lockeduntil', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'locked');
        if (!$dbman->field_exists($table, $lockeduntil)) {
            $dbman->add_field($table, $lockeduntil);
        }

        upgrade_plugin_savepoint(true, 2026060707, 'local', 'ai_task_guide');
    }

    if ($oldversion < 2026061500) {
        $table = new xmldb_table('local_ai_task_guide_course');

        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('enabled', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('courseid', XMLDB_KEY_FOREIGN_UNIQUE, ['courseid'], 'course', ['id']);
            $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

            $dbman->create_table($table);
        }

        // Bestandskurse mit >=1 Aufgabenprofil-Datensatz: Aufgabenchatbot bleibt
        // aktiviert, alle uebrigen Kurse bleiben beim Opt-in-Default (Issue #23).
        \local_ai_task_guide\kurseinstellung::migrate_existing_courses_with_profiles();

        upgrade_plugin_savepoint(true, 2026061500, 'local', 'ai_task_guide');
    }

    if ($oldversion < 2026070400) {
        $table = new xmldb_table('local_ai_task_guide_profile');

        $summaryfocus = new xmldb_field('summaryfocus', XMLDB_TYPE_TEXT, null, null, null, null, null, 'opener');
        if (!$dbman->field_exists($table, $summaryfocus)) {
            $dbman->add_field($table, $summaryfocus);
        }

        upgrade_plugin_savepoint(true, 2026070400, 'local', 'ai_task_guide');
    }

    if ($oldversion < 2026070401) {
        $table = new xmldb_table('local_ai_task_guide_summary');

        // TEXT columns cannot carry a DB-level DEFAULT, so a NOT NULL text field
        // must be added nullable, backfilled, then locked to NOT NULL — otherwise
        // adding it to a non-empty table fails (Moodle DDL requirement).
        $focus = new xmldb_field('focus', XMLDB_TYPE_TEXT, null, null, null, null, null, 'content');
        if (!$dbman->field_exists($table, $focus)) {
            $dbman->add_field($table, $focus);
            $DB->set_field('local_ai_task_guide_summary', 'focus', '', []);

            $focus = new xmldb_field('focus', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null, 'content');
            $dbman->change_field_notnull($table, $focus);
        }

        upgrade_plugin_savepoint(true, 2026070401, 'local', 'ai_task_guide');
    }

    if ($oldversion < 2026072400) {
        $table = new xmldb_table('local_ai_task_guide_profile');

        $mathmode = new xmldb_field('mathmode');
        if ($dbman->field_exists($table, $mathmode)) {
            $dbman->drop_field($table, $mathmode);
        }

        upgrade_plugin_savepoint(true, 2026072400, 'local', 'ai_task_guide');
    }

    if ($oldversion < 2026072500) {
        $table = new xmldb_table('local_ai_task_guide_imgcheck');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('texthash', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
            $table->add_field('imghashes', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('contexthash', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
            $table->add_field('diagnosis', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('suggestions', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'current');
            $table->add_field('revalidatedby', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('revalidatedtime', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('revalidatenote', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('cmid', XMLDB_KEY_FOREIGN, ['cmid'], 'course_modules', ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);
            $table->add_key('revalidatedby', XMLDB_KEY_FOREIGN, ['revalidatedby'], 'user', ['id']);
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026072500, 'local', 'ai_task_guide');
    }

    if ($oldversion < 2026073003) {
        // Issue #115: Bestandsanhaenge aus der TEXT-Spalte in die Anhangablage
        // (Moodle File API) umziehen und die Spalte leeren — danach gibt es genau
        // einen Speicherort und einen Lesepfad. Die Spalte bleibt (leer) erhalten.
        \local_ai_task_guide\local\anhangablage::migrate_legacy_attachments();

        upgrade_plugin_savepoint(true, 2026073003, 'local', 'ai_task_guide');
    }

    return true;
}
