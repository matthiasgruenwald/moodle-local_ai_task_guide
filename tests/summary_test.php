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
 * Unit tests for the Unterrichts-Zusammenfassung persistent.
 *
 * Covers acceptance criteria from issue #6: "Zusammenfassung wird mit
 * Zeitstempel und Ersteller gespeichert und ist manuell aktualisierbar (kein
 * Auto-Refresh)" and "Zusammenfassung ist direkt zugaenglich, ohne erst
 * einzelne Chats zu oeffnen" — exactly one stored Zusammenfassung per
 * Aktivitaet, overwritten in place on manual update so the timestamp/creator
 * always reflect the latest generation.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see summary}.
 *
 * @covers \local_ai_task_guide\summary
 */
final class summary_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * No Zusammenfassung exists yet for an activity that was never summarized.
     */
    public function test_no_summary_exists_for_unsummarized_activity(): void {
        $this->assertNull(summary::get_for_cmid(101));
    }

    /**
     * Storing a Zusammenfassung for the first time creates it with content and creator.
     */
    public function test_store_creates_summary_with_content_and_creator(): void {
        $teacher = $this->getDataGenerator()->create_user();
        $this->setUser($teacher);

        $summary = summary::store_for_cmid(101, 'Die Klasse hat vor allem nach Bruchrechnung gefragt.');

        $this->assertTrue($summary->get('id') > 0);
        $this->assertSame(101, $summary->get('cmid'));
        $this->assertSame('Die Klasse hat vor allem nach Bruchrechnung gefragt.', $summary->get('content'));
        $this->assertSame((int) $teacher->id, (int) $summary->get('usermodified'));
        $this->assertGreaterThan(0, $summary->get('timecreated'));
        $this->assertGreaterThan(0, $summary->get('timemodified'));

        $reloaded = summary::get_for_cmid(101);
        $this->assertNotNull($reloaded);
        $this->assertSame($summary->get('id'), $reloaded->get('id'));
    }

    /**
     * Updating the Zusammenfassung overwrites the existing record in place — exactly one
     * stored Zusammenfassung per activity, manually refreshed (no history of old versions
     * in V1; "manuell aktualisierbar (kein Auto-Refresh)").
     */
    public function test_store_updates_existing_summary_in_place(): void {
        $first = $this->getDataGenerator()->create_user();
        $this->setUser($first);
        $original = summary::store_for_cmid(202, 'Erste Fassung der Zusammenfassung.');

        $second = $this->getDataGenerator()->create_user();
        $this->setUser($second);
        $updated = summary::store_for_cmid(202, 'Aktualisierte Zusammenfassung nach weiteren Chats.');

        $this->assertSame($original->get('id'), $updated->get('id'));
        $this->assertSame('Aktualisierte Zusammenfassung nach weiteren Chats.', $updated->get('content'));
        $this->assertSame((int) $second->id, (int) $updated->get('usermodified'));
        $this->assertSame(1, summary::count_records(['cmid' => 202]));

        $reloaded = summary::get_for_cmid(202);
        $this->assertSame('Aktualisierte Zusammenfassung nach weiteren Chats.', $reloaded->get('content'));
        $this->assertSame((int) $second->id, (int) $reloaded->get('usermodified'));
    }

    /**
     * Zusammenfassungen are scoped per activity — different activities get independent records.
     */
    public function test_summaries_are_scoped_per_activity(): void {
        summary::store_for_cmid(301, 'Zusammenfassung fuer Aktivitaet 301.');
        summary::store_for_cmid(302, 'Zusammenfassung fuer Aktivitaet 302.');

        $this->assertSame('Zusammenfassung fuer Aktivitaet 301.', summary::get_for_cmid(301)->get('content'));
        $this->assertSame('Zusammenfassung fuer Aktivitaet 302.', summary::get_for_cmid(302)->get('content'));
    }

    /**
     * An empty Zusammenfassung is rejected — defense in depth, mirrors message::validate_message.
     */
    public function test_empty_content_is_rejected(): void {
        $this->expectException(\core\invalid_persistent_exception::class);
        summary::store_for_cmid(401, '   ');
    }

    /**
     * The Zusammenfassungs-Schwerpunkt actually used for a generation (Default or
     * Override) is persisted alongside the content, so it stays traceable
     * afterwards (Issue #64 acceptance criterion).
     */
    public function test_store_persists_focus_alongside_content(): void {
        $summary = summary::store_for_cmid(501, 'Zusammenfassung.', 'Schüleräußerungen stärker gewichten');

        $this->assertSame('Schüleräußerungen stärker gewichten', $summary->get('focus'));

        $reloaded = summary::get_for_cmid(501);
        $this->assertSame('Schüleräußerungen stärker gewichten', $reloaded->get('focus'));
    }

    /**
     * Overwriting an existing Zusammenfassung updates the stored focus too — the
     * previous run's focus must not linger once a new one was used.
     */
    public function test_store_updates_focus_on_existing_summary(): void {
        summary::store_for_cmid(502, 'Erste Fassung.', 'Erster Schwerpunkt');
        $updated = summary::store_for_cmid(502, 'Zweite Fassung.', 'Zweiter Schwerpunkt');

        $this->assertSame('Zweiter Schwerpunkt', $updated->get('focus'));

        $reloaded = summary::get_for_cmid(502);
        $this->assertSame('Zweiter Schwerpunkt', $reloaded->get('focus'));
    }

    /**
     * An empty focus is a valid, non-erroneous state — unlike `content`, which
     * must not be empty (Issue #64 acceptance criterion).
     */
    public function test_empty_focus_is_a_valid_state(): void {
        $summary = summary::store_for_cmid(503, 'Zusammenfassung ohne Schwerpunkt.');

        $this->assertSame('', $summary->get('focus'));
    }
}
