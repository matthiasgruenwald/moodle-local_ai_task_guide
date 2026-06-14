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
 * Unit tests for context_diagnosis (Issue #9).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see context_diagnosis}.
 *
 * @covers \local_ai_task_guide\local\context_diagnosis
 */
final class context_diagnosis_test extends \advanced_testcase {

    /**
     * Build a minimal readable activity_context.
     */
    private function readable_context(string $title = 'Aufgabe', string $description = 'Löse x+2=5.'): activity_context {
        return new activity_context($title, $description, []);
    }

    /**
     * Text-only, prompt vorhanden → Grün, keine Findings.
     */
    public function test_green_when_prompt_and_description_present_text_only(): void {
        $ctx = $this->readable_context();
        $diag = context_diagnosis::build($ctx, 'Hilf bei Bruchrechnen.', true, 'Mathebot', 'Hallo!', 'icon1');

        $this->assertSame(context_diagnosis::LEVEL_GREEN, $diag->overall_level());
        $this->assertEmpty($diag->findings());
        $this->assertTrue($diag->is_green());
    }

    /**
     * Text + readable Bilder, prompt vorhanden → Grün.
     */
    public function test_green_when_prompt_description_and_readable_images_present(): void {
        $ctx = new activity_context('Aufgabe', 'Beschreibung', [
            activity_context_image::readable('data:image/png;base64,abc'),
        ]);
        $diag = context_diagnosis::build($ctx, 'Prompt.', true, 'Mathebot', 'Hallo!', 'icon1');

        $this->assertSame(context_diagnosis::LEVEL_GREEN, $diag->overall_level());
        $this->assertEmpty($diag->findings());
    }

    /**
     * Fehlende Instruktion → Gelb, Finding diagnosis_noinstruction.
     */
    public function test_yellow_when_description_empty(): void {
        $ctx = new activity_context('Aufgabe', '', []);
        $diag = context_diagnosis::build($ctx, 'Prompt.', true, 'Mathebot', 'Hallo!', 'icon1');

        $this->assertSame(context_diagnosis::LEVEL_YELLOW, $diag->overall_level());
        $levels = array_column($diag->findings(), 'level');
        $keys   = array_column($diag->findings(), 'langkey');
        $this->assertContains(context_diagnosis::LEVEL_YELLOW, $levels);
        $this->assertContains('diagnosis_noinstruction', $keys);
    }

    /**
     * Mindestens 1 unreadable Bild → Gelb, Finding diagnosis_unreadableimage.
     */
    public function test_yellow_when_unreadable_images_present(): void {
        $ctx = new activity_context('Aufgabe', 'Beschreibung', [
            activity_context_image::unreadable('activitycontext_image_unreadable'),
        ]);
        $diag = context_diagnosis::build($ctx, 'Prompt.', true, 'Mathebot', 'Hallo!', 'icon1');

        $this->assertSame(context_diagnosis::LEVEL_YELLOW, $diag->overall_level());
        $keys = array_column($diag->findings(), 'langkey');
        $this->assertContains('diagnosis_unreadableimage', $keys);
    }

    /**
     * Leerer Prompt → Rot, Finding diagnosis_noprompt.
     */
    public function test_red_when_prompt_empty(): void {
        $ctx = $this->readable_context();
        $diag = context_diagnosis::build($ctx, '', true, 'Mathebot', 'Hallo!', 'icon1');

        $this->assertSame(context_diagnosis::LEVEL_RED, $diag->overall_level());
        $keys = array_column($diag->findings(), 'langkey');
        $this->assertContains('diagnosis_noprompt', $keys);
    }

    /**
     * Null-Prompt (kein Aufgabenprofil) → Rot, Finding diagnosis_noprompt.
     */
    public function test_red_when_prompt_null(): void {
        $ctx = $this->readable_context();
        $diag = context_diagnosis::build($ctx, null, true, 'Mathebot', 'Hallo!', 'icon1');

        $this->assertSame(context_diagnosis::LEVEL_RED, $diag->overall_level());
        $keys = array_column($diag->findings(), 'langkey');
        $this->assertContains('diagnosis_noprompt', $keys);
    }

    /**
     * Aktivität nicht verfügbar → Rot, Finding diagnosis_unavailable.
     */
    public function test_red_when_activity_unavailable(): void {
        $ctx = new activity_context('', '', []);
        $diag = context_diagnosis::build($ctx, 'Prompt.', false, 'Mathebot', 'Hallo!', 'icon1');

        $this->assertSame(context_diagnosis::LEVEL_RED, $diag->overall_level());
        $keys = array_column($diag->findings(), 'langkey');
        $this->assertContains('diagnosis_unavailable', $keys);
    }

    /**
     * Keine Bilder vorhanden (text-only) → kein Image-Finding, keine Verschlechterung.
     */
    public function test_no_finding_for_text_only_without_images(): void {
        $ctx = new activity_context('Aufgabe', 'Beschreibung', []);
        $diag = context_diagnosis::build($ctx, 'Prompt.', true, 'Mathebot', 'Hallo!', 'icon1');

        $keys = array_column($diag->findings(), 'langkey');
        $this->assertNotContains('diagnosis_unreadableimage', $keys);
        $this->assertSame(context_diagnosis::LEVEL_GREEN, $diag->overall_level());
    }

    /**
     * Rot schlägt Gelb: gleichzeitig leerer Prompt und leere Beschreibung → Rot.
     */
    public function test_red_beats_yellow_when_both_noprompt_and_noinstruction(): void {
        $ctx = new activity_context('Aufgabe', '', []);
        $diag = context_diagnosis::build($ctx, '', true, 'Mathebot', 'Hallo!', 'icon1');

        $this->assertSame(context_diagnosis::LEVEL_RED, $diag->overall_level());
        $keys = array_column($diag->findings(), 'langkey');
        $this->assertContains('diagnosis_noprompt', $keys);
        $this->assertContains('diagnosis_noinstruction', $keys);
    }

    /**
     * Anzeigetitel, Opener und Icon alle leer → Gelb, Finding diagnosis_noidentity —
     * issue #19 UAT Phase 8 found this stayed Grün, even though students then get
     * no greeting and the bot has no recognizable name.
     */
    public function test_yellow_when_title_opener_and_icon_all_empty(): void {
        $ctx = $this->readable_context();
        $diag = context_diagnosis::build($ctx, 'Prompt.', true, '', '', '');

        $this->assertSame(context_diagnosis::LEVEL_YELLOW, $diag->overall_level());
        $keys = array_column($diag->findings(), 'langkey');
        $this->assertContains('diagnosis_noidentity', $keys);
    }

    /**
     * Sobald mindestens eines von Anzeigetitel/Opener/Icon gesetzt ist, entfällt
     * diagnosis_noidentity.
     */
    public function test_no_noidentity_finding_when_title_is_set(): void {
        $ctx = $this->readable_context();
        $diag = context_diagnosis::build($ctx, 'Prompt.', true, 'Mathebot', '', '');

        $keys = array_column($diag->findings(), 'langkey');
        $this->assertNotContains('diagnosis_noidentity', $keys);
        $this->assertSame(context_diagnosis::LEVEL_GREEN, $diag->overall_level());
    }
}
