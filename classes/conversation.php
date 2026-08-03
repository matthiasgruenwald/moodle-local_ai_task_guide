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

use context_module;
use core\persistent;
use local_ai_task_guide\local\anhangablage;

/**
 * Conversation: one Aufgabenbot conversation per student and activity.
 *
 * Eigenstaendiger Conversation-Store, fachlich getrennt vom allgemeinen Kursbot
 * (block_ai_chat) — siehe PRD Implementation Decisions ("The Aufgabenbot has its
 * own multimodal conversation store") und CONTEXT.md "Aufgabenbot". V1 ist
 * textbasiert: genau eine Conversation pro (cmid, userid), kein Threading.
 *
 * Der Speicher ist zugleich das Gesprächsspeicher-Interface (Issue #150):
 * {@see append_message()} ist der einzige Schreibzugang und erzwingt die
 * Anhangablage-Invariante, {@see history()} der Lesezugang für den AI-Pfad.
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

    /**
     * Append a message to this conversation and return the persisted record.
     *
     * The single write entry point of the Gesprächsspeicher (Issue #150). Enforces
     * the Anhangablage invariant (Issue #114): a new attachment's bytes always go
     * to the Anhangablage (Moodle File API), never the message TEXT column — the
     * column stays empty, the original kind is kept, and the bytes are stored
     * against the new message id in the activity context, at most one file per
     * message ({@see anhangablage::store()} replaces any existing file).
     *
     * @param string $sender The sender (message::SENDER_STUDENT or message::SENDER_BOT).
     * @param string $text The message text.
     * @param string $attachment Optional attachment as a `data:<mimetype>;base64,...` URI, or '' for none.
     * @param string $attachmenttype Optional attachment type (message::ATTACHMENTTYPE_IMAGE or
     *                               message::ATTACHMENTTYPE_PDF), or '' for none.
     * @return message The persisted message.
     */
    public function append_message(
        string $sender,
        string $text,
        string $attachment = '',
        string $attachmenttype = ''
    ): message {
        $message = new message(0, (object) [
            'conversationid' => $this->get('id'),
            'sender' => $sender,
            'message' => $text,
            'attachment' => '',
            'attachmenttype' => $attachmenttype,
        ]);
        $message->create();

        if ($attachment !== '') {
            $context = context_module::instance((int) $this->get('cmid'));
            anhangablage::store($attachment, $context, (int) $message->get('id'));
        }

        return $message;
    }

    /**
     * Return this conversation's newest messages for the AI request.
     *
     * The read entry point of the Gesprächsspeicher (Issue #150): the newest
     * messages capped at the given context length, oldest first, already mapped
     * to the sender roles local_ai_manager expects ('user'/'assistant') — the
     * send path consumes the result as-is, no mapping left in the webservice.
     *
     * @param int $contextlength Maximum number of messages to keep; a value <= 0 yields an empty history.
     * @return array[] The capped history as [['sender' => 'user'|'assistant', 'message' => ...], ...], oldest first.
     */
    public function history(int $contextlength): array {
        if ($contextlength <= 0) {
            return [];
        }

        $history = array_map(
            fn(message $msg) => [
                'sender' => $msg->get('sender') === message::SENDER_BOT ? 'assistant' : 'user',
                'message' => $msg->get('message'),
            ],
            message::get_for_conversation((int) $this->get('id'))
        );

        return array_slice($history, -$contextlength);
    }
}
