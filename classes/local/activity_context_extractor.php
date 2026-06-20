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
 * Extracts the Aktivitaetskontext (title, description, embedded images) from an activity.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use cm_info;
use stored_file;

defined('MOODLE_INTERNAL') || die();

/**
 * activity_context_extractor: generic, server-side Aktivitaetskontext extraction.
 *
 * Issue #4 explicitly forbids DOM-scraping ("Serverseitige Extraktion (Moodle DB-/File-API,
 * kein DOM-Scraping)") and per-modtype hardcoding ("Generisch ueber Moodles
 * Standard-Modul-APIs ... kein Hardcoding auf bestimmte Typen"). This module relies on two
 * conventions every activity module follows when it declares FEATURE_MOD_INTRO and/or uses
 * an editor field for its main content:
 *
 * 1. Description text lives in `intro`/`introformat` (universal MOD_INTRO convention, see
 *    `moodleform_mod::standard_intro_elements()`) and, where present, `content`/`contentformat`
 *    (e.g. mod_page's page body — same editor-field convention, different field name).
 * 2. Files embedded into those editor fields are stored via the file API under
 *    component `mod_<modname>`, filearea `intro`/`content`, itemid 0 — exactly the files an
 *    editor element with `'maxfiles' => EDITOR_UNLIMITED_FILES` persists for that field
 *    (orphaned, non-embedded drafts are pruned on save by `file_postupdate_standard_editor()`,
 *    so enumerating the filearea *is* enumerating the embedded files — no HTML parsing needed).
 *
 * Both conventions are checked for presence (`property_exists`) rather than assumed, so
 * modules without one or the other (e.g. mod_assign has no `content` field) are handled
 * without special-casing — exactly the "jeder Aktivitaetstyp, fuer den die generische
 * Extraktion ... liefert" requirement.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_context_extractor {

    /**
     * Editor fields checked for description text and embedded files, in order of appearance
     * in the assembled description. `content` (e.g. mod_page's page body) is the activity's
     * primary content and therefore listed after `intro` (its introductory description).
     *
     * @var string[]
     */
    private const EDITOR_FIELDS = ['intro', 'content'];

    /**
     * Image mimetypes the configured `itt`-capable connector accepts (mirrors
     * `\aitool_chatgpt\connector::allowed_mimetypes()` / the multimodal spike's findings,
     * see Issue #4 comment "Erkenntnisse aus Spike #1"). Anything else is reported as
     * unsupported rather than silently sent and rejected by the AI Manager.
     *
     * @var string[]
     */
    private const ALLOWED_IMAGE_MIMETYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

    /**
     * Extract the Aktivitaetskontext for the given activity.
     *
     * @param cm_info $cm The course module / activity to extract context from.
     * @return activity_context The extracted title, description and embedded images.
     */
    public static function extract(cm_info $cm): activity_context {
        global $DB;

        $record = $DB->get_record($cm->modname, ['id' => $cm->instance]);
        $fields = $record !== false ? self::present_editor_fields($record) : [];

        $component = 'mod_' . $cm->modname;
        $contextid = $cm->context->id;

        return new activity_context(
            $cm->get_formatted_name(),
            self::extract_description($fields),
            self::extract_images($contextid, $component, $fields),
        );
    }

    /**
     * Resolve which of the known editor fields actually exist on this module's record.
     *
     * @param \stdClass $record The module instance record (e.g. the `assign`/`page` row).
     * @return array<int, array{filearea: string, text: string, format: int}> Present fields, in EDITOR_FIELDS order.
     */
    private static function present_editor_fields(\stdClass $record): array {
        $fields = [];
        foreach (self::EDITOR_FIELDS as $filearea) {
            if (!property_exists($record, $filearea)) {
                continue;
            }
            $formatproperty = $filearea . 'format';
            $fields[] = [
                'filearea' => $filearea,
                'text' => (string) $record->{$filearea},
                'format' => property_exists($record, $formatproperty) ? (int) $record->{$formatproperty} : FORMAT_HTML,
            ];
        }

        return $fields;
    }

    /**
     * Render the present editor fields to plain text and join them into one description.
     *
     * Uses `format_text()` (without filters — extraction must be deterministic and must not
     * trigger e.g. multimedia/glossary auto-linking side effects) to honour each field's own
     * format (HTML/Markdown/plain), then `html_to_text()` to strip markup for the prompt —
     * the AI receives the instruction as readable text, not raw HTML.
     *
     * @param array<int, array{filearea: string, text: string, format: int}> $fields Present editor fields.
     * @return string The assembled description, or '' if every field is empty (AC: "fehlende Instruktion").
     */
    private static function extract_description(array $fields): string {
        $parts = [];
        foreach ($fields as $field) {
            if (trim($field['text']) === '') {
                continue;
            }
            $html = format_text($field['text'], $field['format'], ['filter' => false]);
            $text = trim(html_to_text($html, 0, false));
            if ($text !== '') {
                $parts[] = $text;
            }
        }

        return implode("\n\n", $parts);
    }

    /**
     * Resolve every file embedded in the present editor fields to an activity_context_image.
     *
     * @param int $contextid The module context id.
     * @param string $component The file API component, e.g. 'mod_assign'.
     * @param array<int, array{filearea: string, text: string, format: int}> $fields Present editor fields.
     * @return activity_context_image[] Resolved images, in encounter order.
     */
    private static function extract_images(int $contextid, string $component, array $fields): array {
        $fs = get_file_storage();
        $images = [];
        foreach ($fields as $field) {
            foreach ($fs->get_area_files($contextid, $component, $field['filearea'], 0, 'filename', false) as $file) {
                $images[] = self::resolve_image($file);
            }
        }

        return $images;
    }

    /**
     * Resolve a single stored file to a readable image (data URI) or an explicitly
     * documented "unreadable" reason — never silently dropped (AC: "nicht-extrahierbare
     * Inhalte gelten als (teilweise) nicht unterstuetzt — explizit dokumentiert").
     *
     * @param stored_file $file The embedded file to resolve.
     * @return activity_context_image
     */
    private static function resolve_image(stored_file $file): activity_context_image {
        $mimetype = (string) $file->get_mimetype();
        if (!in_array($mimetype, self::ALLOWED_IMAGE_MIMETYPES, true)) {
            return activity_context_image::unreadable('activitycontext_image_unsupportedtype');
        }

        $fs = get_file_storage();
        if (!$fs->get_file_system()->is_file_readable_locally_by_storedfile($file)) {
            // The DB record exists but the physical content is missing from the file
            // pool (e.g. a lost filedir blob) — calling get_content() in that case
            // would emit a raw PHP warning from file_get_contents() straight onto the
            // Aufgabenprofil editor page instead of failing gracefully.
            return activity_context_image::unreadable('activitycontext_image_unreadable');
        }

        $content = $file->get_content();
        if ($content === false || $content === '') {
            return activity_context_image::unreadable('activitycontext_image_unreadable');
        }

        return activity_context_image::readable('data:' . $mimetype . ';base64,' . base64_encode($content));
    }
}
