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
 * Tests for the Aufgabenprofil avatar library.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use context_system;


/**
 * Tests the built-in and administrator-managed avatar path.
 *
 * @covers \local_ai_task_guide\local\avatar_library
 */
final class avatar_library_test extends \advanced_testcase {
    /**
     * Reset configuration and files between tests.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * All two fallback avatars and eight admin slots are selectable.
     */
    public function test_avatar_options_contain_two_fallbacks_and_eight_slots(): void {
        $this->assertCount(10, avatar_library::get_options());
        $this->assertSame('fallback1', array_key_first(avatar_library::get_options()));
        $this->assertCount(8, avatar_library::get_admin_fileareas());
    }

    /**
     * Filled admin slots are labelled by the uploaded filename without extension,
     * while empty slots keep their neutral slot label.
     */
    public function test_options_label_filled_slots_with_uploaded_filename(): void {
        get_file_storage()->create_file_from_string([
            'contextid' => context_system::instance()->id,
            'component' => 'local_ai_task_guide',
            'filearea' => 'avatar_slot_2',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'freundlicher-lernbegleiter.png',
        ], 'image');
        set_config('avatar_slot_2', '/freundlicher-lernbegleiter.png', 'local_ai_task_guide');

        $options = avatar_library::get_options();
        $this->assertSame('freundlicher-lernbegleiter', $options['slot2']);
        $this->assertSame(get_string('avatar_adminslot', 'local_ai_task_guide', '1'), $options['slot1']);
        $this->assertSame(get_string('avatar_fallback1', 'local_ai_task_guide'), $options['fallback1']);
        $this->assertSame(get_string('avatar_fallback2', 'local_ai_task_guide'), $options['fallback2']);
    }

    /**
     * A slot whose configured file is missing keeps the neutral slot label.
     */
    public function test_options_label_broken_slot_keeps_slot_label(): void {
        set_config('avatar_slot_3', '/verschwunden.png', 'local_ai_task_guide');

        $options = avatar_library::get_options();
        $this->assertSame(get_string('avatar_adminslot', 'local_ai_task_guide', '3'), $options['slot3']);
    }

    /**
     * A selected slot with no stored file reliably resolves to the shipped fallback.
     */
    public function test_missing_admin_avatar_falls_back(): void {
        $this->assertSame('fallback1', avatar_library::resolve('slot1'));
        $this->assertSame('fallback1', avatar_library::resolve('not-an-avatar'));
    }

    /**
     * A configured admin file is reachable through the same URL used by the widget.
     */
    public function test_configured_admin_avatar_builds_complete_pluginfile_url(): void {
        global $PAGE;

        $fs = get_file_storage();
        $fs->create_file_from_string([
            'contextid' => context_system::instance()->id,
            'component' => 'local_ai_task_guide',
            'filearea' => 'avatar_slot_1',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'admin-avatar.png',
        ], 'image');
        set_config('avatar_slot_1', '/admin-avatar.png', 'local_ai_task_guide');

        $this->assertSame('slot1', avatar_library::resolve('slot1'));
        $url = avatar_library::get_url('slot1', $PAGE->get_renderer('core'));

        $this->assertStringContainsString(
            '/pluginfile.php/' . context_system::instance()->id
                . '/local_ai_task_guide/avatar_slot_1/0/admin-avatar.png',
            $url->out(false)
        );

        set_config('avatar_slot_1', '', 'local_ai_task_guide');
        $this->assertSame('fallback1', avatar_library::resolve('slot1'));
    }
}
