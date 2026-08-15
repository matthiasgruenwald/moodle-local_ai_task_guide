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
 * Domain operation: Bildverständnis-Check erzeugen (Issue #196, Spec #188).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use context_module;
use local_ai_task_guide\image_check;

/**
 * bildcheck_erzeugen: the domain operation for generating a Bildverständnis-Check.
 *
 * Owns the generation pipeline — extract activity context, compute hashes, call
 * the KI-Naht, parse the response, store — in exactly the same shape as
 * {@see zusammenfassung_erzeugen} owns the Unterrichts-Zusammenfassung. Moved
 * from {@see \local_ai_task_guide\image_check::generate_for_cmid()} (Issue #196).
 *
 * Capability enforcement stays with the adapter (Webservice or Seiten-Controller)
 * — different adapters abort differently.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bildcheck_erzeugen {
    /**
     * Generate and store the Bildverständnis-Check for an activity.
     *
     * Uses the `itt` purpose when at least one readable image exists (sends the
     * first image), otherwise falls back to `singleprompt` with text only.
     *
     * @param \cm_info       $cm      The activity's course module info.
     * @param context_module $context The validated module context of the activity.
     * @param int            $userid  The teacher who triggered the check.
     * @return image_check The stored check.
     * @throws \moodle_exception On AI failure.
     */
    public static function execute(\cm_info $cm, context_module $context, int $userid): image_check {
        $activitycontext = activity_context_extractor::extract($cm);

        $texthash = image_check::compute_texthash($activitycontext);
        $imghashes = image_check::compute_imghashes($activitycontext);
        $contexthash = image_check::compute_contexthash($texthash, $imghashes);

        $aitext = self::request_diagnosis($activitycontext, $context->id);

        [$diagnosis, $suggestions] = bildcheck_prompt::parse_response($aitext);

        return image_check::store_for_cmid(
            (int) $cm->id,
            $userid,
            $texthash,
            $imghashes,
            $contexthash,
            $diagnosis,
            json_encode($suggestions)
        );
    }

    /**
     * Send the diagnosis request through the KI-Naht.
     *
     * Uses `antwort_zu_bild` when at least one readable image exists, otherwise
     * `einzelantwort` with text only.
     *
     * @param activity_context $activitycontext The extracted activity context.
     * @param int              $contextid       The Moodle context id.
     * @return string The AI's finished reply text.
     * @throws \moodle_exception On AI failure.
     */
    private static function request_diagnosis(activity_context $activitycontext, int $contextid): string {
        $prompt = bildcheck_prompt::build_diagnosis_prompt($activitycontext);
        $readableimages = $activitycontext->readable_images();

        if (!empty($readableimages)) {
            $firstimage = reset($readableimages);
            return \core\di::get(ki_anfrage::class)->antwort_zu_bild(
                $prompt,
                $firstimage->datauri,
                $contextid,
                'imagecheck_error_generic'
            );
        }

        return \core\di::get(ki_anfrage::class)->einzelantwort($prompt, $contextid, 'imagecheck_error_generic');
    }
}
