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
 * Exportable template data for the Aufgabenchatbot-Dashboard's Zusammenfassung tab.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\message;
use local_ai_task_guide\summary;
use renderable;
use templatable;
use stdClass;

/**
 * dashboard_summary: exportable template data for "Unterrichts-Zusammenfassung".
 *
 * Renders the stored {@see summary} (content plus creator/timestamp metadata) or
 * an empty-state label — the (re-)generate button itself is rendered separately
 * via `$OUTPUT->single_button()` in the page, since it is a form action rather
 * than display data (Issue #6 acceptance criterion: "ist direkt zugaenglich,
 * mit Zeitstempel und Ersteller"). The AI-generated content is exported through
 * {@see message::format_for_display()} — the same formatting path as the bot
 * messages (Issue #136) — so the tab shows formatted HTML instead of raw markup.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard_summary implements renderable, templatable {
    /**
     * Create the exportable.
     *
     * @param summary|null $summary The stored Zusammenfassung, or null if none exists yet.
     * @param \context $context The activity context driving the display formatting of the content.
     */
    public function __construct(
        /** @var summary|null The Zusammenfassung to display. */
        private readonly ?summary $summary,
        /** @var \context The Moodle context for {@see message::format_for_display()}. */
        private readonly \context $context
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): stdClass {
        $data = new stdClass();
        $data->hassummary = $this->summary !== null;

        if ($this->summary !== null) {
            $data->content = message::format_for_display((string) $this->summary->get('content'), $this->context);
            $data->meta = get_string('dashboard_summary_meta', 'local_ai_task_guide', (object) [
                'creator' => fullname(\core_user::get_user((int) $this->summary->get('usermodified'))),
                'date' => userdate((int) $this->summary->get('timemodified')),
            ]);

            $focus = (string) $this->summary->get('focus');
            // Same criterion as summary_builder::build_prompt() for whether the focus
            // actually affected the prompt (whitespace-only counts as none).
            $data->hasfocus = trim($focus) !== '';
            if ($data->hasfocus) {
                $data->focus = get_string('dashboard_summary_focus', 'local_ai_task_guide', $focus);
            }
        } else {
            $data->emptylabel = get_string('dashboard_summary_empty', 'local_ai_task_guide');
        }

        return $data;
    }
}
