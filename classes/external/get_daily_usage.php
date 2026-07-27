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
 * External function: get today's student message count and configured daily limit.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\external;

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_ai_task_guide\message;

/**
 * get_daily_usage: count a student's own messages sent today across all activities.
 *
 * Counts rows in local_ai_task_guide_msg where sender = 'student' that belong to
 * conversations of the current user and were created since midnight today (user
 * timezone). Returns the configured daily limit alongside the count so the caller
 * does not need a separate settings lookup.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_daily_usage extends external_api {
    /**
     * No parameters — the user is always the current session user.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Return today's student message count and the configured daily limit.
     *
     * @return array {used: int, limit: int}
     */
    public static function execute(): array {
        global $DB, $USER;

        self::validate_context(context_system::instance());
        require_login();

        $midnight = usergetmidnight(time());
        $limit = (int) (get_config('local_ai_task_guide', 'daily_limit') ?: 10);

        $used = (int) $DB->count_records_sql(
            "SELECT COUNT(*)
               FROM {local_ai_task_guide_msg} m
               JOIN {local_ai_task_guide_conv} c ON c.id = m.conversationid
              WHERE c.userid = :userid
                AND m.sender = :sender
                AND m.timecreated >= :midnight",
            ['userid' => $USER->id, 'sender' => message::SENDER_STUDENT, 'midnight' => $midnight]
        );

        return ['used' => $used, 'limit' => $limit];
    }

    /**
     * Describes the return structure.
     *
     * @return external_single_structure the structure containing used/limit counters
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'used' => new external_value(PARAM_INT, 'Number of student messages sent today'),
            'limit' => new external_value(PARAM_INT, 'Configured daily message limit'),
        ]);
    }
}
