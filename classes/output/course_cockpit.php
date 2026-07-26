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
 * Exportable template data for the Kurs-Cockpit activity/profile overview.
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
 * course_cockpit: exportable template data for the kursweite Aktivitäten/Profil-Übersicht.
 *
 * Each item in `$items` is an associative array:
 *   ['cmid' => int, 'name' => string, 'modname' => string, 'profilestatus' => string|null]
 * where profilestatus is null (no profile), 'draft', or 'active'.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_cockpit implements renderable, templatable {
    /**
     * Create the cockpit renderable.
     *
     * @param int $courseid The course id.
     * @param array $items Each item: ['cmid', 'name', 'modname', 'profilestatus'].
     * @param bool $canmanageprofile Whether the current user may edit Aufgabenprofile.
     */
    public function __construct(
        /** @var int The course id. */
        private readonly int $courseid,
        /** @var array Activity items with their profile status. */
        private readonly array $items,
        /** @var bool Whether the viewer may edit Aufgabenprofile. */
        private readonly bool $canmanageprofile
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): stdClass {
        $exporteditems = [];
        foreach ($this->items as $item) {
            $exporteditems[] = $this->export_item($item);
        }

        $data = new stdClass();
        $data->courseid = $this->courseid;
        $data->items = $exporteditems;
        $data->hasitems = !empty($exporteditems);
        $data->canmanageprofile = $this->canmanageprofile;
        $data->emptylabel = get_string('cockpit_empty', 'local_ai_task_guide');
        $data->headername = get_string('cockpit_col_name', 'local_ai_task_guide');
        $data->headermodule = get_string('cockpit_col_module', 'local_ai_task_guide');
        $data->headerstatus = get_string('cockpit_col_status', 'local_ai_task_guide');
        $data->headeractions = get_string('cockpit_col_actions', 'local_ai_task_guide');
        $data->editlabel = get_string('cockpit_editprofile', 'local_ai_task_guide');

        return $data;
    }

    /**
     * Export a single activity item.
     *
     * @param array $item ['cmid', 'name', 'modname', 'profilestatus']
     * @return stdClass
     */
    private function export_item(array $item): stdClass {
        $exported = new stdClass();
        $exported->cmid = $item['cmid'];
        $exported->name = $item['name'];
        $exported->modname = $item['modname'];

        $status = $item['profilestatus'];
        if ($status === aufgabenprofil::STATUS_ACTIVE) {
            $exported->statuslabel = get_string('profile_status_active', 'local_ai_task_guide');
            $exported->isnoprofile = false;
            $exported->isdraft = false;
            $exported->isactive = true;
        } else if ($status === aufgabenprofil::STATUS_DRAFT) {
            $exported->statuslabel = get_string('profile_status_draft', 'local_ai_task_guide');
            $exported->isnoprofile = false;
            $exported->isdraft = true;
            $exported->isactive = false;
        } else {
            $exported->statuslabel = get_string('cockpit_status_noprofile', 'local_ai_task_guide');
            $exported->isnoprofile = true;
            $exported->isdraft = false;
            $exported->isactive = false;
        }

        $exported->activityurl = (new moodle_url(
            '/mod/' . $item['modname'] . '/view.php',
            ['id' => $item['cmid']]
        ))->out(false);

        $exported->ishidden = ($status === aufgabenprofil::STATUS_ACTIVE)
            && !($item['visible'] ?? true);
        if ($exported->ishidden) {
            $exported->hiddenlabel = get_string('cockpit_status_hidden', 'local_ai_task_guide');
        }

        if ($this->canmanageprofile) {
            $exported->editurl = (new moodle_url(
                '/local/ai_task_guide/manage_profile.php',
                ['cmid' => $item['cmid']]
            ))->out(false);
        }

        return $exported;
    }
}
