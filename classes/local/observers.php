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
 * Event observers: wire the Moodle core deletion events to the Datenbestand (Issue #112).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use core\event\course_deleted;
use core\event\course_module_deleted;
use core\event\user_deleted;
use core_course\hook\before_course_deleted;

/**
 * observers: thin adapters from the Moodle deletion events to the Datenbestand.
 *
 * The Datenbestand ({@see datenbestand}) is the only module that knows which data
 * belongs to an activity, a course or a person; these observers merely translate
 * the three Moodle core deletion events into its three entry points.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observers {
    /**
     * A course module (activity) was deleted: remove that activity's plugin data.
     *
     * @param course_module_deleted $event The event.
     * @return void
     */
    public static function course_module_deleted(course_module_deleted $event): void {
        datenbestand::delete_for_activity((int) $event->contextinstanceid);
    }

    /**
     * A course is about to be deleted: remove its activity data and Kurseinstellung.
     *
     * Runs while the course structure still exists, so the activities can still be
     * enumerated. Moodle's course_deleted event fires only after the course modules
     * have already been purged (and without per-module course_module_deleted events),
     * which would make the activity data unreachable — so the cleanup happens here.
     *
     * @param before_course_deleted $hook The hook object.
     * @return void
     */
    public static function before_course_deleted(before_course_deleted $hook): void {
        datenbestand::delete_for_course((int) $hook->course->id);
    }

    /**
     * A course was deleted: remove the Kurseinstellung and any remaining activity data.
     *
     * Idempotent counterpart to {@see before_course_deleted()}; by the time this
     * fires the activities are already cleaned, leaving the Kurseinstellung.
     *
     * @param course_deleted $event The event.
     * @return void
     */
    public static function course_deleted(course_deleted $event): void {
        datenbestand::delete_for_course((int) $event->courseid);
    }

    /**
     * A user account was deleted: remove their conversations and anonymize their checks.
     *
     * @param user_deleted $event The event.
     * @return void
     */
    public static function user_deleted(user_deleted $event): void {
        datenbestand::delete_for_user((int) $event->objectid);
    }
}
