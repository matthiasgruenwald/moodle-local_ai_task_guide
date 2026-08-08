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
 * Domain operation: Unterrichts-Zusammenfassung erzeugen.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use context_module;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\summary;
use moodle_exception;

/**
 * zusammenfassung_erzeugen: the domain operation for generating an Unterrichts-Zusammenfassung.
 *
 * Takes an already-resolved activity and an already-checked context — capability
 * enforcement stays with the adapter (Webservice vs. Seiten-Controller abort
 * differently). Webservice and Dashboard are two adapters on this single
 * interface (Issue #175).
 *
 * Schwerpunkt resolution lives here: an override wins over the profile default;
 * an empty override means „kein Schwerpunkt für diesen Lauf"; absent override
 * (null) falls back to the profile default.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class zusammenfassung_erzeugen {
    /**
     * Generate and store the Unterrichts-Zusammenfassung for an activity.
     *
     * @param int            $cmid                  Course module id.
     * @param string         $activityname          Display name of the activity (for the prompt).
     * @param context_module $context               Module context (for AI request and capability checks by the caller).
     * @param string|null    $summaryfocusoverride  One-time Schwerpunkt for this run: null → profile default,
     *                                              empty string → explicitly none, non-empty string → use as-is.
     * @return summary The stored Zusammenfassung.
     * @throws moodle_exception 'dashboard_summary_error_nochats' when no Schülerchats exist.
     * @throws moodle_exception 'dashboard_summary_error_generic' when the AI request fails.
     */
    public static function execute(
        int $cmid,
        string $activityname,
        context_module $context,
        ?string $summaryfocusoverride = null
    ): summary {
        $groups = schuelerchat_overview::for_cmid($cmid);
        if (empty($groups)) {
            throw new moodle_exception('dashboard_summary_error_nochats', 'local_ai_task_guide');
        }

        $summaryfocus = self::resolve_effective_summaryfocus($cmid, $summaryfocusoverride);

        $prompt = summary_builder::build_prompt($activityname, $groups, $summaryfocus);
        $aimanager = new \local_ai_manager\manager('singleprompt');
        $result = $aimanager->perform_request($prompt, 'local_ai_task_guide', $context->id);

        ai_result_guard::require_success($result, 'dashboard_summary_error_generic');

        return summary::store_for_cmid($cmid, $result->get_content(), $summaryfocus);
    }

    /**
     * Resolve the Schwerpunkt actually used for this generation run.
     *
     * Override wins over profile default; empty override means „kein Schwerpunkt";
     * null falls back to the profile default.
     *
     * @param int         $cmid     Course module id.
     * @param string|null $override Submitted override, or null if none was given.
     * @return string Schwerpunkt text to use for this generation (may be empty).
     */
    public static function resolve_effective_summaryfocus(int $cmid, ?string $override): string {
        return $override ?? self::resolve_summaryfocus($cmid);
    }

    /**
     * Read the Schwerpunkt default persisted on the activity's Aufgabenprofil.
     *
     * @param int $cmid Course module id.
     * @return string The Schwerpunkt text, or empty string if none is configured.
     */
    public static function resolve_summaryfocus(int $cmid): string {
        $profile = aufgabenprofil::get_for_cmid($cmid);

        return $profile !== null ? (string) $profile->get('summaryfocus') : '';
    }
}
