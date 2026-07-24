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
 * Exportable template data for the Kontext-Vorschau + Kontextdiagnose widget.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\local\activity_context;
use local_ai_task_guide\local\context_diagnosis;
use renderable;
use templatable;
use stdClass;

/**
 * context_preview: read-only Kontext-Vorschau + Kontextdiagnose-Ampel.
 *
 * Renders what the AI actually sees (title, description, image thumbnails,
 * extraction errors) alongside the traffic-light diagnosis so teachers can
 * spot configuration problems before activating the Aufgabenprofil.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class context_preview implements renderable, templatable {
    /**
     * Create the context preview.
     *
     * @param activity_context $context   The extracted activity context to display.
     * @param context_diagnosis $diagnosis The computed diagnosis for this context.
     */
    public function __construct(
        /** @var activity_context The extracted activity context. */
        private readonly activity_context $context,
        /** @var context_diagnosis The diagnosis for the activity context. */
        private readonly context_diagnosis $diagnosis,
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): stdClass {
        $data = new stdClass();
        $data->title       = $this->context->title !== ''
            ? $this->context->title
            : get_string('diagnosis_preview_notitle', 'local_ai_task_guide');
        $data->description = $this->context->description !== ''
            ? $this->context->description
            : get_string('diagnosis_preview_nodescription', 'local_ai_task_guide');

        $images = [];
        $errors = [];
        foreach ($this->context->images as $image) {
            if ($image->is_readable()) {
                $images[] = ['src' => $image->datauri];
            } else {
                $errors[] = ['message' => get_string($image->errorlangstring, 'local_ai_task_guide')];
            }
        }
        $data->images    = $images;
        $data->hasimages = $images !== [];
        $data->errors    = $errors;
        $data->haserrors = $errors !== [];

        $level = $this->diagnosis->overall_level();
        $diag  = new stdClass();
        $diag->level    = $level;
        $diag->isgreen  = $level === context_diagnosis::LEVEL_GREEN;
        $diag->isyellow = $level === context_diagnosis::LEVEL_YELLOW;
        $diag->isred    = $level === context_diagnosis::LEVEL_RED;
        $diag->findings = array_map(
            fn(array $f) => [
                'text' => get_string($f['langkey'], 'local_ai_task_guide'),
                'isyellow' => $f['level'] === context_diagnosis::LEVEL_YELLOW,
                'isred' => $f['level'] === context_diagnosis::LEVEL_RED,
            ],
            $this->diagnosis->findings()
        );
        $data->diagnosis = $diag;

        $data->previewtitle         = get_string('diagnosis_preview_title', 'local_ai_task_guide');
        $data->descriptionshowlabel = get_string('diagnosis_preview_descriptionshow', 'local_ai_task_guide');
        $data->diagnosistitle       = get_string('diagnosis_title', 'local_ai_task_guide');

        return $data;
    }
}
