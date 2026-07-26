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

/**
 * image_check: one stored Bildverständnis-Check per activity.
 *
 * Exactly one record per cmid — a new check overwrites the previous one.
 * Stores hashes of the activity context at check time so that text and image
 * changes can be detected separately and stale checks surfaced to the teacher.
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
     * @param string $suggestions JSON array of suggestion strings.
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
     * Mark this check as revalidated despite a stale context.
     *
     * @param int    $userid The teacher confirming validity.
     * @param string $note   Optional note.
     */
    public function mark_revalidated(int $userid, string $note = ''): void {
        $this->set('status', self::STATUS_REVALIDATED);
        $this->set('revalidatedby', $userid);
        $this->set('revalidatedtime', time());
        $this->set('revalidatenote', $note !== '' ? $note : null);
        $this->update();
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
}
