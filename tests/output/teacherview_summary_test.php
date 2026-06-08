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
 * Unit tests for the Lehreransicht's "Zusammenfassung" widget exported template data.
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

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see teacherview_summary}.
 *
 * @covers \local_ai_task_guide\output\teacherview_summary
 */
final class teacherview_summary_test extends \advanced_testcase {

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

        $widget = new teacherview_summary($stored);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->hassummary);
        $this->assertSame('Die Schüler:innen fragten häufig nach Aufgabe 2.', $data->content);
        $this->assertSame(
            get_string('teacherview_summary_meta', 'local_ai_task_guide', (object) [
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

        $widget = new teacherview_summary(null);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->hassummary);
        $this->assertSame(get_string('teacherview_summary_empty', 'local_ai_task_guide'), $data->emptylabel);
    }
}
