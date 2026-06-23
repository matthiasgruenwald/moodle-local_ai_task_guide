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
 * Capability definitions.
 *
 * V1 capability skeleton derived from PRD user stories 13-26 (Aufgabenprofil),
 * 30-36 (Kontextdiagnose), 37-47 (Schülerchats/Zusammenfassung), 1-12 (Aufgabenbot)
 * and 62 (Moodle capabilities instead of custom teacher tokens). Kontextdiagnose
 * and Kontext-Vorschau (stories 30-36, 48-51) are folded into manageprofile for V1
 * — the PRD leaves a separate viewdiagnostics capability open for later.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$capabilities = [
    // Create/edit Aufgabenprofil, inspect Kontextdiagnose and Kontext-Vorschau.
    // Editing-only per story 39 ("not to edit Aufgabenprofile" for non-editing teachers).
    'local/ai_task_guide:manageprofile' => [
        'riskbitmask' => RISK_CONFIG,
        'captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => [
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW,
        ],
    ],

    // Read Schülerchats grouped by student (stories 37, 40-41); available to
    // editing and non-editing teachers alike.
    'local/ai_task_guide:viewstudentchats' => [
        'riskbitmask' => RISK_PERSONAL,
        'captype' => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => [
            'teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW,
        ],
    ],

    // Generate and update the Unterrichts-Zusammenfassung (stories 38, 42-44);
    // available to editing and non-editing teachers alike.
    'local/ai_task_guide:generatesummary' => [
        'riskbitmask' => RISK_PERSONAL,
        'captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => [
            'teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW,
        ],
    ],

    // Activate/deactivate the Plenumsphase (lock state) of an activity's Aufgabenbot,
    // both as a shortcut directly at the activity and from the Aufgabenchatbot-Dashboard
    // (issue #7); RISK_CONFIG since it changes the Aufgabenbot's behaviour for every
    // student. Same broad teacher access as viewstudentchats/generatesummary —
    // a live-classroom action any teacher monitoring the activity may need, not
    // restricted to those who may edit the Aufgabenprofil itself (manageprofile).
    'local/ai_task_guide:manageplenumsphase' => [
        'riskbitmask' => RISK_CONFIG,
        'captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => [
            'teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW,
        ],
    ],

    // Use the Aufgabenbot as a student on an active activity page (stories 1-12).
    'local/ai_task_guide:use' => [
        'riskbitmask' => RISK_PERSONAL,
        'captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => [
            'student' => CAP_ALLOW,
        ],
    ],
];
