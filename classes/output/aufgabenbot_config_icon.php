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
 * Exportable template data for the Aufgabenbot Gear-Icon.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use moodle_url;
use renderable;
use templatable;
use stdClass;

/**
 * aufgabenbot_config_icon: own floating entry point to the Aufgabenprofil-Editor.
 *
 * Shown next to the Aufgabenbot-Avatar for teachers with `manageprofile`, even
 * before an Aufgabenprofil exists for the activity — unlike the Avatar itself,
 * which requires an active profile (issue #22, analog MooGPT `.config-icon`).
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aufgabenbot_config_icon implements renderable, templatable {
    /**
     * Create the Aufgabenbot configuration icon.
     *
     * @param int $cmid The course module id this icon belongs to.
     */
    public function __construct(
        /** @var int The course module id. */
        private readonly int $cmid
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): stdClass {
        $data = new stdClass();
        $data->cmid = $this->cmid;
        $data->configurl = (new moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $this->cmid]))->out(false);
        $data->title = get_string('profile_editor_shortcut', 'local_ai_task_guide');

        return $data;
    }
}
