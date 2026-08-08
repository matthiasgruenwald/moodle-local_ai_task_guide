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
 * External function: report whether the Plenumsphase currently locks the Aufgabenbot.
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
use local_ai_task_guide\aufgabenbot;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\local\cm_resolver;

/**
 * get_plenumsphase_status: lets the Aufgabenbot widget poll for Plenumsphase lock/unlock changes.
 *
 * Issue #19 UAT (Phase 6) found the widget only reflected a Plenumsphase
 * started or ended elsewhere (activity-page shortcut, Aufgabenchatbot-Dashboard)
 * after a full page reload — the student kept reading/writing until their next send
 * attempt, and auto-unlock never re-enabled the chat without a manual reload.
 * This read-only status check is polled by the widget so it can show the lock
 * overlay immediately and reload once the Plenumsphase ends.
 *
 * Deliberately deviates from the full Aufgabenbot gate: it checks the
 * capability alone (aufgabenbot::can_use()) and short-circuits missing or
 * inactive Aufgabenprofile as "not locked" (issue #162, spec #157 S13) instead
 * of denying access like the send/start-state paths do.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_plenumsphase_status extends external_api {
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
     * Report whether the Plenumsphase currently locks the Aufgabenbot for students.
     *
     * @param int $cmid The course module id of the activity.
     * @return array{locked: bool, lockeduntil: int}
     */
    public static function execute(int $cmid): array {
        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);

        // cm_resolver::resolve() handles context validation (validate_context) in one place.
        [, $context] = cm_resolver::resolve($cmid);

        // Issue #46 HITL finding: teachers with manageprofile/viewstudentchats
        // can chat with the bot (issue #22) and must be able to poll its lock
        // status the same way students do. can_use() is OR-logic across three
        // capabilities — too complex for cm_resolver's single-capability parameter.
        if (!aufgabenbot::can_use($context)) {
            throw new \required_capability_exception($context, 'local/ai_task_guide:use', 'nopermissions', '');
        }

        $profile = aufgabenprofil::get_for_cmid($cmid);

        // Explicit short-circuit (issue #162, spec #157 S13): a missing or
        // inactive Aufgabenprofil is by definition "not locked" — there is no
        // active bot to lock (the full Aufgabenbot gate would deny it anyway),
        // so no null-profile fallback branches below. Deliberate deviation from
        // the full Aufgabenbot gate: this read-only poll checks the capability
        // alone (aufgabenbot::can_use() above) and reports the lock state
        // instead of denying access, so the widget can keep polling around
        // activation/deactivation elsewhere.
        if ($profile === null || !$profile->is_active()) {
            return ['locked' => false, 'lockeduntil' => 0];
        }

        // Shared pure lock check (issue #140): aufgabenprofil::is_locked() is a
        // side-effect-free read predicate, so this poll is a genuine 'read'
        // webservice, reporting the same effective state as get_initial_state.
        return [
            'locked' => $profile->is_locked(),
            'lockeduntil' => (int) $profile->get('lockeduntil'),
        ];
    }

    /**
     * Describes the return structure.
     *
     * @return external_single_structure the structure containing the lock status
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'locked' => new external_value(PARAM_BOOL, 'Whether the Plenumsphase currently locks the Aufgabenbot'),
            'lockeduntil' => new external_value(PARAM_INT, 'Unix timestamp of the auto-unlock, or 0 for none'),
        ]);
    }
}
