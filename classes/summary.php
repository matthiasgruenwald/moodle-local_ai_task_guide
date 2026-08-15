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
 * Summary persistent: the stored Unterrichts-Zusammenfassung of one activity.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

use core\persistent;
use core_external\external_single_structure;
use core_external\external_value;
use lang_string;

/**
 * summary: the manually generated/updated Unterrichts-Zusammenfassung for one activity.
 *
 * Issue #6 acceptance criteria: stored with timestamp and creator
 * (`timemodified`/`usermodified`, inherited from {@see persistent}), manually
 * refreshable — "kein Auto-Refresh" — and "direkt zugaenglich, ohne erst
 * einzelne Chats zu oeffnen". Exactly one Zusammenfassung per activity (cmid):
 * generating again overwrites the existing record in place, so the stored
 * timestamp/creator always describe the latest generation rather than
 * accumulating a history of stale versions (out of V1 scope per PRD story 44,
 * "Unterrichts-Zusammenfassung ... so that I control when AI costs occur").
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class summary extends persistent {
    /** Table name for the persistent. */
    const TABLE = 'local_ai_task_guide_summary';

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
            'content' => [
                'type' => PARAM_RAW,
            ],
            'focus' => [
                'type' => PARAM_RAW,
                'default' => '',
            ],
        ];
    }

    /**
     * Validate the Zusammenfassung content.
     *
     * Defense in depth: {@see store_for_cmid()} is the only intended write path
     * and never passes empty content, but the persistent must not silently
     * accept invalid data reaching it through other paths (mirrors
     * {@see message::validate_message()}).
     *
     * @param string $value The content to validate.
     * @return bool|lang_string True if valid, a lang_string describing the problem otherwise.
     */
    protected function validate_content($value) {
        if (trim((string) $value) === '') {
            return new lang_string('error_emptysummary', 'local_ai_task_guide');
        }

        return true;
    }

    /**
     * Find the stored Zusammenfassung for a given activity, if one exists.
     *
     * @param int $cmid The course module id.
     * @return self|null The Zusammenfassung, or null if none has been generated yet.
     */
    public static function get_for_cmid(int $cmid): ?self {
        $summary = self::get_record(['cmid' => $cmid]);

        return $summary === false ? null : $summary;
    }

    /**
     * Store the Zusammenfassung for an activity, creating or overwriting the single record.
     *
     * Manual generation/update overwrites the existing record in place — there is
     * exactly one stored Zusammenfassung per activity, and `timemodified`/
     * `usermodified` (set by {@see persistent} from the current user) always
     * reflect the latest generation (Acceptance criterion: "wird mit Zeitstempel
     * und Ersteller gespeichert ... manuell aktualisierbar").
     *
     * @param int $cmid The course module id.
     * @param string $content The generated Zusammenfassung text.
     * @param string $focus The Zusammenfassungs-Schwerpunkt actually used for this generation
     *                       (Default from #62 or Override from #63), or empty if none was used.
     * @return self The stored Zusammenfassung.
     */
    public static function store_for_cmid(int $cmid, string $content, string $focus = ''): self {
        $summary = self::get_for_cmid($cmid);

        if ($summary === null) {
            $summary = new self(0, (object) ['cmid' => $cmid, 'content' => $content, 'focus' => $focus]);
            $summary->create();
        } else {
            $summary->set('content', $content);
            $summary->set('focus', $focus);
            $summary->save();
        }

        return $summary;
    }

    /**
     * Export this Zusammenfassung to the external function return shape (Issue #195, Spec #188).
     *
     * @return array External structure representation.
     */
    public function export(): array {
        return [
            'cmid'         => (int) $this->get('cmid'),
            'content'      => (string) $this->get('content'),
            'creatorname'  => fullname(\core_user::get_user((int) $this->get('usermodified'))),
            'timemodified' => (int) $this->get('timemodified'),
        ];
    }

    /**
     * Describe the external return structure of {@see export()} (Issue #195, Spec #188).
     *
     * @return external_single_structure
     */
    public static function export_structure(): external_single_structure {
        return new external_single_structure([
            'cmid'         => new external_value(PARAM_INT, 'Course module id of the activity'),
            'content'      => new external_value(PARAM_RAW, 'The generated Zusammenfassung text'),
            'creatorname'  => new external_value(PARAM_TEXT, "The creator's display name"),
            'timemodified' => new external_value(PARAM_INT, 'Unix timestamp of the latest generation'),
        ]);
    }
}
