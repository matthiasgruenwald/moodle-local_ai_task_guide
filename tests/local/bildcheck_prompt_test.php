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
 * Unit tests for the Bildverständnis-Check prompt builder and response parser (Issue #196).
 *
 * Fast, DB-free tests for pure functions over the activity context — mirroring
 * {@see \local_ai_task_guide\local\summary_builder_test}, which follows the same
 * "prefer deep, testable modules" pattern (PRD Testing Decisions).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

/**
 * Tests for {@see bildcheck_prompt}.
 *
 * @covers \local_ai_task_guide\local\bildcheck_prompt
 */
final class bildcheck_prompt_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Build an activity context from a description and readable image data URIs.
     *
     * @param string $description The activity description text.
     * @param string[] $imagedatauris Data URIs of readable embedded images.
     * @param int $unreadablecount Additional unreadable images to include.
     * @return activity_context
     */
    private function make_context(string $description, array $imagedatauris = [], int $unreadablecount = 0): activity_context {
        $images = array_map(
            static fn(string $datauri) => activity_context_image::readable($datauri),
            $imagedatauris
        );
        for ($i = 0; $i < $unreadablecount; $i++) {
            $images[] = activity_context_image::unreadable('imagecheck_error_generic');
        }
        return new activity_context('Aktivität', $description, $images);
    }

    public function test_build_diagnosis_prompt_without_images(): void {
        $prompt = bildcheck_prompt::build_diagnosis_prompt($this->make_context('Beschreibung der Aufgabe'));

        $this->assertStringContainsString('Du bist ein didaktischer Assistent für Moodle-Aktivitäten.', $prompt);
        $this->assertStringContainsString("\"\"\"\nBeschreibung der Aufgabe\n\"\"\"", $prompt);
        $this->assertStringContainsString('Die Aktivität enthält keine eingebetteten Bilder.', $prompt);
        $this->assertStringContainsString('Beschreibe, wie du die Aufgabenstellung interpretierst.', $prompt);
        $this->assertStringContainsString('DIAGNOSE', $prompt);
        $this->assertStringContainsString('VORSCHLAEGE', $prompt);
        $this->assertStringNotContainsString('Das erste Bild ist dieser Anfrage beigefügt.', $prompt);
    }

    public function test_build_diagnosis_prompt_counts_readable_images_only(): void {
        $prompt = bildcheck_prompt::build_diagnosis_prompt(
            $this->make_context('Beschreibung', ['data:image/png;base64,AAA', 'data:image/png;base64,BBB'], 1)
        );

        $this->assertStringContainsString('Die Aktivität enthält 2 eingebettete(s) Bild(er).', $prompt);
        $this->assertStringContainsString('Das erste Bild ist dieser Anfrage beigefügt.', $prompt);
        $this->assertStringContainsString(
            'Beschreibe, wie du das Bild im Verhältnis zur Aufgabenstellung interpretierst.',
            $prompt
        );
    }

    public function test_parse_response_extracts_diagnosis_and_suggestions(): void {
        $content = "DIAGNOSE: Das Bild zeigt ein Diagramm.\n\nVORSCHLAEGE:\n1. Achsen beschriften\n2. Legende ergänzen";

        [$diagnosis, $suggestions] = bildcheck_prompt::parse_response($content);

        $this->assertSame('Das Bild zeigt ein Diagramm.', $diagnosis);
        $this->assertSame(['Achsen beschriften', 'Legende ergänzen'], $suggestions);
    }

    public function test_parse_response_strips_markdown_decorations_from_sections(): void {
        // Regression (Bug-Jagd #92, Runde 4): Modelle dekorieren die Sektions-
        // labels mit Markdown-Bold; die Marker duerfen weder in der Diagnose
        // noch in den Vorschlaegen landen.
        $content = "**DIAGNOSE:** Das Bild zeigt ein Diagramm.\n\n2. **VORSCHLAEGE:**\n"
            . "1. **Achsen beschriften**\n2. Legende ergänzen";

        [$diagnosis, $suggestions] = bildcheck_prompt::parse_response($content);

        $this->assertSame('Das Bild zeigt ein Diagramm.', $diagnosis);
        $this->assertSame(['Achsen beschriften', 'Legende ergänzen'], $suggestions);
    }

    public function test_parse_response_without_sections_keeps_content_as_diagnosis(): void {
        [$diagnosis, $suggestions] = bildcheck_prompt::parse_response('Freitext-Antwort ohne Abschnitte.');

        $this->assertSame('Freitext-Antwort ohne Abschnitte.', $diagnosis);
        $this->assertSame([], $suggestions);
    }

    public function test_parse_response_without_vorschlaege_yields_no_suggestions(): void {
        [$diagnosis, $suggestions] = bildcheck_prompt::parse_response('DIAGNOSE: Nur ein Diagnose-Abschnitt.');

        $this->assertSame('Nur ein Diagnose-Abschnitt.', $diagnosis);
        $this->assertSame([], $suggestions);
    }

    public function test_parse_response_strips_numbering_and_skips_empty_lines(): void {
        $content = "DIAGNOSE: Diagnose.\nVORSCHLAEGE:\n1. Erster Punkt\n\n2) Zweiter Punkt\n   \n- Unnummerierter Punkt";

        [, $suggestions] = bildcheck_prompt::parse_response($content);

        $this->assertSame(['Erster Punkt', 'Zweiter Punkt', '- Unnummerierter Punkt'], $suggestions);
    }
}
