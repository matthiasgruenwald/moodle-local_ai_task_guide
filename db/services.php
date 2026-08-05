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

// The declared capabilities mirror the actual access decision of each function
// (issue #162, spec #157 S8): the Aufgabenbot-gated functions declare the full
// OR group of aufgabenbot::can_use() (use/manageprofile/viewstudentchats,
// issues #22/#46), the functions that deliberately deviate from that gate keep
// their single enforced capability and document the deviation right here.
$functions = [
    'local_ai_task_guide_send_message' => [
        'classname' => 'local_ai_task_guide\external\send_message',
        'methodname' => 'execute',
        'description' => 'Send a text message to the Aufgabenbot of an activity and receive its reply.',
        'type' => 'write',
        'ajax' => true,
        // Matches the actual access decision: the single Aufgabenbot gate
        // (aufgabenbot::gate() -> can_use()) admits anyone holding one of the
        // three OR-ed capabilities; ai_manager:use covers the AI request.
        'capabilities' => 'local/ai_task_guide:use, local/ai_task_guide:manageprofile, '
            . 'local/ai_task_guide:viewstudentchats, local/ai_manager:use',
    ],
    'local_ai_task_guide_get_plenumsphase_status' => [
        'classname' => 'local_ai_task_guide\external\get_plenumsphase_status',
        'methodname' => 'execute',
        'description' => 'Check whether the Plenumsphase currently locks the Aufgabenbot of an activity for students.',
        'type' => 'read',
        'ajax' => true,
        // Matches the capability part of the actual access decision (the same
        // OR group as the Aufgabenbot gate, aufgabenbot::can_use()).
        // Deliberate deviation from the full gate: this read-only poll checks
        // the capability alone and short-circuits missing/inactive profiles as
        // "not locked" instead of denying access (see execute(), issue #162).
        'capabilities' => 'local/ai_task_guide:use, local/ai_task_guide:manageprofile, '
            . 'local/ai_task_guide:viewstudentchats',
    ],
    'local_ai_task_guide_generate_summary' => [
        'classname' => 'local_ai_task_guide\external\generate_summary',
        'methodname' => 'execute',
        'description' => 'Manually (re-)generate the Unterrichts-Zusammenfassung of an activity from its Schuelerchats.',
        'type' => 'write',
        'ajax' => true,
        // Deliberate deviation from the Aufgabenbot gate's OR group: a
        // teacher-only dashboard function that enforces exactly
        // local/ai_task_guide:generatesummary (require_capability), not the
        // student-facing bot gate.
        'capabilities' => 'local/ai_task_guide:generatesummary, local/ai_manager:use',
    ],
    'local_ai_task_guide_generate_image_check' => [
        'classname' => 'local_ai_task_guide\external\generate_image_check',
        'methodname' => 'execute',
        'description' => 'Generate a Bildverstaendnis-Check: AI diagnosis of activity images relative to the task.',
        'type' => 'write',
        'ajax' => true,
        // Deliberate deviation from the Aufgabenbot gate's OR group: a teacher
        // profile tool that enforces exactly local/ai_task_guide:manageprofile
        // (require_capability) — use/viewstudentchats are not sufficient.
        'capabilities' => 'local/ai_task_guide:manageprofile, local/ai_manager:use',
    ],
    'local_ai_task_guide_generate_prompt_improvement' => [
        'classname' => 'local_ai_task_guide\external\generate_prompt_improvement',
        'methodname' => 'execute',
        'description' => 'Generate an AI improvement suggestion for the Aufgabenprompt of an activity (Pruefen & verbessern).',
        'type' => 'write',
        'ajax' => true,
        // Deliberate deviation from the Aufgabenbot gate's OR group: a teacher
        // profile tool that enforces exactly local/ai_task_guide:manageprofile
        // (require_capability) — use/viewstudentchats are not sufficient.
        'capabilities' => 'local/ai_task_guide:manageprofile, local/ai_manager:use',
    ],
    'local_ai_task_guide_get_daily_usage' => [
        'classname' => 'local_ai_task_guide\external\get_daily_usage',
        'methodname' => 'execute',
        'description' => 'Return the current student\'s message count for today and the configured daily limit.',
        'type' => 'read',
        'ajax' => true,
        // Deliberate deviation from the Aufgabenbot gate: no capability at all —
        // a self-service counter of the current user's own messages where
        // require_login suffices (message_limit::get_usage() scopes to self).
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
        // Matches the actual access decision: the single Aufgabenbot gate
        // (aufgabenbot::gate() -> can_use()) admits anyone holding one of the
        // three OR-ed capabilities.
        'capabilities' => 'local/ai_task_guide:use, local/ai_task_guide:manageprofile, '
            . 'local/ai_task_guide:viewstudentchats',
    ],
];
