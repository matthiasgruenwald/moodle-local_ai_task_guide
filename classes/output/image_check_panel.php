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
 * Exportable template data for the Bildverstaendnis-Check panel.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use context_module;
use local_ai_task_guide\image_check;
use moodle_url;
use renderable;
use templatable;
use stdClass;

/**
 * image_check_panel: exportable template data for the Bildverstaendnis-Check.
 *
 * Renders the panel that manage_profile.php shows below the Aufgabenprofil form
 * (issue #147): run button plus empty result region, and — when a stored check
 * exists — its display-formatted diagnosis, the suggestion checkboxes with the
 * apply button and the stale warning. Fresh results are rendered client-side by
 * the image_check AMD module through the image_check_result template, so no
 * imperative element construction remains on either side (issue #11, V1.x).
 *
 * A stale check additionally exposes the "weiterhin gültig" action (issue #154):
 * a sesskey-protected form that posts the revalidateimagecheck action back to
 * manage_profile.php, letting the teacher confirm the diagnosis without new AI
 * cost.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class image_check_panel implements renderable, templatable {
    /**
     * Create the panel.
     *
     * @param int $cmid The course module id.
     * @param image_check|null $check The stored check, or null if none exists yet.
     */
    public function __construct(
        /** @var int The course module id this panel belongs to. */
        private readonly int $cmid,
        /** @var image_check|null The stored check, or null if none exists yet. */
        private readonly ?image_check $check = null
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): stdClass {
        $data = new stdClass();
        $data->cmid = $this->cmid;
        $data->title = get_string('imagecheck_title', 'local_ai_task_guide');
        $data->runlabel = get_string('imagecheck_button', 'local_ai_task_guide');
        $data->hascheck = $this->check !== null;
        $data->hassuggestions = false;
        $data->suggestions = [];
        $data->isstale = false;
        $data->stalewarning = '';
        $data->hasrevalidate = false;
        $data->revalidateurl = '';
        $data->revalidatelabel = '';
        $data->sesskey = '';

        if ($this->check === null) {
            return $data;
        }

        // The stored diagnosis is raw AI Markdown; run it through the shared
        // display formatting (same path as the bot messages, Issue #136) so the
        // panel shows formatted HTML instead of raw Markdown markers.
        $data->diagnosishtml = image_check::format_diagnosis_for_display(
            (string) $this->check->get('diagnosis'),
            context_module::instance($this->cmid)
        );

        $suggestions = json_decode((string) $this->check->get('suggestions'), true) ?? [];
        foreach (array_values($suggestions) as $index => $suggestion) {
            $data->suggestions[] = [
                'text' => (string) $suggestion,
                'id' => 'imagecheck-suggestion-' . $index,
            ];
        }
        $data->hassuggestions = $data->suggestions !== [];

        $data->isstale = $this->check->get('status') === image_check::STATUS_STALE;
        if ($data->isstale) {
            $data->stalewarning = get_string('imagecheck_stale_warning', 'local_ai_task_guide');

            $data->hasrevalidate = true;
            $data->revalidateurl = (new moodle_url('/local/ai_task_guide/manage_profile.php', [
                'cmid' => $this->cmid,
                'action' => 'revalidateimagecheck',
            ]))->out(false);
            $data->revalidatelabel = get_string('imagecheck_revalidate', 'local_ai_task_guide');
            $data->sesskey = sesskey();
        }

        return $data;
    }
}
