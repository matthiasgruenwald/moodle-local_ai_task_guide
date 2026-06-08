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
 * Message persistent: a single text message inside an Aufgabenbot conversation.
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
 * Message: one text message in an Aufgabenbot conversation, sent by student or bot.
 *
 * V1 is bewusst textbasiert (PRD: "Bewusst textbasiert in diesem Slice — Bilder/
 * Multimodalitaet folgen in #4/#5"). The 'message' column stores plain text;
 * attachment columns are intentionally absent here and will be added when #4/#5
 * introduce multimodal messages, to avoid speculative schema (YAGNI).
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class message extends persistent {

    /** Table name for the persistent. */
    const TABLE = 'local_ai_task_guide_msg';

    /** Sender: the student using the Aufgabenbot. */
    const SENDER_STUDENT = 'student';

    /** Sender: the Aufgabenbot itself (AI response). */
    const SENDER_BOT = 'bot';

    /** Maximum length of a student message in characters (defense in depth on top of client-side validation). */
    const MAX_MESSAGE_LENGTH = 4000;

    /**
     * Return the list of valid sender values.
     *
     * @return string[]
     */
    public static function get_sender_options(): array {
        return [self::SENDER_STUDENT, self::SENDER_BOT];
    }

    /**
     * Return the definition of the properties of this model.
     *
     * @return array
     */
    protected static function define_properties() {
        return [
            'conversationid' => [
                'type' => PARAM_INT,
            ],
            'sender' => [
                'type' => PARAM_ALPHA,
            ],
            'message' => [
                'type' => PARAM_RAW,
            ],
        ];
    }

    /**
     * Validate the sender.
     *
     * @param string $value The sender value to validate.
     * @return bool|lang_string True if valid, a lang_string describing the problem otherwise.
     */
    protected function validate_sender($value) {
        if (!in_array($value, self::get_sender_options(), true)) {
            return new lang_string('error_invalidsender', 'local_ai_task_guide');
        }

        return true;
    }

    /**
     * Validate the message text.
     *
     * Defense-in-depth: the external function and the AMD module already enforce
     * non-empty and length limits, but the persistent must not silently accept
     * invalid data reaching it through other paths.
     *
     * @param string $value The message text to validate.
     * @return bool|lang_string True if valid, a lang_string describing the problem otherwise.
     */
    protected function validate_message($value) {
        if (trim((string) $value) === '') {
            return new lang_string('aufgabenbot_emptymessage', 'local_ai_task_guide');
        }

        if (\core_text::strlen((string) $value) > self::MAX_MESSAGE_LENGTH) {
            return new lang_string('aufgabenbot_messagetoolong', 'local_ai_task_guide', self::MAX_MESSAGE_LENGTH);
        }

        return true;
    }

    /**
     * Return all messages of a conversation, ordered chronologically.
     *
     * @param int $conversationid The conversation id.
     * @return self[] The messages, oldest first.
     */
    public static function get_for_conversation(int $conversationid): array {
        return self::get_records(['conversationid' => $conversationid], 'timecreated', 'ASC');
    }
}
