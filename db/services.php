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
 * External functions and service declaration for local_ai_task_guide.
 *
 * Documentation: {@link https://moodledev.io/docs/apis/subsystems/external/description}
 *
 * @package    local_ai_task_guide
 * @category   webservice
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_ai_task_guide_send_message' => [
        'classname' => 'local_ai_task_guide\external\send_message',
        'methodname' => 'execute',
        'description' => 'Send a text message to the Aufgabenbot of an activity and receive its reply.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/ai_task_guide:use, local/ai_manager:use',
    ],
    'local_ai_task_guide_get_plenumsphase_status' => [
        'classname' => 'local_ai_task_guide\external\get_plenumsphase_status',
        'methodname' => 'execute',
        'description' => 'Check whether the Plenumsphase currently locks the Aufgabenbot of an activity for students.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/ai_task_guide:use',
    ],
    'local_ai_task_guide_generate_summary' => [
        'classname' => 'local_ai_task_guide\external\generate_summary',
        'methodname' => 'execute',
        'description' => 'Manually (re-)generate the Unterrichts-Zusammenfassung of an activity from its Schuelerchats.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/ai_task_guide:generatesummary, local/ai_manager:use',
    ],
    'local_ai_task_guide_generate_image_check' => [
        'classname' => 'local_ai_task_guide\external\generate_image_check',
        'methodname' => 'execute',
        'description' => 'Generate a Bildverstaendnis-Check: AI diagnosis of activity images relative to the task.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/ai_task_guide:manageprofile, local/ai_manager:use',
    ],
    'local_ai_task_guide_generate_prompt_improvement' => [
        'classname' => 'local_ai_task_guide\external\generate_prompt_improvement',
        'methodname' => 'execute',
        'description' => 'Generate an AI improvement suggestion for the Aufgabenprompt of an activity (Pruefen & verbessern).',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/ai_task_guide:manageprofile, local/ai_manager:use',
    ],
    'local_ai_task_guide_get_daily_usage' => [
        'classname' => 'local_ai_task_guide\external\get_daily_usage',
        'methodname' => 'execute',
        'description' => 'Return the current student\'s message count for today and the configured daily limit.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_ai_task_guide_get_initial_state' => [
        'classname' => 'local_ai_task_guide\external\get_initial_state',
        'methodname' => 'execute',
        'description' => 'Return the Aufgabenchat widget\'s full start state: identity, lock status, '
            . 'upload mode, daily limit, context-length default and the existing messages.',
        // Read-only: the effective Plenumsphase lock state comes from the pure
        // aufgabenprofil::is_locked() predicate (issue #140), nothing is persisted.
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/ai_task_guide:use',
    ],
];
