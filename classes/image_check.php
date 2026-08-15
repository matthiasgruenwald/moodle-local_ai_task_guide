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
 * Image check persistent: stored AI diagnosis of activity images (Issue #11, V1.x).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

use core\persistent;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_ai_task_guide\local\activity_context;
use local_ai_task_guide\local\activity_context_image;

/**
 * image_check: one stored Bildverständnis-Check per activity.
 *
 * Exactly one record per cmid — a new check overwrites the previous one.
 * Stores hashes of the activity context at check time so that text and image
 * changes can be detected separately and stale checks surfaced to the teacher.
 * Owns the check generation as one domain operation (Issue #167, Spec #157
 * Slice S5): hashes, AI request, error guard, response parsing and storage —
 * the external function is only a thin adapter over it. Owns the diagnosis
 * prompt assembly and response parsing (Issue #154) so both are testable
 * without an AI round trip, and keeps the stored status in sync with the
 * current activity context whenever the check is shown.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class image_check extends persistent {
    /** Table name. */
    const TABLE = 'local_ai_task_guide_imgcheck';

    /** @var string Check is up to date with the current activity context. */
    const STATUS_CURRENT = 'current';

    /** @var string Activity context changed since the check was created. */
    const STATUS_STALE = 'stale';

    /** @var string Teacher confirmed the check is still valid despite context changes. */
    const STATUS_REVALIDATED = 'revalidated';

    /**
     * Return the definition of the properties of this model.
     *
     * @return array
     */
    protected static function define_properties() {
        return [
            'cmid' => ['type' => PARAM_INT],
            'userid' => ['type' => PARAM_INT],
            'texthash' => ['type' => PARAM_ALPHANUM],
            'imghashes' => ['type' => PARAM_RAW, 'default' => null, 'null' => NULL_ALLOWED],
            'contexthash' => ['type' => PARAM_ALPHANUM],
            'diagnosis' => ['type' => PARAM_RAW],
            'suggestions' => ['type' => PARAM_RAW, 'default' => null, 'null' => NULL_ALLOWED],
            'status' => ['type' => PARAM_ALPHA, 'default' => self::STATUS_CURRENT],
            'revalidatedby' => ['type' => PARAM_INT, 'default' => null, 'null' => NULL_ALLOWED],
            'revalidatedtime' => ['type' => PARAM_INT, 'default' => null, 'null' => NULL_ALLOWED],
            'revalidatenote' => ['type' => PARAM_RAW, 'default' => null, 'null' => NULL_ALLOWED],
        ];
    }

    /**
     * Return the latest image check for an activity, or null.
     *
     * @param int $cmid The course module id.
     * @return self|null
     */
    public static function get_for_cmid(int $cmid): ?self {
        $record = self::get_record(['cmid' => $cmid]);
        return $record !== false ? $record : null;
    }

    /**
     * Store or overwrite the image check for an activity.
     *
     * @param int    $cmid        The course module id.
     * @param int    $userid      The teacher who triggered the check.
     * @param string $texthash    SHA1 of the activity description text.
     * @param string $imghashes   JSON array of SHA1 image hashes.
     * @param string $contexthash SHA1 of combined texthash and imghashes.
     * @param string $diagnosis   The AI diagnosis text.
     * @param string $suggestions JSON array of suggestion strings — write invariant:
     *                            always a valid JSON array, see {@see suggestions()}.
     * @return self The stored record.
     */
    public static function store_for_cmid(
        int $cmid,
        int $userid,
        string $texthash,
        string $imghashes,
        string $contexthash,
        string $diagnosis,
        string $suggestions
    ): self {
        $existing = self::get_for_cmid($cmid);
        if ($existing !== null) {
            $existing->set('userid', $userid);
            $existing->set('texthash', $texthash);
            $existing->set('imghashes', $imghashes);
            $existing->set('contexthash', $contexthash);
            $existing->set('diagnosis', $diagnosis);
            $existing->set('suggestions', $suggestions);
            $existing->set('status', self::STATUS_CURRENT);
            $existing->set('revalidatedby', null);
            $existing->set('revalidatedtime', null);
            $existing->set('revalidatenote', null);
            $existing->update();
            return $existing;
        }

        $check = new self(0, (object) [
            'cmid' => $cmid,
            'userid' => $userid,
            'texthash' => $texthash,
            'imghashes' => $imghashes,
            'contexthash' => $contexthash,
            'diagnosis' => $diagnosis,
            'suggestions' => $suggestions,
        ]);
        $check->create();
        return $check;
    }

    /**
     * Mark this check as revalidated despite a changed context.
     *
     * The current activity context becomes the new reference baseline: the
     * stored hashes are updated to it, otherwise the very next staleness
     * comparison would mark the check stale again immediately.
     *
     * @param activity_context $context The current activity context.
     * @param int              $userid  The teacher confirming validity.
     * @param string           $note    Optional note.
     */
    public function mark_revalidated(activity_context $context, int $userid, string $note = ''): void {
        $texthash = self::compute_texthash($context);
        $imghashes = self::compute_imghashes($context);

        $this->set('texthash', $texthash);
        $this->set('imghashes', $imghashes);
        $this->set('contexthash', self::compute_contexthash($texthash, $imghashes));
        $this->set('status', self::STATUS_REVALIDATED);
        $this->set('revalidatedby', $userid);
        $this->set('revalidatedtime', time());
        $this->set('revalidatenote', $note !== '' ? $note : null);
        $this->update();
    }

    /**
     * Synchronize the stored status with the current activity context.
     *
     * Compares the stored text and image hashes against the current ones and
     * marks a diverging check as stale; a check whose context matches again
     * (e.g. an edit was reverted) is returned to current. Writes only when
     * the status actually changes.
     *
     * @param activity_context $context The current activity context.
     */
    public function sync_status(activity_context $context): void {
        $isstale = $this->get('texthash') !== self::compute_texthash($context)
            || $this->get('imghashes') !== self::compute_imghashes($context);

        if ($isstale) {
            if ($this->get('status') !== self::STATUS_STALE) {
                $this->set('status', self::STATUS_STALE);
                $this->update();
            }
            return;
        }

        if ($this->get('status') === self::STATUS_STALE) {
            $this->set('status', self::STATUS_CURRENT);
            $this->update();
        }
    }

    /**
     * The suggestion strings of this check.
     *
     * Write invariant (Issue #167): the suggestions column always holds a valid
     * JSON array of strings — {@see store_for_cmid()} is the generating write path
     * and only ever receives the json_encode()d parse result (backup/restore merely
     * carries the stored value over). The table was created with the column, so no
     * legacy rows without it exist. Reading therefore needs no decode fallback.
     *
     * @return string[] The suggestions in stored order.
     */
    public function suggestions(): array {
        return array_values(json_decode((string) $this->get('suggestions'), true));
    }

    /**
     * Compute the context hash from a text hash and image hashes JSON.
     *
     * @param string $texthash  SHA1 of the description text.
     * @param string $imghashes JSON array of SHA1 image hashes.
     * @return string SHA1 context hash.
     */
    public static function compute_contexthash(string $texthash, string $imghashes): string {
        return sha1($texthash . '|' . $imghashes);
    }

    /**
     * Compute the description text hash of an activity context.
     *
     * @param activity_context $context The activity context.
     * @return string SHA1 of the description text.
     */
    public static function compute_texthash(activity_context $context): string {
        return sha1($context->description);
    }

    /**
     * Compute the image hashes JSON of an activity context.
     *
     * Unreadable images are excluded — they are not sent to the AI either, so
     * they must not influence staleness.
     *
     * @param activity_context $context The activity context.
     * @return string JSON array of SHA1 hashes of the readable image data URIs.
     */
    public static function compute_imghashes(activity_context $context): string {
        $hashes = array_map(
            static fn(activity_context_image $image) => sha1($image->datauri),
            $context->readable_images()
        );

        return json_encode($hashes);
    }

    /**
     * Format a stored diagnosis for HTML display.
     *
     * The AI diagnosis arrives as Markdown (same as bot messages) and is stored
     * raw; both display paths — the stored panel (image_check_panel) and the
     * fresh client-side result (generate_image_check external plus the
     * image_check_result template) — run it through the shared display
     * formatting {@see message::format_for_display()} so the teacher sees
     * formatted HTML instead of raw Markdown markers (Bug-Jagd #92, Runde 4).
     *
     * @param string $diagnosis The raw stored diagnosis text.
     * @param \context $context The Moodle context for format_text.
     * @return string Sanitized display HTML.
     */
    public static function format_diagnosis_for_display(string $diagnosis, \context $context): string {
        return message::format_for_display($diagnosis, $context);
    }

    /**
     * Export this image check to the external function return shape (Issue #195, Spec #188).
     *
     * The diagnosis is formatted through {@see format_diagnosis_for_display()} so the
     * teacher sees rendered HTML, not raw Markdown (Bug-Jagd #92, Runde 4).
     *
     * @param \context_module $context The activity context for display formatting.
     * @return array External structure representation.
     */
    public function export(\context_module $context): array {
        return [
            'id'          => (int) $this->get('id'),
            'cmid'        => (int) $this->get('cmid'),
            'diagnosis'   => self::format_diagnosis_for_display((string) $this->get('diagnosis'), $context),
            'suggestions' => $this->suggestions(),
            'status'      => (string) $this->get('status'),
            'timecreated' => (int) $this->get('timecreated'),
        ];
    }

    /**
     * Describe the external return structure of {@see export()} (Issue #195, Spec #188).
     *
     * @return external_single_structure
     */
    public static function export_structure(): external_single_structure {
        return new external_single_structure([
            'id'          => new external_value(PARAM_INT, 'The image check record id'),
            'cmid'        => new external_value(PARAM_INT, 'The course module id'),
            'diagnosis'   => new external_value(PARAM_RAW, 'The AI diagnosis text'),
            'suggestions' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'One prompt-improvement suggestion')
            ),
            'status'      => new external_value(PARAM_ALPHA, 'current, stale or revalidated'),
            'timecreated' => new external_value(PARAM_INT, 'Unix timestamp of creation'),
        ]);
    }
}
