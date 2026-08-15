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
 * Unit tests for the image_check module (Issue #11, V1.x; deepened per Issue #154,
 * generation domain operation per Issue #167).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

use local_ai_task_guide\local\activity_context;
use local_ai_task_guide\local\activity_context_image;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see image_check}: persistence and hash mechanics (prior art),
 * staleness synchronization against the current activity context (text and
 * image changes detected separately) and revalidation. Prompt assembly,
 * response parsing and generation domain operation are tested in
 * {@see \local_ai_task_guide\local\bildcheck_prompt_test} and
 * {@see \local_ai_task_guide\local\bildcheck_erzeugen_test} (Issue #196).
 *
 * @covers \local_ai_task_guide\image_check
 * @covers \local_ai_task_guide\local\aufgabenbot_fassade
 * @covers \local_ai_task_guide\local\bildcheck_erzeugen
 */
final class image_check_test extends \advanced_testcase {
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

    /**
     * Store a check whose hashes match the given context.
     *
     * @param int $cmid The course module id.
     * @param activity_context $context The context the check was created from.
     * @return image_check
     */
    private function store_check_for_context(int $cmid, activity_context $context): image_check {
        $texthash = image_check::compute_texthash($context);
        $imghashes = image_check::compute_imghashes($context);
        return image_check::store_for_cmid(
            $cmid,
            7,
            $texthash,
            $imghashes,
            image_check::compute_contexthash($texthash, $imghashes),
            'Diagnose-Text',
            '["Vorschlag 1"]'
        );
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

    public function test_compute_texthash_hashes_the_description(): void {
        $context = $this->make_context('Aufgabenbeschreibung');
        $this->assertSame(sha1('Aufgabenbeschreibung'), image_check::compute_texthash($context));
    }

    public function test_compute_imghashes_lists_readable_images_only(): void {
        $context = $this->make_context('Text', ['data:image/png;base64,AAA', 'data:image/png;base64,BBB'], 1);

        $expected = json_encode([sha1('data:image/png;base64,AAA'), sha1('data:image/png;base64,BBB')]);
        $this->assertSame($expected, image_check::compute_imghashes($context));
    }

    public function test_compute_imghashes_is_empty_json_without_readable_images(): void {
        $this->assertSame('[]', image_check::compute_imghashes($this->make_context('Text')));
        $this->assertSame('[]', image_check::compute_imghashes($this->make_context('Text', [], 2)));
    }

    public function test_sync_status_keeps_current_when_context_unchanged(): void {
        $context = $this->make_context('Beschreibung', ['data:image/png;base64,AAA']);
        $check = $this->store_check_for_context(42, $context);

        $check->sync_status($context);

        $this->assertSame(image_check::STATUS_CURRENT, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_sync_status_marks_stale_on_text_change(): void {
        $check = $this->store_check_for_context(42, $this->make_context('Alter Text', ['data:image/png;base64,AAA']));

        $check->sync_status($this->make_context('Neuer Text', ['data:image/png;base64,AAA']));

        $this->assertSame(image_check::STATUS_STALE, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_sync_status_marks_stale_on_image_change(): void {
        $check = $this->store_check_for_context(42, $this->make_context('Text', ['data:image/png;base64,AAA']));

        $check->sync_status($this->make_context('Text', ['data:image/png;base64,BBB']));

        $this->assertSame(image_check::STATUS_STALE, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_sync_status_marks_stale_when_images_disappear(): void {
        $check = $this->store_check_for_context(42, $this->make_context('Text', ['data:image/png;base64,AAA']));

        $check->sync_status($this->make_context('Text'));

        $this->assertSame(image_check::STATUS_STALE, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_sync_status_returns_to_current_when_context_matches_again(): void {
        $context = $this->make_context('Text', ['data:image/png;base64,AAA']);
        $check = $this->store_check_for_context(42, $context);
        $check->sync_status($this->make_context('Geänderter Text'));
        $this->assertSame(image_check::STATUS_STALE, image_check::get_for_cmid(42)->get('status'));

        $check->sync_status($context);

        $this->assertSame(image_check::STATUS_CURRENT, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_sync_status_keeps_revalidated_while_context_matches(): void {
        $context = $this->make_context('Text', ['data:image/png;base64,AAA']);
        $check = $this->store_check_for_context(42, $context);
        $check->mark_revalidated($context, 99);

        $check->sync_status($context);

        $this->assertSame(image_check::STATUS_REVALIDATED, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_mark_revalidated_updates_status_metadata_and_reference_hashes(): void {
        $check = $this->store_check_for_context(42, $this->make_context('Alter Text'));
        $check->sync_status($this->make_context('Neuer Text'));

        $newcontext = $this->make_context('Neuer Text', ['data:image/png;base64,AAA']);
        $check->mark_revalidated($newcontext, 99, 'Kontext geändert aber weiterhin gültig');

        $reloaded = image_check::get_for_cmid(42);
        $this->assertSame(image_check::STATUS_REVALIDATED, $reloaded->get('status'));
        $this->assertSame(99, (int) $reloaded->get('revalidatedby'));
        $this->assertNotNull($reloaded->get('revalidatedtime'));
        $this->assertSame('Kontext geändert aber weiterhin gültig', $reloaded->get('revalidatenote'));
        $this->assertSame(image_check::compute_texthash($newcontext), $reloaded->get('texthash'));
        $this->assertSame(image_check::compute_imghashes($newcontext), $reloaded->get('imghashes'));
    }

    public function test_revalidated_check_becomes_stale_on_further_context_change(): void {
        $context = $this->make_context('Text');
        $check = $this->store_check_for_context(42, $context);
        $check->sync_status($this->make_context('Geänderter Text'));
        $changedcontext = $this->make_context('Geänderter Text');
        $check->mark_revalidated($changedcontext, 99);
        $this->assertSame(image_check::STATUS_REVALIDATED, image_check::get_for_cmid(42)->get('status'));

        $check->sync_status($this->make_context('Nochmals geändert'));

        $this->assertSame(image_check::STATUS_STALE, image_check::get_for_cmid(42)->get('status'));
    }

    public function test_new_check_resets_revalidation_fields(): void {
        $context = $this->make_context('Text');
        $check = $this->store_check_for_context(42, $context);
        $check->mark_revalidated($context, 99, 'Note');

        $new = image_check::store_for_cmid(42, 7, 'h2', '[]', 'c2', 'Neu', '[]');

        $this->assertSame(image_check::STATUS_CURRENT, $new->get('status'));
        $this->assertNull($new->get('revalidatedby'));
        $this->assertNull($new->get('revalidatedtime'));
        $this->assertNull($new->get('revalidatenote'));
    }

    /**
     * suggestions reads the stored column without a decode fallback (Issue #167):
     * the write invariant guarantees a valid JSON array of strings.
     */
    public function test_suggestions_returns_the_stored_json_array(): void {
        $check = image_check::store_for_cmid(42, 7, 'h', '[]', 'c', 'Diagnose', '["Vorschlag 1","Vorschlag 2"]');

        $this->assertSame(['Vorschlag 1', 'Vorschlag 2'], $check->suggestions());
    }
}
