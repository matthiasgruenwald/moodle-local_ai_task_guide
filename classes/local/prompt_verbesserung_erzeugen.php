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
 * Domain operation: Aufgabenprompt-Verbesserung erzeugen (Issue #200, Spec #188).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use core_external\external_single_structure;
use core_external\external_value;
use local_ai_task_guide\aufgabenprofil;
use moodle_exception;

/**
 * prompt_verbesserung_erzeugen: the domain operation for generating an AI improvement
 * suggestion for the Aufgabenprompt.
 *
 * Owns the operation's whole invariant — same shape as {@see zusammenfassung_erzeugen}
 * and {@see bildcheck_erzeugen}: loads its own Aufgabenprofil and rejects an empty
 * Aufgabenprompt itself, instead of the Webservice adapter doing so (Issue #200 — the
 * former thin forwarding through the Aufgabenbot-Fassade let this domain logic sit in
 * the adapter layer). Capability enforcement stays with the adapter (Webservice or
 * Seiten-Controller) — different adapters abort differently.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class prompt_verbesserung_erzeugen {
    /**
     * Generate an AI improvement suggestion for the activity's Aufgabenprompt.
     *
     * @param \cm_info $cm        The activity's course module info.
     * @param int      $contextid The Moodle context id of the activity.
     * @return array{originalprompt: string, improvedprompt: string}
     * @throws moodle_exception 'improve_prompt_error_noprompt' when the profile is missing or has an empty prompt.
     * @throws moodle_exception On AI failure.
     */
    public static function execute(\cm_info $cm, int $contextid): array {
        $profile = aufgabenprofil::get_for_cmid((int) $cm->id);
        $currentprompt = $profile !== null ? (string) $profile->get('prompt') : '';
        if (trim($currentprompt) === '') {
            throw new moodle_exception('improve_prompt_error_noprompt', 'local_ai_task_guide');
        }

        $activitycontext = activity_context_extractor::extract($cm);
        $prompt = prompt_builder::build_improvement_prompt($activitycontext, $currentprompt);
        $aitext = \core\di::get(ki_anfrage::class)->einzelantwort($prompt, $contextid, 'improve_prompt_error_generic');

        return [
            'originalprompt' => $currentprompt,
            'improvedprompt' => prompt_builder::sanitize_improvement_response($aitext),
        ];
    }

    /**
     * Describe the return structure of {@see execute()}.
     *
     * @return external_single_structure
     */
    public static function prompt_verbesserung_returns(): external_single_structure {
        return new external_single_structure([
            'originalprompt' => new external_value(PARAM_RAW, 'The current Aufgabenprompt of the profile'),
            'improvedprompt' => new external_value(PARAM_RAW, 'The sanitized AI improvement suggestion'),
        ]);
    }
}
