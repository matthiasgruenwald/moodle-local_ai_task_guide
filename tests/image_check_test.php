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
 * Unit tests for the image_check persistent (Issue #11, V1.x).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

/**
 * Tests for {@see image_check}.
 *
 * @covers \local_ai_task_guide\image_check
 */
final class image_check_test extends \advanced_testcase {
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    public function test_get_for_cmid_returns_null_when_no_record(): void {
        $this->assertNull(image_check::get_for_cmid(999));
    }

    public function test_store_for_cmid_creates_record(): void {
        $check = image_check::store_for_cmid(
            42,
            7,
            'texthash1',
            '["imghash1"]',
            'contexthash1',
            'Diagnose-Text',
            '["Vorschlag 1"]'
        );

        $this->assertNotEquals(0, $check->get('id'));
        $this->assertSame(42, (int) $check->get('cmid'));
        $this->assertSame(7, (int) $check->get('userid'));
        $this->assertSame('Diagnose-Text', $check->get('diagnosis'));
        $this->assertSame(image_check::STATUS_CURRENT, $check->get('status'));
    }

    public function test_store_for_cmid_overwrites_existing_record(): void {
        $first = image_check::store_for_cmid(42, 7, 'h1', '[]', 'c1', 'Alt', '[]');
        $second = image_check::store_for_cmid(42, 8, 'h2', '[]', 'c2', 'Neu', '["V"]');

        $this->assertSame((int) $first->get('id'), (int) $second->get('id'));
        $this->assertSame('Neu', $second->get('diagnosis'));
        $this->assertSame(8, (int) $second->get('userid'));
    }

    public function test_get_for_cmid_returns_stored_record(): void {
        image_check::store_for_cmid(42, 7, 'h1', '[]', 'c1', 'Diagnose', '[]');

        $found = image_check::get_for_cmid(42);
        $this->assertNotNull($found);
        $this->assertSame('Diagnose', $found->get('diagnosis'));
    }

    public function test_compute_contexthash_is_deterministic(): void {
        $hash1 = image_check::compute_contexthash('texthash', '["img1","img2"]');
        $hash2 = image_check::compute_contexthash('texthash', '["img1","img2"]');
        $this->assertSame($hash1, $hash2);
    }

    public function test_compute_contexthash_differs_on_text_change(): void {
        $hash1 = image_check::compute_contexthash('textA', '["img1"]');
        $hash2 = image_check::compute_contexthash('textB', '["img1"]');
        $this->assertNotSame($hash1, $hash2);
    }

    public function test_compute_contexthash_differs_on_image_change(): void {
        $hash1 = image_check::compute_contexthash('textA', '["img1"]');
        $hash2 = image_check::compute_contexthash('textA', '["img2"]');
        $this->assertNotSame($hash1, $hash2);
    }

    public function test_mark_revalidated_updates_status_and_metadata(): void {
        $check = image_check::store_for_cmid(42, 7, 'h1', '[]', 'c1', 'Diagnose', '[]');

        $check->mark_revalidated(99, 'Kontext geändert aber weiterhin gültig');

        $reloaded = image_check::get_for_cmid(42);
        $this->assertSame(image_check::STATUS_REVALIDATED, $reloaded->get('status'));
        $this->assertSame(99, (int) $reloaded->get('revalidatedby'));
        $this->assertNotNull($reloaded->get('revalidatedtime'));
        $this->assertSame('Kontext geändert aber weiterhin gültig', $reloaded->get('revalidatenote'));
    }

    public function test_new_check_resets_revalidation_fields(): void {
        $check = image_check::store_for_cmid(42, 7, 'h1', '[]', 'c1', 'Alt', '[]');
        $check->mark_revalidated(99, 'Note');

        $new = image_check::store_for_cmid(42, 7, 'h2', '[]', 'c2', 'Neu', '[]');

        $this->assertSame(image_check::STATUS_CURRENT, $new->get('status'));
        $this->assertNull($new->get('revalidatedby'));
        $this->assertNull($new->get('revalidatedtime'));
        $this->assertNull($new->get('revalidatenote'));
    }
}
