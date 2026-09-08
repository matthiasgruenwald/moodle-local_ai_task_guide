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
 * Decides whether the Profil-Editor should warn that the Aufgabenbot is invisible.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;

/**
 * profile_inactive_hint: the Profil-Editor's Zahnrad-Einstieg is deliberately
 * capability-only (see {@see seitenentscheid}), so a deactivated Aufgabenprofil
 * gives a teacher no signal that the Aufgabenbot is invisible to students
 * (issue #210). This is the one place that decides whether that hint is shown.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class profile_inactive_hint {
    /**
     * The hint text to show for a draft (not yet, or no longer, active) Aufgabenprofil.
     *
     * @param aufgabenprofil $profile The profile shown in the Profil-Editor.
     * @return string|null The hint text, or null when the profile is active and no hint is needed.
     */
    public static function for_profile(aufgabenprofil $profile): ?string {
        if ($profile->is_active()) {
            return null;
        }

        return get_string('profile_inactive_hint', 'local_ai_task_guide');
    }
}
