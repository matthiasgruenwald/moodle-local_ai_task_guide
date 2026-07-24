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
 * Exportable template data for the Plenumsphase lock/unlock control.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\aufgabenprofil;
use moodle_url;
use renderable;
use templatable;
use stdClass;

/**
 * plenumsphase_control: exportable template data for the Plenumsphase lock/unlock control.
 *
 * Shared (DRY) by both Plenumsphase entry points required by issue #7 — the
 * teacher shortcut directly on the activity page and the Aufgabenchatbot-Dashboard
 * button — since both merely differ in their `returnurl` after the POST round-trip.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plenumsphase_control implements renderable, templatable {
    /**
     * Create the control.
     *
     * @param int $cmid The course module id.
     * @param aufgabenprofil $profile The Aufgabenprofil whose lock state is controlled.
     * @param moodle_url $returnurl Where the `plenumsphase.php` controller redirects back to after toggling the lock.
     */
    public function __construct(
        /** @var int The course module id this control belongs to. */
        private readonly int $cmid,
        /** @var aufgabenprofil The Aufgabenprofil whose lock state is controlled. */
        private readonly aufgabenprofil $profile,
        /** @var moodle_url Where to redirect back to after toggling the lock. */
        private readonly moodle_url $returnurl
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): stdClass {
        $locked = $this->profile->is_locked();
        $lockeduntil = (int) $this->profile->get('lockeduntil');

        if (!$locked) {
            $statustext = get_string('plenumsphase_status_unlocked', 'local_ai_task_guide');
        } else if ($lockeduntil > 0) {
            $statustext = get_string(
                'plenumsphase_status_locked_until',
                'local_ai_task_guide',
                userdate($lockeduntil, get_string('strftimetime24', 'langconfig'))
            );
        } else {
            $statustext = get_string('plenumsphase_status_locked', 'local_ai_task_guide');
        }

        $data = new stdClass();
        $data->cmid = $this->cmid;
        $data->locked = $locked;
        $data->statustext = $statustext;
        $data->actionurl = (new moodle_url('/local/ai_task_guide/plenumsphase.php'))->out(false);
        $data->returnurl = $this->returnurl->out(false);
        $data->sesskey = sesskey();
        $data->locklabel = get_string('plenumsphase_lock', 'local_ai_task_guide');
        $data->unlocklabel = get_string('plenumsphase_unlock', 'local_ai_task_guide');
        $data->durationlabel = get_string('plenumsphase_duration_label', 'local_ai_task_guide');
        $data->durationhelp = get_string(
            'plenumsphase_duration_help',
            'local_ai_task_guide',
            aufgabenprofil::MAX_AUTOUNLOCK_MINUTES
        );
        $data->maxminutes = aufgabenprofil::MAX_AUTOUNLOCK_MINUTES;

        return $data;
    }
}
