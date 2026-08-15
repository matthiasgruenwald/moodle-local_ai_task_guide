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
 * External function: deliver the Aufgabenchat widget's full start state on page load.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_ai_task_guide\local\aufgabenbot_fassade;

/**
 * get_initial_state: hands the Aufgabenchat widget everything it needs to render
 * its start state in a single round trip on page load.
 *
 * Bundles what the widget otherwise assembled from the server-rendered template
 * plus several separate polls: the Profil-Identität (Titel, Avatar-URL, Opener/Hint),
 * the Plenumsphase lock status (locked, lockeduntil), the Upload-Modus, the
 * Tageslimit (used, limit), the Context-Length-Default and the conversation's
 * existing messages, formatted for display. Read-only — unlike {@see send_message}
 * it must NOT throw on a locked profile, it reports the lock so the widget can
 * show its overlay.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_initial_state extends external_api {
    /**
     * Describes the input parameters.
     *
     * @return external_function_parameters the parameters that the function accepts
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'The course module id of the activity'),
        ]);
    }

    /**
     * Return the widget's full start state for the given activity.
     *
     * Delegates to {@see aufgabenbot_fassade::startzustand()} after parameter
     * validation. The Fassade handles context resolution, the single
     * {@see \local_ai_task_guide\aufgabenbot::gate()} access decision and the
     * state assembly.
     *
     * @param int $cmid The course module id of the activity.
     * @return array The start state: identity, lock status, upload mode, daily limit,
     *               context-length default and the existing messages.
     */
    public static function execute(int $cmid): array {
        global $USER;

        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);

        return (new aufgabenbot_fassade($cmid, (int) $USER->id))->startzustand();
    }

    /**
     * Describes the return structure.
     *
     * @return external_single_structure the structure containing the full start state
     */
    public static function execute_returns(): external_single_structure {
        return aufgabenbot_fassade::startzustand_returns();
    }
}
