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
 * Upload-Modus-Entscheidungslogik fuer Aufgabenbot-Anhaenge (Issue #60).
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
 * attachment_policy: Upload-Modus-Matrix und Bild-Routing fuer eine Aufgabenbot-Nachricht.
 *
 * Extrahiert aus {@see \local_ai_task_guide\external\send_message}, dessen
 * `execute()`-Rumpf diese Entscheidungen zuvor als private Methoden trug — anders
 * als {@see prompt_builder}, {@see context_diagnosis} und {@see activity_context},
 * die bereits eigenstaendige, pur unit-testbare Module sind (PRD Testing
 * Decisions: "prefer deep, testable modules"). Beide Methoden hier sind pure
 * Funktionen ohne Capability-Check, Kontext-Aufbau oder Persistenz — testbar,
 * ohne die volle `send_message::execute()`-Pipeline zu durchlaufen.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attachment_policy {

    /**
     * Validate a student-supplied attachment against the active Aufgabenprofil's Upload-Modus.
     *
     * Empty attachment and type are always allowed (no attachment); a present type must be one
     * of the known kinds, and the Upload-Modus gates which kinds are permitted at all — "off"
     * rejects every attachment, "images" additionally rejects PDFs, "files" allows both (Issue #5
     * acceptance criterion: "Tests für Upload-Validierung je Modus: off lehnt ab, images akzeptiert
     * Bilder/lehnt PDF ab, files akzeptiert beides").
     *
     * @param string $attachment The attachment data URI, or '' for none.
     * @param string $attachmenttype The attachment type, or '' for none.
     * @param aufgabenprofil $profile The active Aufgabenprofil providing the Upload-Modus.
     * @throws moodle_exception When the attachment type is unknown or not permitted by the Upload-Modus.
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
