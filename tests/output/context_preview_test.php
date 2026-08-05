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
 * Unit tests for context_preview renderable (Issue #9).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\local\activity_context;
use local_ai_task_guide\local\activity_context_image;
use local_ai_task_guide\local\context_diagnosis;


/**
 * Tests for {@see context_preview}.
 *
 * @covers \local_ai_task_guide\output\context_preview
 */
final class context_preview_test extends \advanced_testcase {
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Get the core renderer used by template tests.
     *
     * @return \renderer_base
     */
    private function renderer(): \renderer_base {
        global $PAGE;
        return $PAGE->get_renderer('core');
    }

    /**
     * Build a diagnosis with no findings.
     *
     * @return context_diagnosis
     */
    private function green_diagnosis(): context_diagnosis {
        $ctx = new activity_context('T', 'D', []);
        return context_diagnosis::build($ctx, 'Prompt.', true, 'Mathebot', 'Hallo!', 'icon1');
    }

    /**
     * Export enthält Titel und Beschreibung.
     */
    public function test_export_shows_title_and_description(): void {
        $ctx  = new activity_context('Bruchrechnen', 'Löse die Aufgabe.', []);
        $diag = $this->green_diagnosis();

        $data = (new context_preview($ctx, $diag))->export_for_template($this->renderer());

        $this->assertSame('Bruchrechnen', $data->title);
        $this->assertSame('Löse die Aufgabe.', $data->description);
    }

    /**
     * Readable Bilder landen als src-Arrays im Export.
     */
    public function test_export_includes_readable_image_thumbnails(): void {
        $ctx = new activity_context('T', 'D', [
            activity_context_image::readable('data:image/png;base64,abc'),
            activity_context_image::readable('data:image/jpeg;base64,xyz'),
        ]);
        $diag = context_diagnosis::build($ctx, 'Prompt.', true, 'Mathebot', 'Hallo!', 'icon1');

        $data = (new context_preview($ctx, $diag))->export_for_template($this->renderer());

        $this->assertTrue($data->hasimages);
        $this->assertCount(2, $data->images);
        $this->assertSame('data:image/png;base64,abc', $data->images[0]['src']);
        $this->assertSame('data:image/jpeg;base64,xyz', $data->images[1]['src']);
    }

    /**
     * Unreadable Bilder erscheinen als Fehlermeldungen, nicht als src.
     */
    public function test_export_shows_errors_for_unreadable_images(): void {
        $ctx = new activity_context('T', 'D', [
            activity_context_image::unreadable('activitycontext_image_unreadable'),
        ]);
        $diag = context_diagnosis::build($ctx, 'Prompt.', true, 'Mathebot', 'Hallo!', 'icon1');

        $data = (new context_preview($ctx, $diag))->export_for_template($this->renderer());

        $this->assertTrue($data->haserrors);
        $this->assertCount(1, $data->errors);
        $this->assertArrayHasKey('message', $data->errors[0]);
    }

    /**
     * Export enthält Diagnoselevel und Findings.
     */
    public function test_export_carries_diagnosis_level_and_findings(): void {
        $ctx  = new activity_context('T', '', []);
        $diag = context_diagnosis::build($ctx, '', true, 'Mathebot', 'Hallo!', 'icon1');

        $data = (new context_preview($ctx, $diag))->export_for_template($this->renderer());

        $this->assertSame(context_diagnosis::LEVEL_RED, $data->diagnosis->level);
        $this->assertNotEmpty($data->diagnosis->findings);
    }

    /**
     * Export enthält Label für die aufklappbare Beschreibung.
     */
    public function test_export_includes_description_show_label(): void {
        $ctx  = new activity_context('T', 'D', []);
        $diag = $this->green_diagnosis();

        $data = (new context_preview($ctx, $diag))->export_for_template($this->renderer());

        $this->assertNotEmpty($data->descriptionshowlabel);
    }

    /**
     * Diagnose-Badge und Findings werden mit Bootstrap-Klassen gerendert statt mit
     * eigenem custom CSS (Issue #21: Design-Konformität).
     */
    public function test_render_uses_bootstrap_badge_and_list_group_for_diagnosis(): void {
        $ctx  = new activity_context('T', '', []);
        $diag = context_diagnosis::build($ctx, '', true, 'Mathebot', 'Hallo!', 'icon1');

        $renderer = $this->renderer();
        $data = (new context_preview($ctx, $diag))->export_for_template($renderer);
        $html = $renderer->render_from_template('local_ai_task_guide/context_preview', $data);

        $this->assertStringContainsString('text-bg-danger', $html);
        $this->assertStringContainsString('list-group-item-danger', $html);
        $this->assertStringContainsString('list-group-item-warning', $html);
    }

    /**
     * N Befunde rendern genau eine Befund-Liste mit N Einträgen (Issue #158:
     * die verschachtelte Findings-Schleife renderte N Listen mit je N Einträgen).
     *
     * @dataProvider findings_count_provider
     * @param string $description The activity description (empty triggers diagnosis_noinstruction).
     * @param string $prompt The Aufgabenprofil prompt (empty triggers diagnosis_noprompt).
     * @param bool $available Whether the activity record exists (false triggers diagnosis_unavailable).
     * @param bool $unreadableimage Whether an unreadable image is present (triggers diagnosis_unreadableimage).
     * @param int $expectedfindings The number of findings the diagnosis must produce.
     */
    public function test_render_shows_one_findings_list_with_exactly_n_items(
        string $description,
        string $prompt,
        bool $available,
        bool $unreadableimage,
        int $expectedfindings
    ): void {
        $images = $unreadableimage
            ? [activity_context_image::unreadable('activitycontext_image_unreadable')]
            : [];
        $ctx  = new activity_context('T', $description, $images);
        // Titel/Opener/Icon leer, damit diagnosis_noidentity in jedem Fall zaehlt.
        $diag = context_diagnosis::build($ctx, $prompt, $available, '', '', '');
        $this->assertCount($expectedfindings, $diag->findings());

        $renderer = $this->renderer();
        $data = (new context_preview($ctx, $diag))->export_for_template($renderer);
        $html = $renderer->render_from_template('local_ai_task_guide/context_preview', $data);

        $this->assertSame(
            1,
            substr_count($html, 'context-diagnosis-findings list-group'),
            'Exactly one findings list must be rendered'
        );
        $this->assertSame(
            $expectedfindings,
            substr_count($html, 'context-diagnosis-finding list-group-item'),
            'Exactly one list item per finding must be rendered'
        );
    }

    /**
     * Befund-Kombinationen von 1 bis 5 — deckt jede Diagnose-Regel ab.
     *
     * @return array
     */
    public static function findings_count_provider(): array {
        return [
            '1 Befund (nur noidentity)' => ['D', 'Prompt.', true, false, 1],
            '2 Befunde (noprompt, noidentity)' => ['D', '', true, false, 2],
            '3 Befunde (noprompt, unreadableimage, noidentity)' => ['D', '', true, true, 3],
            '4 Befunde (noprompt, noinstruction, unreadableimage, noidentity)' => ['', '', true, true, 4],
            '5 Befunde (unavailable, noprompt, noinstruction, unreadableimage, noidentity)' => ['', '', false, true, 5],
        ];
    }

    /**
     * Die Diagnoselevel-Booleans sind wechselseitig exklusiv (genau einer ist true).
     */
    public function test_export_diagnosis_level_booleans_are_mutually_exclusive(): void {
        foreach (
            [
            [context_diagnosis::LEVEL_GREEN, new activity_context('T', 'D', []), 'Prompt.', true],
            [context_diagnosis::LEVEL_YELLOW, new activity_context('T', '', []), 'Prompt.', true],
            [context_diagnosis::LEVEL_RED, new activity_context('T', 'D', []), '', true],
            ] as [$expectedlevel, $ctx, $prompt, $available]
        ) {
            $diag = context_diagnosis::build($ctx, $prompt, $available, 'Mathebot', 'Hallo!', 'icon1');
            $data = (new context_preview($ctx, $diag))->export_for_template($this->renderer());

            $truecount = (int) $data->diagnosis->isgreen + (int) $data->diagnosis->isyellow + (int) $data->diagnosis->isred;
            $this->assertSame(1, $truecount, "Expected exactly one level bool for $expectedlevel");
            $this->assertSame($expectedlevel, $data->diagnosis->level);
        }
    }
}
