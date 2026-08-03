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
 * Message-limit model: the single count of today's student messages plus the daily limit default.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

/**
 * message_limit: canonical model for the Aufgabenchat daily message limit.
 *
 * The one place that counts today's student messages (user dimension, midnight
 * boundary in the user's timezone) and knows the limit default including its
 * fallback constant (issue #143, spec #138 Slice D). The Aufgabenbot widget,
 * the start-state webservice and the daily-usage webservice consume this model
 * so all three always report the same numbers. The midnight boundary reads the
 * injected Moodle clock ({@see \core\clock}), so the counting is deterministic
 * in tests (issue #147).
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class message_limit {
    /**
     * Fallback daily limit, used when the admin setting is unset or empty.
     * Mirrors the default of the local_ai_task_guide/daily_limit setting.
     */
    const FALLBACK_LIMIT = 10;

    /**
     * Return today's usage of the given user alongside the configured daily limit.
     *
     * Counts rows in local_ai_task_guide_msg where sender = 'student' that belong
     * to conversations of the user and were created since midnight today (user
     * timezone). The limit is the configured admin setting, falling back to
     * {@see FALLBACK_LIMIT} when the setting is unset or empty.
     *
     * @param int $userid The Moodle user id whose messages are counted.
     * @return array{used: int, limit: int} Today's student message count and the daily limit.
     */
    public static function get_usage(int $userid): array {
        global $DB;

        $midnight = usergetmidnight(\core\di::get(\core\clock::class)->time());

        return [
            'used' => (int) $DB->count_records_sql(
                "SELECT COUNT(*)
                   FROM {local_ai_task_guide_msg} m
                   JOIN {local_ai_task_guide_conv} c ON c.id = m.conversationid
                  WHERE c.userid = :userid
                    AND m.sender = :sender
                    AND m.timecreated >= :midnight",
                ['userid' => $userid, 'sender' => message::SENDER_STUDENT, 'midnight' => $midnight]
            ),
            'limit' => (int) (get_config('local_ai_task_guide', 'daily_limit') ?: self::FALLBACK_LIMIT),
        ];
    }
}
