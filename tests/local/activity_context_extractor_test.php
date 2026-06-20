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
 * Unit tests for the Aktivitaetskontext-Extraktion (Issue #4).
 *
 * Covers the issue's fixture requirements: text-only, text with embedded images,
 * unreadable images, and missing instruction — using real `assign`/`page` modules
 * and the file API, exactly the generic Moodle DB-/File-API surface the extractor
 * is built against (no DOM-scraping, no per-modtype mocking).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\fixtures\multimodal_spike_image;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/multimodal_spike_image.php');

/**
 * Tests for {@see activity_context_extractor}.
 *
 * @covers \local_ai_task_guide\local\activity_context_extractor
 */
final class activity_context_extractor_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course and a module instance, returning its resolved cm_info.
     *
     * @param string $modname The module type, e.g. 'assign' or 'page'.
     * @param array $overrides Overrides for create_module() (e.g. 'intro', 'content').
     * @return \cm_info
     */
    private function create_activity(string $modname, array $overrides = []): \cm_info {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $module = $generator->create_module($modname, array_merge(['course' => $course->id], $overrides));

        $modinfo = get_fast_modinfo($course);

        return $modinfo->get_cm($module->cmid);
    }

    /**
     * Store a file into an activity's editor field area, as `file_postupdate_standard_editor()`
     * would after saving an editor field referencing it via `@@PLUGINFILE@@`.
     *
     * @param \cm_info $cm The activity to attach the file to.
     * @param string $filearea The editor field's filearea, e.g. 'intro' or 'content'.
     * @param string $filename The filename, including its extension (drives mimetype detection).
     * @param string $content The raw file content.
     * @return \stored_file
     */
    private function attach_file(\cm_info $cm, string $filearea, string $filename, string $content): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => $cm->context->id,
            'component' => 'mod_' . $cm->modname,
            'filearea' => $filearea,
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
    }

    /**
     * Text-only: description is extracted as plain text, no images are reported.
     *
     * Uses mod_assign, which has only an `intro` field (no `content`) — proving the
     * extractor handles modules that lack one of the two known editor fields.
     */
    public function test_extracts_title_and_description_for_text_only_activity(): void {
        $cm = $this->create_activity('assign', [
            'name' => 'Bruchrechnen Übung 3',
            'intro' => '<p>Loese die Aufgaben auf Seite 12.</p>',
            'introformat' => FORMAT_HTML,
        ]);

        $context = activity_context_extractor::extract($cm);

        $this->assertSame('Bruchrechnen Übung 3', $context->title);
        $this->assertStringContainsString('Loese die Aufgaben auf Seite 12.', $context->description);
        $this->assertSame([], $context->images);
    }

    /**
     * Both `intro` and `content` are extracted and joined, in that order — proving the
     * extractor checks for the field's presence rather than assuming a fixed module shape.
     */
    public function test_joins_intro_and_content_when_both_are_present(): void {
        $cm = $this->create_activity('page', [
            'intro' => '<p>Kurzbeschreibung</p>',
            'introformat' => FORMAT_HTML,
            'content' => '<p>Hauptinhalt der Seite</p>',
            'contentformat' => FORMAT_HTML,
        ]);

        $context = activity_context_extractor::extract($cm);

        $this->assertStringContainsString('Kurzbeschreibung', $context->description);
        $this->assertStringContainsString('Hauptinhalt der Seite', $context->description);
        $this->assertLessThan(
            strpos($context->description, 'Hauptinhalt der Seite'),
            strpos($context->description, 'Kurzbeschreibung')
        );
    }

    /**
     * Embedded images of an allowed mimetype are resolved to usable `data:` URIs —
     * the exact format proven by the multimodal spike (#1) and consumed by the `itt`
     * purpose's `image` option.
     */
    public function test_extracts_embedded_image_as_readable_data_uri(): void {
        $cm = $this->create_activity('page', [
            'content' => '<p>Schau dir das Bild an.</p><img src="@@PLUGINFILE@@/aufgabe.png" alt="Aufgabe">',
            'contentformat' => FORMAT_HTML,
        ]);
        $pngdata = multimodal_spike_image::render_png('KONTEXT');
        $this->attach_file($cm, 'content', 'aufgabe.png', $pngdata);

        $context = activity_context_extractor::extract($cm);

        $this->assertCount(1, $context->images);
        $image = $context->images[0];
        $this->assertTrue($image->is_readable());
        $this->assertSame('data:image/png;base64,' . base64_encode($pngdata), $image->datauri);
        $this->assertTrue($context->has_readable_images());
        $this->assertSame([$image], $context->readable_images());
    }

    /**
     * An embedded file of an unsupported mimetype (e.g. SVG — not in the connector's
     * allowed list) is reported as unreadable with an explicit reason, never silently
     * dropped (AC: "nicht-extrahierbare Inhalte ... explizit dokumentiert").
     */
    public function test_reports_unsupported_mimetype_as_unreadable_with_reason(): void {
        $cm = $this->create_activity('page', [
            'content' => '<img src="@@PLUGINFILE@@/diagramm.svg" alt="Diagramm">',
            'contentformat' => FORMAT_HTML,
        ]);
        $this->attach_file($cm, 'content', 'diagramm.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $context = activity_context_extractor::extract($cm);

        $this->assertCount(1, $context->images);
        $image = $context->images[0];
        $this->assertFalse($image->is_readable());
        $this->assertNull($image->datauri);
        $this->assertSame('activitycontext_image_unsupportedtype', $image->errorlangstring);
        $this->assertFalse($context->has_readable_images());
        $this->assertSame([], $context->readable_images());
    }

    /**
     * An empty stored file (e.g. a corrupted upload) is reported as unreadable rather
     * than producing a useless empty data URI.
     */
    public function test_reports_unreadable_content_as_unreadable_with_reason(): void {
        $cm = $this->create_activity('page', [
            'content' => '<img src="@@PLUGINFILE@@/leer.png" alt="Leer">',
            'contentformat' => FORMAT_HTML,
        ]);
        $this->attach_file($cm, 'content', 'leer.png', '');

        $context = activity_context_extractor::extract($cm);

        $this->assertCount(1, $context->images);
        $this->assertFalse($context->images[0]->is_readable());
        $this->assertSame('activitycontext_image_unreadable', $context->images[0]->errorlangstring);
    }

    /**
     * A stored file whose DB record exists but whose physical content is missing
     * from the file pool (e.g. a filedir blob that was lost/never synced) must be
     * reported as unreadable, not crash the Aufgabenprofil editor with a raw PHP
     * warning from file_get_contents() — the gear-icon bug reported in issue #46.
     */
    public function test_reports_missing_filedir_content_as_unreadable_without_warning(): void {
        $cm = $this->create_activity('page', [
            'content' => '<img src="@@PLUGINFILE@@/kaputt.png" alt="Kaputt">',
            'contentformat' => FORMAT_HTML,
        ]);
        $file = $this->attach_file($cm, 'content', 'kaputt.png', 'not actually a png, but non-empty');
        $fs = get_file_storage();
        unlink($fs->get_file_system()->get_local_path_from_storedfile($file));

        $context = activity_context_extractor::extract($cm);

        $this->assertCount(1, $context->images);
        $this->assertFalse($context->images[0]->is_readable());
        $this->assertSame('activitycontext_image_unreadable', $context->images[0]->errorlangstring);
    }

    /**
     * Missing instruction: an activity without intro/content yields an empty description
     * and no images — handled explicitly, not as an error (AC: "fehlende Instruktion").
     */
    public function test_empty_description_and_no_images_when_instruction_is_missing(): void {
        // A whitespace-only intro: real-world "no instruction filled in" case. An actually
        // empty string would make the module generator fill in a placeholder default
        // (`module_generator::create_common_module_data()`), masking the scenario.
        $cm = $this->create_activity('assign', [
            'name' => 'Ohne Beschreibung',
            'intro' => ' ',
            'introformat' => FORMAT_HTML,
        ]);

        $context = activity_context_extractor::extract($cm);

        $this->assertSame('Ohne Beschreibung', $context->title);
        $this->assertSame('', $context->description);
        $this->assertSame([], $context->images);
    }

    /**
     * Mixed content: readable and unreadable images are both reported, in encounter order —
     * the prompt builder must be able to use only the readable ones while the explicit
     * unreadable reasons remain available for diagnostics (#9 Kontextdiagnose).
     */
    public function test_reports_mixed_readable_and_unreadable_images_in_encounter_order(): void {
        $cm = $this->create_activity('page', [
            'content' => '<img src="@@PLUGINFILE@@/a-erstes.png"><img src="@@PLUGINFILE@@/b-zweites.svg">',
            'contentformat' => FORMAT_HTML,
        ]);
        $pngdata = multimodal_spike_image::render_png('ERSTES');
        $this->attach_file($cm, 'content', 'a-erstes.png', $pngdata);
        $this->attach_file($cm, 'content', 'b-zweites.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $context = activity_context_extractor::extract($cm);

        $this->assertCount(2, $context->images);
        $this->assertTrue($context->images[0]->is_readable());
        $this->assertFalse($context->images[1]->is_readable());
        $this->assertCount(1, $context->readable_images());
        $this->assertSame($context->images[0], $context->readable_images()[0]);
    }
}
