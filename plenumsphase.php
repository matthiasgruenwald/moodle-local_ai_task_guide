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
 * Plenumsphase controller: starts/ends the Aufgabenbot lock for one activity.
 *
 * Shared (DRY, no duplicated state-machine logic) by both entry points
 * required by issue #7 — the activity-page shortcut and the Aufgabenchatbot-
 * Dashboard button — both POST here with a `returnurl` to redirect back to.
 * Mirrors the activate/deactivate POST+redirect pattern from dashboard.php/
 * manage_profile.php (page-reload, no AMD needed).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\local\cm_resolver;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- see resolve_for_page() (issue #208).
require_once(__DIR__ . '/../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$returnurl = new moodle_url(required_param('returnurl', PARAM_LOCALURL));

[, $context] = cm_resolver::resolve_for_page($cmid, 'local/ai_task_guide:manageplenumsphase');
require_sesskey();

$profile = aufgabenprofil::get_for_cmid($cmid);
if (!$profile) {
    throw new moodle_exception('error_noprofile', 'local_ai_task_guide', $returnurl);
}

// Write path (issue #140): persist an elapsed auto-unlock before toggling, so
// the Datenbestand stays consistent without a scheduled task.
$profile->sweep_expired_lock();

if ($action === 'lock') {
    $duration = optional_param('duration', '', PARAM_RAW);
    $minutes = 0;

    if (trim($duration) !== '') {
        if (!is_numeric($duration) || (int) $duration < 1 || (int) $duration > aufgabenprofil::MAX_AUTOUNLOCK_MINUTES) {
            redirect(
                $returnurl,
                get_string('plenumsphase_error_invalidduration', 'local_ai_task_guide', aufgabenprofil::MAX_AUTOUNLOCK_MINUTES),
                null,
                \core\output\notification::NOTIFY_ERROR
            );
        }
        $minutes = (int) $duration;
    }

    $profile->lock($minutes);
    redirect(
        $returnurl,
        get_string('plenumsphase_locked_notification', 'local_ai_task_guide'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
} else if ($action === 'unlock') {
    $profile->unlock();
    redirect(
        $returnurl,
        get_string('plenumsphase_unlocked_notification', 'local_ai_task_guide'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
} else {
    throw new moodle_exception('invalidparameter', 'debug', $returnurl);
}
