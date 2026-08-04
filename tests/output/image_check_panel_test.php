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
 * Unit tests for the template-rendered Bildverständnis-Check panel
 * (issue #147, spec #138 Slice G).
 *
 * The panel UI is rendered from a mustache template instead of imperative
 * html_writer construction: run button, result region, a stored check's
 * diagnosis/suggestions/apply button and the stale warning all come from the
 * template, with the stored diagnosis display-formatted exactly as before.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\image_check;

/**
 * Tests for {@see image_check_panel}.
 *
 * @covers \local_ai_task_guide\output\image_check_panel
 */
final class image_check_panel_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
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
     * Create a real activity so the panel can resolve its module context for
     * the display formatting of the stored diagnosis.
     *
     * @return int The course module id.
     */
    private function real_cmid(): int {
        $course = $this->getDataGenerator()->create_course();

        return (int) $this->getDataGenerator()->create_module('assign', ['course' => $course->id])->cmid;
    }

    /**
     * Store an image check for the given cmid with diagnosis and suggestions.
     *
     * @param int $cmid The course module id.
     * @param string $diagnosis The diagnosis text.
     * @param string[] $suggestions The suggestion strings.
     * @return image_check The stored check.
     */
    private function store_check(int $cmid, string $diagnosis, array $suggestions): image_check {
        return image_check::store_for_cmid(
            $cmid,
            2,
            sha1('text'),
            json_encode([]),
            sha1('context'),
            $diagnosis,
            json_encode($suggestions)
        );
    }

    /**
     * Without a stored check the panel offers only the run button and the empty
     * result region — no diagnosis, no suggestions, no apply button.
     */
    public function test_without_stored_check_the_panel_offers_only_the_run_button(): void {
        $data = (new image_check_panel(123, null))->export_for_template($this->renderer());

        $this->assertSame(123, $data->cmid);
        $this->assertFalse($data->hascheck);

        $html = $this->renderer()->render_from_template('local_ai_task_guide/image_check', $data);

        $this->assertStringContainsString('data-region="imagecheck"', $html);
        $this->assertStringContainsString('data-cmid="123"', $html);
        $this->assertStringContainsString('data-action="imagecheck-run"', $html);
        $this->assertStringContainsString('data-region="imagecheck-result"', $html);
        $this->assertStringNotContainsString('data-region="imagecheck-suggestion"', $html);
        $this->assertStringNotContainsString('data-action="imagecheck-apply"', $html);
        $this->assertStringNotContainsString('alert-warning', $html);
    }

    /**
     * A stored check renders diagnosis, suggestion checkboxes and the apply
     * button from the template.
     */
    public function test_stored_check_renders_diagnosis_suggestions_and_apply_button(): void {
        $cmid = $this->real_cmid();
        $check = $this->store_check($cmid, 'Die Aufgabe zeigt ein Diagramm.', ['Bild beschreiben', 'Fachbegriffe erklären']);

        $data = (new image_check_panel($cmid, $check))->export_for_template($this->renderer());
        $this->assertTrue($data->hascheck);

        $html = $this->renderer()->render_from_template('local_ai_task_guide/image_check', $data);

        $this->assertStringContainsString('Die Aufgabe zeigt ein Diagramm.', $html);
        $this->assertStringContainsString('Bild beschreiben', $html);
        $this->assertStringContainsString('Fachbegriffe erklären', $html);
        $this->assertStringContainsString('data-region="imagecheck-suggestion"', $html);
        $this->assertStringContainsString('data-action="imagecheck-apply"', $html);
        $this->assertStringNotContainsString('alert-warning', $html);
    }

    /**
     * A stale stored check additionally renders the stale warning together with
     * the "weiterhin gültig" revalidate action: a sesskey-protected form posting
     * the revalidateimagecheck action back to manage_profile.php (issue #154).
     */
    public function test_stale_check_renders_the_stale_warning_and_revalidate_action(): void {
        $cmid = $this->real_cmid();
        $check = $this->store_check($cmid, 'Diagnose.', []);
        $check->set('status', image_check::STATUS_STALE);
        $check->update();

        $data = (new image_check_panel($cmid, $check))->export_for_template($this->renderer());
        $html = $this->renderer()->render_from_template('local_ai_task_guide/image_check', $data);

        $this->assertStringContainsString(get_string('imagecheck_stale_warning', 'local_ai_task_guide'), $html);
        $this->assertStringContainsString('data-region="imagecheck-stale"', $html);
        $this->assertStringContainsString('action=revalidateimagecheck', $html);
        $this->assertStringContainsString('data-action="imagecheck-revalidate"', $html);
        $this->assertStringContainsString(get_string('imagecheck_revalidate', 'local_ai_task_guide'), $html);
        $this->assertStringContainsString('name="sesskey"', $html);
    }

    /**
     * A current (non-stale) stored check shows neither the stale warning nor the
     * revalidate action.
     */
    public function test_current_check_renders_no_stale_warning_and_no_revalidate_action(): void {
        $cmid = $this->real_cmid();
        $check = $this->store_check($cmid, 'Diagnose.', []);

        $data = (new image_check_panel($cmid, $check))->export_for_template($this->renderer());
        $html = $this->renderer()->render_from_template('local_ai_task_guide/image_check', $data);

        $this->assertStringNotContainsString('data-region="imagecheck-stale"', $html);
        $this->assertStringNotContainsString('data-action="imagecheck-revalidate"', $html);
        $this->assertStringNotContainsString('alert-warning', $html);
    }

    /**
     * The stored diagnosis is exported through the shared display formatting
     * (message::format_for_display, same path as the bot messages, Issue #136):
     * sanitized HTML paragraphs instead of raw/escaped text (Bug-Jagd #92,
     * Runde 4 — raw Markdown markers must never reach the panel).
     */
    public function test_stored_diagnosis_is_display_formatted_html(): void {
        $cmid = $this->real_cmid();
        $check = $this->store_check($cmid, "Erster Absatz.\n\nZweiter Absatz.", []);

        $data = (new image_check_panel($cmid, $check))->export_for_template($this->renderer());
        $html = $this->renderer()->render_from_template('local_ai_task_guide/image_check', $data);

        $this->assertStringContainsString('Erster Absatz.', $html);
        $this->assertStringContainsString('Zweiter Absatz.', $html);
        $this->assertStringContainsString('<p', $html, 'display formatting must produce HTML paragraphs');
        $this->assertStringNotContainsString('&lt;p', $html);
    }

    /**
     * Suggestion text is template-escaped: no raw markup from the AI reaches
     * the page (the client-side fresh-run render escapes identically).
     */
    public function test_suggestion_text_is_escaped(): void {
        $cmid = $this->real_cmid();
        $check = $this->store_check($cmid, 'Diagnose.', ['<script>alert(1)</script>']);

        $data = (new image_check_panel($cmid, $check))->export_for_template($this->renderer());
        $html = $this->renderer()->render_from_template('local_ai_task_guide/image_check', $data);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }
}
