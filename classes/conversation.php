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
 * Conversation persistent: the Aufgabenbot conversation store, separate from block_ai_chat.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

use core\persistent;

defined('MOODLE_INTERNAL') || die();

/**
 * Conversation: one Aufgabenbot conversation per student and activity.
 *
 * Eigenstaendiger Conversation-Store, fachlich getrennt vom allgemeinen Kursbot
 * (block_ai_chat) — siehe PRD Implementation Decisions ("The Aufgabenbot has its
 * own multimodal conversation store") und CONTEXT.md "Aufgabenbot". V1 ist
 * textbasiert: genau eine Conversation pro (cmid, userid), kein Threading.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class conversation extends persistent {

    /** Table name for the persistent. */
    const TABLE = 'local_ai_task_guide_conv';

    /**
     * Return the definition of the properties of this model.
     *
     * @return array
     */
    protected static function define_properties() {
        return [
            'cmid' => [
                'type' => PARAM_INT,
            ],
            'userid' => [
                'type' => PARAM_INT,
            ],
        ];
    }

    /**
     * Find the Aufgabenbot conversation for a given activity and student, if one exists.
     *
     * @param int $cmid The course module id.
     * @param int $userid The student's user id.
     * @return self|null The conversation, or null if none exists yet.
     */
    public static function get_for_cmid_and_user(int $cmid, int $userid): ?self {
        $conversation = self::get_record(['cmid' => $cmid, 'userid' => $userid]);

        return $conversation === false ? null : $conversation;
    }

    /**
     * Find the Aufgabenbot conversation for a given activity and student, creating it if necessary.
     *
     * @param int $cmid The course module id.
     * @param int $userid The student's user id.
     * @return self The existing or newly created conversation.
     */
    public static function get_or_create_for_cmid_and_user(int $cmid, int $userid): self {
        $conversation = self::get_for_cmid_and_user($cmid, $userid);
        if ($conversation !== null) {
            return $conversation;
        }

        $conversation = new self(0, (object) ['cmid' => $cmid, 'userid' => $userid]);
        $conversation->create();

        return $conversation;
    }
}
