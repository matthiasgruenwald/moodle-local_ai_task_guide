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
 * Groups an activity's Aufgabenbot conversations by student for the Aufgabenchatbot-Dashboard.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\conversation;
use local_ai_task_guide\message;
use stdClass;

/**
 * schuelerchat_overview: pure resolution of "Schuelerchats gruppiert nach Schueler".
 *
 * Deliberately a deep, narrowly-scoped module (PRD Testing Decisions: "prefer
 * deep, testable modules") so the grouping can be unit-tested without rendering
 * or capability plumbing — those concerns belong to the Aufgabenchatbot-Dashboard
 * page and its renderer (Issue #6 acceptance criterion: "Lehrkraft mit viewstudentchats
 * sieht Schuelerchats gruppiert nach Schueler inkl. aller Nachrichtentypen").
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schuelerchat_overview {

    /**
     * Sort key: student first name.
     */
    public const SORTBY_FIRSTNAME = 'firstname';

    /**
     * Sort key: student last name.
     */
    public const SORTBY_LASTNAME = 'lastname';

    /**
     * Sort key: timestamp of the conversation's most recent message.
     */
    public const SORTBY_LASTACTIVITY = 'lastactivity';

    /**
     * Sort direction: ascending.
     */
    public const SORTDIR_ASC = 'asc';

    /**
     * Sort direction: descending.
     */
    public const SORTDIR_DESC = 'desc';

    /**
     * Resolve all Schuelerchats of an activity, grouped by student.
     *
     * Each group bundles the student's user record, their (one and only,
     * {@see conversation}'s `cmiduser` unique key) Aufgabenbot conversation for
     * this activity, its messages in chronological order — text, image and
     * PDF-as-image alike, since {@see message::get_for_conversation()} does not
     * distinguish by attachment type — plus the two pieces of sidebar metadata
     * Issue #55 needs: `lastactivity` (the timestamp of the conversation's most
     * recent message, any sender — deliberately *not*
     * {@see conversation}'s `timemodified`, which Moodle's persistent base class
     * never updates after creation) and `studentmessagecount` (messages sent by
     * the student only, excluding bot replies). Groups are ordered by
     * `$sortby`/`$sortdir` (Issue #56), defaulting to Issue #55's "letzte
     * Aktivität absteigend". Deleted users are skipped: their chats remain
     * stored (nothing is deleted), but there is no one left to group them under
     * in a teacher-facing overview.
     *
     * @param int $cmid The course module id of the activity.
     * @param string $sortby One of the `SORTBY_*` constants.
     * @param string $sortdir One of the `SORTDIR_*` constants.
     * @return stdClass[] Groups as `{user, conversation, messages, lastactivity, studentmessagecount}`,
     *                    ordered by `$sortby`/`$sortdir`; empty array if nobody has chatted yet.
     */
    public static function for_cmid(
        int $cmid,
        string $sortby = self::SORTBY_LASTACTIVITY,
        string $sortdir = self::SORTDIR_DESC
    ): array {
        $conversations = conversation::get_records(['cmid' => $cmid]);

        $groups = [];
        foreach ($conversations as $conversation) {
            $user = \core_user::get_user((int) $conversation->get('userid'));
            if ($user === false || (bool) $user->deleted) {
                continue;
            }

            $messages = message::get_for_conversation((int) $conversation->get('id'));
            if (empty($messages)) {
                continue;
            }

            $laststudentmessage = array_filter($messages, fn(message $m) => $m->get('sender') === message::SENDER_STUDENT);

            $groups[] = (object) [
                'user' => $user,
                'conversation' => $conversation,
                'messages' => $messages,
                'lastactivity' => (int) end($messages)->get('timecreated'),
                'studentmessagecount' => count($laststudentmessage),
            ];
        }

        return self::sort_groups($groups, $sortby, $sortdir);
    }

    /**
     * Sort groups by a sort key + direction (Issue #56).
     *
     * Names are sorted with {@see core_collator::asort()} (locale-aware,
     * consistent with Moodle's own user-list sorting) rather than `usort()`
     * with `strcmp()` — `core_collator` exposes no `compare()`, only
     * collection-sorting helpers, so the sort key is extracted into its own
     * array, sorted with its original `$groups` indexes preserved, and that
     * order is then applied back to `$groups`. `lastactivity` is a plain
     * integer comparison via `usort()`, ascending or descending.
     *
     * @param stdClass[] $groups
     * @param string $sortby One of the `SORTBY_*` constants.
     * @param string $sortdir One of the `SORTDIR_*` constants.
     * @return stdClass[] `$groups` reordered by `$sortby`/`$sortdir`.
     */
    private static function sort_groups(array $groups, string $sortby, string $sortdir): array {
        if ($sortby === self::SORTBY_LASTACTIVITY) {
            $direction = $sortdir === self::SORTDIR_DESC ? -1 : 1;
            usort($groups, fn(stdClass $a, stdClass $b) => $direction * ($a->lastactivity - $b->lastactivity));

            return $groups;
        }

        $property = $sortby === self::SORTBY_FIRSTNAME ? 'firstname' : 'lastname';
        $keys = array_map(fn(stdClass $group) => $group->user->{$property}, $groups);

        \core_collator::asort($keys);
        if ($sortdir === self::SORTDIR_DESC) {
            $keys = array_reverse($keys, true);
        }

        return array_values(array_map(fn(int $index) => $groups[$index], array_keys($keys)));
    }
}
