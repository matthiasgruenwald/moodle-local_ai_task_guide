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
 * External function: generate a Bildverständnis-Check for an activity (Issue #11, V1.x).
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
use local_ai_task_guide\image_check;
use local_ai_task_guide\local\bildcheck_erzeugen;
use local_ai_task_guide\local\cm_resolver;

/**
 * generate_image_check: triggers an AI diagnosis of how the AI interprets
 * the activity's embedded images relative to the task description.
 *
 * Thin adapter over the Bildverständnis-Check module (Issue #167, Spec #157
 * Slice S5): validates the request, checks the manageprofile capability,
 * delegates the whole generation to {@see image_check::generate_for_cmid()}
 * and exports the stored check — hashing, AI request, error guard, response
 * parsing and persistence all live in the domain operation.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generate_image_check extends external_api {
    /**
     * Describes the input parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'The course module id of the activity'),
        ]);
    }

    /**
     * Generate and store a Bildverständnis-Check for an activity.
     *
     * @param int $cmid The course module id.
     * @return array The stored check in external structure shape.
     */
    public static function execute(int $cmid): array {
        global $USER;

        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);

        [$cm, $context] = cm_resolver::resolve($cmid);

        require_capability('local/ai_task_guide:manageprofile', $context);

        $check = bildcheck_erzeugen::execute($cm, $context, (int) $USER->id);
        return $check->export($context);
    }

    /**
     * Describes the return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return image_check::export_structure();
    }
}
