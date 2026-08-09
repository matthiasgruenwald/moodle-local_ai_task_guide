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

use context_module;
use core\persistent;
use core_external\external_single_structure;
use core_external\external_value;
use lang_string;
use local_ai_task_guide\local\anhangablage;

/**
 * Message: one text message in an Aufgabenbot conversation, sent by student or bot.
 *
 * Issue #3 was bewusst textbasiert; Issue #5 ("Schueler-Uploads") extends the
 * store with a single optional attachment per message — a `data:<mimetype>;base64,...`
 * data URI plus its `attachmenttype` ('image' or a single-page 'pdf' rendered to an
 * image client-side, original kind preserved for display — PRD/Issue #5 acceptance
 * criterion "Conversation-Store speichert Bild- und PDF-als-Bild-Anhaenge korrekt mit
 * Originaltyp"). V1 keeps this to *one* attachment per message (Issue #5 V1-Grenze).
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

    /** Attachment type: an uploaded image. */
    const ATTACHMENTTYPE_IMAGE = 'image';

    /** Attachment type: a single-page PDF rendered to an image client-side (original kind preserved). */
    const ATTACHMENTTYPE_PDF = 'pdf';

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
     * Return the list of valid non-empty attachment type values.
     *
     * @return string[]
     */
    public static function get_attachmenttype_options(): array {
        return [self::ATTACHMENTTYPE_IMAGE, self::ATTACHMENTTYPE_PDF];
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
            'attachment' => [
                'type' => PARAM_RAW,
                'default' => '',
                'null' => NULL_ALLOWED,
            ],
            'attachmenttype' => [
                'type' => PARAM_ALPHA,
                'default' => '',
                'null' => NULL_ALLOWED,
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
        // An attachmenttype set with an empty attachment column is the File-API case
        // (Issue #114): the bytes live in the Anhangablage, not in this column, so a
        // declared type also counts as content for the empty-message check.
        $hasattachment = trim((string) $this->get('attachment')) !== ''
            || trim((string) $this->get('attachmenttype')) !== '';
        if (trim((string) $value) === '' && !$hasattachment) {
            return new lang_string('aufgabenbot_emptymessage', 'local_ai_task_guide');
        }

        if (\core_text::strlen((string) $value) > self::MAX_MESSAGE_LENGTH) {
            return new lang_string('aufgabenbot_messagetoolong', 'local_ai_task_guide', self::MAX_MESSAGE_LENGTH);
        }

        return true;
    }

    /**
     * Validate the attachment type.
     *
     * Empty means "no attachment"; defense in depth ensures attachment and
     * attachmenttype are always set together and the type is one of the known
     * kinds — never a half-filled, ambiguous attachment record.
     *
     * @param string|null $value The attachment type value to validate.
     * @return bool|lang_string True if valid, a lang_string describing the problem otherwise.
     */
    protected function validate_attachmenttype($value) {
        $type = (string) $value;
        $hasattachment = trim((string) $this->raw_get('attachment')) !== '';

        if ($type === '') {
            return $hasattachment ? new lang_string('error_attachmentwithouttype', 'local_ai_task_guide') : true;
        }

        if (!in_array($type, self::get_attachmenttype_options(), true)) {
            return new lang_string('error_invalidattachmenttype', 'local_ai_task_guide');
        }

        // A valid type with an empty attachment column is the File-API case (Issue #114):
        // the bytes live in the Anhangablage, so the record is consistent. Only a filled
        // column without a type (checked above) stays invalid.
        return true;
    }

    /**
     * Return all messages of a conversation, ordered chronologically.
     *
     * `id` is a secondary sort key: `timecreated` has second resolution, so
     * messages inserted within the same second (e.g. in tests) would otherwise
     * sort in an unstable, DB-dependent order.
     *
     * @param int $conversationid The conversation id.
     * @return self[] The messages, oldest first.
     */
    public static function get_for_conversation(int $conversationid): array {
        return self::get_records(['conversationid' => $conversationid], 'timecreated, id', 'ASC');
    }

    /**
     * Flag the orphaned student messages in a chronological message list.
     *
     * Read-time derivation for the "KI-Antwort ausgeblieben" note (issue #169):
     * a student message is orphaned when no bot message follows it — the visible
     * consequence of the "student message is persisted before the AI request"
     * order when the AI request fails. Nothing is stored: the reload projections
     * ({@see \local_ai_task_guide\external\get_initial_state} and
     * {@see \local_ai_task_guide\output\dashboard_chats}) derive the note from
     * the current message list on every read; the live send path and the
     * canonical message export ({@see export()}) never consult it.
     *
     * @param self[] $messages The messages in chronological order (oldest first).
     * @return bool[] One flag per message as a 0-based list, same order as the input:
     *                true for a student message no bot message follows.
     */
    public static function orphaned_flags(array $messages): array {
        $flags = [];
        $pending = [];
        foreach (array_values($messages) as $index => $message) {
            $flags[$index] = false;
            if ($message->get('sender') === self::SENDER_BOT) {
                // A bot reply answers all student messages still awaiting one.
                $pending = [];
            } else {
                $pending[] = $index;
            }
        }
        foreach ($pending as $index) {
            $flags[$index] = true;
        }

        return $flags;
    }

    /**
     * Describe the canonical external return structure of a single message.
     *
     * The one definition of how an Aufgabenchat message looks for the outside
     * world (issue #142, spec #138 Slice C): every webservice that returns
     * messages references this structure instead of declaring its own copy.
     *
     * @return external_single_structure The message structure shared by all consumers.
     */
    public static function export_structure(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Message id'),
            'sender' => new external_value(PARAM_ALPHA, 'Sender: student or bot'),
            'message' => new external_value(PARAM_RAW, 'Message text'),
            'attachment' => new external_value(PARAM_RAW, 'Attachment as a data URI, or empty string for none'),
            'attachmenttype' => new external_value(PARAM_ALPHA, 'Attachment type (image or pdf), or empty string for none'),
            'timecreated' => new external_value(PARAM_INT, 'Unix timestamp the message was created at'),
        ]);
    }

    /**
     * Export this message into the canonical external return shape.
     *
     * The single conversion that pairs with {@see export_structure()} (issue #142,
     * spec #138 Slice C). Bot text is rendered through the existing display
     * formatting ({@see format_for_display()}), the attachment resolved through
     * the existing Anhangablage resolution ({@see anhangablage::data_uri_for_message()}).
     * Student text stays raw — the projection escapes it on output (XSS protection).
     *
     * @param context_module|null $context The activity module context; bot text is only
     *                                     formatted for display when a context is given.
     * @return array{id: int, sender: string, message: string, attachment: string,
     *               attachmenttype: string, timecreated: int} The canonical message shape.
     */
    public function export(?context_module $context = null): array {
        $text = (string) $this->get('message');
        if ($this->get('sender') === self::SENDER_BOT && $context !== null) {
            $text = self::format_for_display($text, $context);
        }

        return [
            'id' => (int) $this->get('id'),
            'sender' => (string) $this->get('sender'),
            'message' => $text,
            'attachment' => anhangablage::data_uri_for_message($this),
            'attachmenttype' => (string) $this->get('attachmenttype'),
            'timecreated' => (int) $this->get('timecreated'),
        ];
    }

    /**
     * Format a bot message for HTML display with Moodle filters (incl. MathJax).
     *
     * Handles two DB storage formats:
     * - New messages: HTML from local_ai_manager's format_ai_markdown_output (always starts with '<').
     * - Old messages: raw Markdown stored before format_ai_markdown_output was in place.
     *
     * For old messages, LaTeX delimiters (\(...\), \[...\], $$...$$) are masked before
     * markdown_to_html() so MarkdownExtra cannot consume the backslashes, mirroring
     * the approach in local_ai_manager\classes\base_purpose::format_ai_markdown_output().
     *
     * @param string $text Raw message text as stored in the DB.
     * @param \context $context The Moodle context for format_text (drives filters incl. MathJax).
     * @return string Sanitized HTML ready for unescaped Mustache output ({{{message}}}).
     */
    public static function format_for_display(string $text, \context $context): string {
        if (ltrim($text) === '' || ltrim($text)[0] !== '<') {
            // Raw Markdown: mask LaTeX, convert, restore — same pattern as base_purpose::format_ai_markdown_output().
            $masks = [];
            $idx = 0;
            $text = preg_replace_callback(
                '/(\\\\\(.+?\\\\\)|\\\\\[.+?\\\\\]|\$\$.+?\$\$)/s',
                function ($m) use (&$masks, &$idx) {
                    $key = "\x02MATH{$idx}\x03";
                    $masks[$key] = $m[0];
                    $idx++;
                    return $key;
                },
                $text
            );
            $text = markdown_to_html($text);
            foreach ($masks as $key => $original) {
                $text = str_replace($key, htmlspecialchars($original, ENT_NOQUOTES), $text);
            }
        }
        // The filter=false option mirrors block_ai_chat's approach: the filter_mathjaxloader_equation
        // class is placed on the template container (not added by the PHP MathJax filter), so the JS
        // side drives MathJax via notifyFilterContentUpdated — no duplicate filter processing needed.
        return format_text($text, FORMAT_HTML, ['context' => $context, 'filter' => false]);
    }
}
