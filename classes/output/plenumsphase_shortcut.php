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
 * Exportable template data for the Plenumsphase activity-page shortcut button.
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
 * plenumsphase_shortcut: a small floating button that reveals the
 * {@see plenumsphase_control} in a collapsible panel, analog the
 * Aufgabenbot-Avatar's launcher/panel pattern.
 *
 * HITL finding (issue #46): the control rendered permanently visible on the
 * activity page covered the Aufgabenbot chat panel underneath it. Hidden
 * behind a button (1:1 aus MooGPTs roten `.stop-icon`-Button uebernommen),
 * the teacher opens it only when needed.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plenumsphase_shortcut implements renderable, templatable {
    /**
     * Create the Plenumsphase shortcut.
     *
     * @param int $cmid The course module id this shortcut belongs to.
     * @param aufgabenprofil $profile The Aufgabenprofil whose lock state is controlled.
     * @param moodle_url $returnurl Where `plenumsphase.php` redirects back to after toggling the lock.
     */
    public function __construct(
        /** @var int The course module id. */
        private readonly int $cmid,
        /** @var aufgabenprofil The profile whose lock state is controlled. */
        private readonly aufgabenprofil $profile,
        /** @var moodle_url The URL to return to after toggling the lock. */
        private readonly moodle_url $returnurl
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): stdClass {
        $control = new plenumsphase_control($this->cmid, $this->profile, $this->returnurl);
        $data = $control->export_for_template($output);
        $data->buttontitle = get_string('plenumsphase_shortcut_button', 'local_ai_task_guide');

        return $data;
    }
}
