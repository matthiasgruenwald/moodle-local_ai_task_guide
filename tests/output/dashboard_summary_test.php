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
 * Unit tests for the Aufgabenchatbot-Dashboard's "Zusammenfassung" widget exported template data.
 *
 * Covers acceptance criterion "Zusammenfassung wird mit Zeitstempel und Ersteller
 * gespeichert ... und ist direkt zugaenglich" from issue #6 — the widget must
 * surface the stored content plus a localized creator/date line, or an explicit
 * empty state when nothing has been generated yet.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\summary;


/**
 * Tests for {@see dashboard_summary}.
 *
 * @covers \local_ai_task_guide\output\dashboard_summary
 */
final class dashboard_summary_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * A stored Zusammenfassung is exported with its content plus a localized
     * "Created by {creator} on {date}" line built from `usermodified`/`timemodified`
     * — exactly what makes it "direkt zugaenglich, mit Zeitstempel und Ersteller".
     */
    public function test_exports_stored_summary_with_content_and_creator_meta(): void {
        global $PAGE;

        $creator = $this->getDataGenerator()->create_user(['firstname' => 'Mara', 'lastname' => 'Lehrer']);
        $this->setUser($creator);

        $stored = summary::store_for_cmid(42, 'Die Schüler:innen fragten häufig nach Aufgabe 2.');

        $widget = new dashboard_summary($stored, \context_system::instance());
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->hassummary);
        $this->assertStringContainsString('Die Schüler:innen fragten häufig nach Aufgabe 2.', $data->content);
        // Regression (Bug-Jagd #92, zweite Runde): der Inhalt laeuft durch
        // format_for_display und wird als sanitisiertes HTML exportiert, nie
        // als escaped Roh-Markup.
        $this->assertStringNotContainsString('&lt;', $data->content);
        $this->assertSame(
            get_string('dashboard_summary_meta', 'local_ai_task_guide', (object) [
                'creator' => fullname($creator),
                'date' => userdate((int) $stored->get('timemodified')),
            ]),
            $data->meta
        );
    }

    /**
     * Without a stored Zusammenfassung, the widget exports the empty-state label
     * — "ohne erst einzelne Chats zu oeffnen" still needs an explicit message.
     */
    public function test_exports_empty_state_when_no_summary_exists(): void {
        global $PAGE;

        $widget = new dashboard_summary(null, \context_system::instance());
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->hassummary);
        $this->assertSame(get_string('dashboard_summary_empty', 'local_ai_task_guide'), $data->emptylabel);
    }

    /**
     * A non-empty stored Zusammenfassungs-Schwerpunkt is exported as an additional
     * line, alongside the existing creator/date meta line (Issue #64 acceptance
     * criterion).
     */
    public function test_exports_focus_line_when_focus_is_nonempty(): void {
        global $PAGE;

        $this->setUser($this->getDataGenerator()->create_user());
        $stored = summary::store_for_cmid(43, 'Zusammenfassungstext.', 'Schüleräußerungen stärker gewichten');

        $widget = new dashboard_summary($stored, \context_system::instance());
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->hasfocus);
        $this->assertSame(
            get_string('dashboard_summary_focus', 'local_ai_task_guide', 'Schüleräußerungen stärker gewichten'),
            $data->focus
        );
    }

    /**
     * An empty stored focus adds no extra line/information — the common case must
     * stay as concise as before (Issue #64 acceptance criterion: regression
     * against unnecessary UI output).
     */
    public function test_exports_no_focus_line_when_focus_is_empty(): void {
        global $PAGE;

        $this->setUser($this->getDataGenerator()->create_user());
        $stored = summary::store_for_cmid(44, 'Zusammenfassungstext.');

        $widget = new dashboard_summary($stored, \context_system::instance());
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->hasfocus);
        $this->assertObjectNotHasProperty('focus', $data);
    }

    /**
     * A whitespace-only stored focus must not be shown as "used" — it never
     * affected the prompt either (see summary_builder::build_prompt(), which
     * applies the same trim check), so the display must not claim otherwise.
     */
    public function test_exports_no_focus_line_when_focus_is_whitespace_only(): void {
        global $PAGE;

        $this->setUser($this->getDataGenerator()->create_user());
        $stored = summary::store_for_cmid(45, 'Zusammenfassungstext.', '   ');

        $widget = new dashboard_summary($stored, \context_system::instance());
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->hasfocus);
        $this->assertObjectNotHasProperty('focus', $data);
    }
}
