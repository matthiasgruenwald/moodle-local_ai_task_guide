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
 * Kurseinstellung persistent: per-course Aufgabenchatbot enable/disable setting.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

use core\persistent;
use lang_string;

defined('MOODLE_INTERNAL') || die();

/**
 * kurseinstellung: whether the Aufgabenchatbot navigation/widgets appear in a course.
 *
 * Opt-in per course (issue #23) to avoid Ueberfrachtung of activities in courses
 * that do not use local_ai_task_guide. Courses without a record default to
 * disabled — see {@see is_enabled_for_course()}.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class kurseinstellung extends persistent {

    /** Table name for the persistent. */
    const TABLE = 'local_ai_task_guide_course';

    /**
     * Return the definition of the properties of this model.
     *
     * @return array
     */
    protected static function define_properties() {
        return [
            'courseid' => [
                'type' => PARAM_INT,
            ],
            'enabled' => [
                'type' => PARAM_BOOL,
                'default' => false,
            ],
        ];
    }

    /**
     * Validate the course id.
     *
     * @param int $value The course id.
     * @return bool|lang_string True if valid, a lang_string describing the problem otherwise.
     */
    protected function validate_courseid($value) {
        if ((int) $value <= 0) {
            return new lang_string('error_invalidcourseid', 'local_ai_task_guide');
        }

        return true;
    }

    /**
     * Whether the Aufgabenchatbot is enabled for the given course.
     *
     * Courses without a record default to disabled — opt-in (issue #23).
     *
     * @param int $courseid The course id.
     * @return bool
     */
    public static function is_enabled_for_course(int $courseid): bool {
        $record = self::get_record(['courseid' => $courseid]);

        return $record !== false && $record->get('enabled');
    }

    /**
     * Enable or disable the Aufgabenchatbot for the given course.
     *
     * @param int $courseid The course id.
     * @param bool $enabled Whether the Aufgabenchatbot should be enabled.
     * @return self
     */
    public static function set_enabled_for_course(int $courseid, bool $enabled): self {
        $record = self::get_record(['courseid' => $courseid]);
        if ($record === false) {
            $record = new self(0, (object) ['courseid' => $courseid, 'enabled' => $enabled]);
        } else {
            $record->set('enabled', $enabled);
        }
        $record->save();

        return $record;
    }

    /**
     * Enable the Aufgabenchatbot for existing courses with at least one Aufgabenprofil.
     *
     * Upgrade migration (issue #23): produktiv genutzte Kurse (>=1
     * Aufgabenprofil-Datensatz) sollen ihre Navigations-Eintraege nicht
     * ploetzlich verlieren. Courses without an Aufgabenprofil keep the
     * opt-in default (disabled). Does not override a setting that was
     * already explicitly configured.
     */
    public static function migrate_existing_courses_with_profiles(): void {
        global $DB;

        $courseids = $DB->get_fieldset_sql(
            'SELECT DISTINCT cm.course
               FROM {local_ai_task_guide_profile} p
               JOIN {course_modules} cm ON cm.id = p.cmid'
        );

        foreach ($courseids as $courseid) {
            if (self::get_record(['courseid' => (int) $courseid]) === false) {
                self::set_enabled_for_course((int) $courseid, true);
            }
        }
    }
}
