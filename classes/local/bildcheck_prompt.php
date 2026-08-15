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
 * Bildverständnis-Check: Prompt-Bau und Antwort-Parser (Issue #196, Spec #188).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

/**
 * bildcheck_prompt: pure functions for the Bildverständnis-Check AI interface.
 *
 * No database access, no Moodle globals — only the activity context shapes
 * the prompt, and only the AI's text shapes the parse result. Mirrors the
 * single-responsibility split of {@see summary_builder}, which owns the
 * Unterrichts-Zusammenfassung prompt assembly. Moved from {@see \local_ai_task_guide\image_check}
 * (Issue #196).
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bildcheck_prompt {
    /**
     * Build the diagnosis prompt sent to the AI.
     *
     * Pure function over the activity context: no database, no globals. Counts
     * only readable images — unreadable ones are not sent to the AI and must not
     * influence the prompt's image-count wording.
     *
     * @param activity_context $activitycontext The extracted activity context.
     * @return string The prompt text.
     */
    public static function build_diagnosis_prompt(activity_context $activitycontext): string {
        $description = $activitycontext->description;
        $imagecount = count($activitycontext->readable_images());

        $prompt = "Du bist ein didaktischer Assistent für Moodle-Aktivitäten.\n\n";
        $prompt .= "Aufgabenbeschreibung der Aktivität:\n\"\"\"\n" . trim($description) . "\n\"\"\"\n\n";

        if ($imagecount > 0) {
            $prompt .= "Die Aktivität enthält {$imagecount} eingebettete(s) Bild(er). ";
            $prompt .= "Das erste Bild ist dieser Anfrage beigefügt.\n\n";
            $prompt .= "Beschreibe, wie du das Bild im Verhältnis zur Aufgabenstellung interpretierst. ";
        } else {
            $prompt .= "Die Aktivität enthält keine eingebetteten Bilder.\n\n";
            $prompt .= "Beschreibe, wie du die Aufgabenstellung interpretierst. ";
        }

        $prompt .= "Mache konkrete Vorschläge, welche Ergänzungen im Aufgabenprompt des Aufgabenbots ";
        $prompt .= "helfen würden, damit der Bot die Aufgabe besser versteht und Schüler:innen gezielter helfen kann.\n\n";
        $prompt .= "Format deiner Antwort:\n";
        $prompt .= "1. DIAGNOSE: Ein Absatz mit deiner Interpretation.\n";
        $prompt .= "2. VORSCHLAEGE: Eine nummerierte Liste konkreter Promptergänzungen ";
        $prompt .= "(jede auf einer eigenen Zeile, beginnend mit '1. ', '2. ' usw.).";

        return $prompt;
    }

    /**
     * Parse the AI response into diagnosis text and suggestion strings.
     *
     * Pure function: strips Markdown decoration from section labels (Bug-Jagd
     * #92, Runde 4) and the optional numbering prefix ahead of section headings
     * ("1. DIAGNOSE:", "2. VORSCHLAEGE:"), then splits on the section labels.
     * Moved from {@see \local_ai_task_guide\image_check} (Issue #196).
     *
     * @param string $content The raw AI response.
     * @return array{0: string, 1: string[]} [diagnosis, suggestions]
     */
    public static function parse_response(string $content): array {
        // Models answer with Markdown-decorated section labels ("**DIAGNOSE:**",
        // "2. **VORSCHLAEGE:**"); the bold/italic markers would leak into the
        // captured diagnosis and suggestions (Bug-Jagd #92, Runde 4), so strip
        // them before splitting.
        $content = str_replace(['**', '__', '*', '_'], '', $content);
        // Models number the sections as requested ("1. DIAGNOSE:", "2. VORSCHLAEGE:");
        // drop that numbering ahead of the labels so the section split stays clean.
        $content = preg_replace('/\d+[\.\)]\s*(?=DIAGNOSE:|VORSCHLAEGE:)/i', '', $content) ?? $content;
        $diagnosis = $content;
        $suggestions = [];

        if (preg_match('/DIAGNOSE[:\s]*(.*?)(?=VORSCHLAEGE[:\s]*|$)/si', $content, $diagmatch)) {
            $diagnosis = trim($diagmatch[1]);
        }

        if (preg_match('/VORSCHLAEGE[:\s]*(.*)/si', $content, $suggmatch)) {
            $lines = explode("\n", trim($suggmatch[1]));
            foreach ($lines as $line) {
                $line = trim(preg_replace('/^\d+[\.\)]\s*/', '', trim($line)));
                if ($line !== '') {
                    $suggestions[] = $line;
                }
            }
        }

        return [trim($diagnosis), $suggestions];
    }
}
