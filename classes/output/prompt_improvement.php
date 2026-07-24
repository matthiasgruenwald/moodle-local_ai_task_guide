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
 * Exportable template data for the Prompt-Verbesserungsvorschlag comparison view.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use moodle_url;
use renderable;
use stdClass;
use templatable;

/**
 * prompt_improvement: side-by-side view of current and improved prompt.
 *
 * Displayed after the AI has generated an improvement suggestion so the teacher
 * can consciously compare and decide whether to accept or discard the proposal.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class prompt_improvement implements renderable, templatable {
    /**
     * Create the prompt improvement view.
     *
     * @param string $originalprompt The current prompt stored in the Aufgabenprofil.
     * @param string $improvedprompt The AI-generated improvement suggestion.
     * @param int    $cmid           The course module id of the activity.
     */
    public function __construct(
        /** @var string The current prompt. */
        private readonly string $originalprompt,
        /** @var string The AI-generated improvement suggestion. */
        private readonly string $improvedprompt,
        /** @var int The course module id. */
        private readonly int $cmid,
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): stdClass {
        $data = new stdClass();
        $data->originalprompt = $this->originalprompt;
        $data->improvedprompt = $this->improvedprompt;
        $data->cmid           = $this->cmid;
        $data->sesskey        = sesskey();

        $accepturl = new moodle_url('/local/ai_task_guide/improve_prompt.php', [
            'cmid'    => $this->cmid,
            'action'  => 'accept',
            'sesskey' => sesskey(),
        ]);
        $cancelurl = new moodle_url('/local/ai_task_guide/manage_profile.php', [
            'cmid' => $this->cmid,
        ]);

        $data->accepturl  = $accepturl->out(false);
        $data->cancelurl  = $cancelurl->out(false);

        $data->title         = get_string('improve_prompt_title', 'local_ai_task_guide');
        $data->originallabel = get_string('improve_prompt_original', 'local_ai_task_guide');
        $data->improvedlabel = get_string('improve_prompt_suggestion', 'local_ai_task_guide');
        $data->acceptlabel   = get_string('improve_prompt_accept', 'local_ai_task_guide');
        $data->cancellabel   = get_string('improve_prompt_cancel', 'local_ai_task_guide');

        return $data;
    }
}
