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
 * Upload-Modus-Entscheidungslogik fuer Aufgabenbot-Anhaenge (Issue #60),
 * erweitert um Groessen- und Mimetype-Regeln (Issue #159).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\message;
use moodle_exception;

/**
 * attachment_policy: Upload-Modus-Matrix, Groessen-/Mimetype-Regeln und Bild-Routing
 * fuer eine Aufgabenbot-Nachricht.
 *
 * Extrahiert aus {@see \local_ai_task_guide\external\send_message}, dessen
 * `execute()`-Rumpf diese Entscheidungen zuvor als private Methoden trug — anders
 * als {@see prompt_builder}, {@see context_diagnosis} und {@see activity_context},
 * die bereits eigenstaendige, pur unit-testbare Module sind (PRD Testing
 * Decisions: "prefer deep, testable modules"). Beide Methoden hier sind pure
 * Funktionen ohne Capability-Check, Kontext-Aufbau oder Persistenz — testbar,
 * ohne die volle `send_message::execute()`-Pipeline zu durchlaufen.
 *
 * Diese Klasse ist die einzige kanonische Entscheidungsstelle fuer Anhaenge
 * (Issue #159): Auch die Groessen- und Mimetype-Regeln werden hier erzwungen,
 * bevor irgendetwas persistiert wird; die {@see anhangablage} bleibt reiner
 * Speicher-/Lesebaustein und prueft nicht selbst.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attachment_policy {
    /**
     * Fallback maximum attachment size in MB, used when the admin setting is unset
     * or empty. Mirrors the default of the local_ai_task_guide/attachment_maxsize setting.
     */
    public const DEFAULT_MAX_ATTACHMENT_SIZE_MB = 10;

    /**
     * Validate a student-supplied attachment against the active Aufgabenprofil's Upload-Modus
     * and the size/content-type rules (Issue #159).
     *
     * Empty attachment and type are always allowed (no attachment); a present type must be one
     * of the known kinds, and the Upload-Modus gates which kinds are permitted at all — "off"
     * rejects every attachment, "images" additionally rejects PDFs, "files" allows both (Issue #5
     * acceptance criterion: "Tests für Upload-Validierung je Modus: off lehnt ab, images akzeptiert
     * Bilder/lehnt PDF ab, files akzeptiert beides"). A present attachment additionally must not
     * exceed the configured maximum decodable size and its actual data-URI mimetype must fit the
     * declared attachment type (Issue #159) — both violations report their own localized error,
     * distinct from the Upload-Modus errors above.
     *
     * @param string $attachment The attachment data URI, or '' for none.
     * @param string $attachmenttype The attachment type, or '' for none.
     * @param aufgabenprofil $profile The active Aufgabenprofil providing the Upload-Modus.
     * @throws moodle_exception When the attachment type is unknown or not permitted by the Upload-Modus,
     *                          the attachment is too large, or its mimetype does not match the declared type.
     */
    public static function validate(string $attachment, string $attachmenttype, aufgabenprofil $profile): void {
        if ($attachment === '' && $attachmenttype === '') {
            return;
        }

        if ($attachmenttype !== '' && !in_array($attachmenttype, message::get_attachmenttype_options(), true)) {
            throw new moodle_exception('aufgabenbot_upload_error_unsupportedtype', 'local_ai_task_guide');
        }

        $uploadmode = $profile->get('uploadmode');

        if ($uploadmode === aufgabenprofil::UPLOADMODE_OFF) {
            throw new moodle_exception('aufgabenbot_upload_error_uploadnotallowed', 'local_ai_task_guide');
        }

        if ($uploadmode === aufgabenprofil::UPLOADMODE_IMAGES && $attachmenttype === message::ATTACHMENTTYPE_PDF) {
            throw new moodle_exception('aufgabenbot_upload_error_pdfnotallowed', 'local_ai_task_guide');
        }

        if ($attachment !== '') {
            self::validate_size($attachment);
            self::validate_mimetype($attachment, $attachmenttype);
        }
    }

    /**
     * The configured maximum decodable attachment size in megabytes (Issue #159).
     *
     * Reads the `local_ai_task_guide/attachment_maxsize` admin setting; an unset or
     * empty value falls back to {@see DEFAULT_MAX_ATTACHMENT_SIZE_MB} — the same
     * pattern {@see \local_ai_task_guide\message_limit::get_usage()} uses for the
     * daily limit.
     *
     * @return int The maximum attachment size in MB.
     */
    public static function max_attachment_size_mb(): int {
        return (int) (get_config('local_ai_task_guide', 'attachment_maxsize') ?: self::DEFAULT_MAX_ATTACHMENT_SIZE_MB);
    }

    /**
     * Reject an attachment whose decoded payload exceeds the configured maximum size.
     *
     * The size is computed from the base64 payload length without decoding it, so even
     * pathologically large uploads never get expanded in memory just to be rejected.
     *
     * @param string $attachment The attachment data URI (non-empty).
     * @throws moodle_exception When the decoded payload would exceed the maximum size.
     */
    private static function validate_size(string $attachment): void {
        if (!preg_match('/^data:([^;,]+);base64,(.*)$/s', $attachment, $matches)) {
            // Not a decodable data URI — the structural rejection stays with anhangablage::store().
            return;
        }

        $payload = $matches[2];
        $padding = substr($payload, -1) === '=' ? (substr($payload, -2, 1) === '=' ? 2 : 1) : 0;
        $decodedsize = (int) ceil(strlen($payload) * 3 / 4) - $padding;

        $maxmb = self::max_attachment_size_mb();
        if ($decodedsize > $maxmb * 1024 * 1024) {
            throw new moodle_exception('aufgabenbot_attachment_error_toobig', 'local_ai_task_guide', '', $maxmb);
        }
    }

    /**
     * Reject an attachment whose actual data-URI mimetype does not fit the declared type.
     *
     * Declared images must arrive as `image/*`; declared PDFs as `application/pdf` — with one
     * documented exception: the client renders a single-page PDF to an image before sending
     * (see {@see resolve_image_for_reply}), so a declared PDF legitimately arrives as `image/*`
     * too. Anything else (foreign binary content under a wrong label) is rejected.
     *
     * @param string $attachment The attachment data URI (non-empty).
     * @param string $attachmenttype The declared attachment type ('image', 'pdf' or '').
     * @throws moodle_exception When the actual mimetype does not fit the declared type.
     */
    private static function validate_mimetype(string $attachment, string $attachmenttype): void {
        if ($attachmenttype === '' || !preg_match('/^data:([^;,]+);base64,(.*)$/s', $attachment, $matches)) {
            return;
        }
        $mimetype = strtolower($matches[1]);

        $allowed = $attachmenttype === message::ATTACHMENTTYPE_IMAGE
            ? strpos($mimetype, 'image/') === 0
            : ($mimetype === 'application/pdf' || strpos($mimetype, 'image/') === 0);

        if (!$allowed) {
            throw new moodle_exception('aufgabenbot_attachment_error_wrongmimetype', 'local_ai_task_guide');
        }
    }

    /**
     * Resolve which image data URI, if any, should accompany the `itt` request.
     *
     * A student-supplied attachment takes precedence over images embedded in the activity
     * (Issue #5: "bei vorhandenem Anhang IMMER über itt routen"); a single-page PDF attachment
     * has already been rendered to an image client-side, so the server only ever sees an
     * `image/...` data URI here regardless of attachment type.
     *
     * @param string $attachment The attachment data URI, or '' for none.
     * @param activity_context $activitycontext The extracted Aktivitaetskontext.
     * @return string|null The image data URI to send, or null when neither an attachment nor a
     *                      readable embedded image is present (the `chat` purpose is used instead).
     */
    public static function resolve_image_for_reply(string $attachment, activity_context $activitycontext): ?string {
        if ($attachment !== '') {
            return $attachment;
        }

        return $activitycontext->has_readable_images() ? $activitycontext->readable_images()[0]->datauri : null;
    }
}
