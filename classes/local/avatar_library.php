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
 * Avatar catalogue and URL resolution.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use context_system;
use moodle_url;
use renderer_base;

/**
 * Resolves profile avatar selections to either a shipped asset or an admin file.
 */
final class avatar_library {
    /** @var string First shipped fallback avatar. */
    public const FALLBACK_1 = 'fallback1';

    /** @var string Second shipped fallback avatar. */
    public const FALLBACK_2 = 'fallback2';

    /** @var string Plugin component used by the Moodle Files API. */
    private const COMPONENT = 'local_ai_task_guide';

    /**
     * Return the selectable avatar values and labels.
     *
     * Filled admin slots carry the uploaded filename without extension so the
     * picker can tell the images apart; empty slots keep their slot label.
     *
     * @return array<string, string>
     */
    public static function get_options(): array {
        $options = [
            self::FALLBACK_1 => get_string('avatar_fallback1', self::COMPONENT),
            self::FALLBACK_2 => get_string('avatar_fallback2', self::COMPONENT),
        ];

        foreach (self::get_admin_fileareas() as $slot => $filearea) {
            $filename = self::get_slot_filename($filearea);
            $options[$slot] = $filename === null
                ? get_string('avatar_adminslot', self::COMPONENT, substr($slot, 4))
                : pathinfo($filename, PATHINFO_FILENAME);
        }

        return $options;
    }

    /**
     * Return the admin slot values and their Moodle fileareas.
     *
     * @return array<string, string>
     */
    public static function get_admin_fileareas(): array {
        $fileareas = [];
        for ($slot = 1; $slot <= 8; $slot++) {
            $fileareas['slot' . $slot] = 'avatar_slot_' . $slot;
        }

        return $fileareas;
    }

    /**
     * Resolve a stored selection, using the first shipped avatar for missing slots.
     *
     * @param string $selection Stored profile value.
     * @return string Effective avatar value.
     */
    public static function resolve(string $selection): string {
        if (in_array($selection, [self::FALLBACK_1, self::FALLBACK_2], true)) {
            return $selection;
        }

        $filearea = self::get_admin_fileareas()[$selection] ?? null;
        if ($filearea === null || self::get_slot_filename($filearea) === null) {
            return self::FALLBACK_1;
        }

        return $selection;
    }

    /**
     * Build the browser URL for a selected avatar.
     *
     * @param string $selection Stored profile value.
     * @param renderer_base $output Moodle renderer for shipped plugin assets.
     * @return moodle_url
     */
    public static function get_url(string $selection, renderer_base $output): moodle_url {
        $selection = self::resolve($selection);
        if (in_array($selection, [self::FALLBACK_1, self::FALLBACK_2], true)) {
            return $output->image_url($selection, self::COMPONENT);
        }

        $filearea = self::get_admin_fileareas()[$selection];

        return moodle_url::make_pluginfile_url(
            context_system::instance()->id,
            self::COMPONENT,
            $filearea,
            0,
            '/',
            (string) self::get_slot_filename($filearea)
        );
    }

    /**
     * Return the stored filename of an admin slot whose file actually exists.
     *
     * @param string $filearea Admin slot filearea name.
     * @return string|null Filename, or null when the slot is empty or its file is missing.
     */
    private static function get_slot_filename(string $filearea): ?string {
        $filename = ltrim((string) get_config(self::COMPONENT, $filearea), '/');
        if ($filename === '') {
            return null;
        }

        $file = get_file_storage()->get_file(
            context_system::instance()->id,
            self::COMPONENT,
            $filearea,
            0,
            '/',
            $filename
        );

        return $file && !$file->is_directory() ? $filename : null;
    }
}
