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
 * Named Fehlerschott helper (Issue #202).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

/**
 * fehlerschott: runs a rendering/navigation callback behind a catch-all guard.
 *
 * A plugin error must never break the surrounding Moodle page (issue #110) —
 * every Throwable is caught, reported via debugging() and swallowed so the page
 * renders/navigates normally without the plugin's surface. Replaces six literal
 * copies of the same try/catch/debugging pattern across the hook callbacks and
 * lib.php, whose wording had begun to drift (Issue #202).
 *
 * Deliberately not used for write paths (e.g. persisting the Kurseinstellung):
 * a failed write must pass through or fail visibly, never disappear silently.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class fehlerschott {
    /**
     * Run $callback, catching any Throwable and reporting it via debugging()
     * instead of letting it propagate.
     *
     * @param string   $context  Short label identifying the calling callback (used in the debugging message).
     * @param callable $callback The guarded operation, called with no arguments.
     */
    public static function guard(string $context, callable $callback): void {
        try {
            $callback();
        } catch (\Throwable $e) {
            debugging('local_ai_task_guide ' . $context . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
