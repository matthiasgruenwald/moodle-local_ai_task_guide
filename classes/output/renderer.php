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
 * Renderer for the Aufgabenbot widget.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use local_ai_task_guide\aufgabenprofil;
use plugin_renderer_base;
use renderable;
use templatable;
use stdClass;

defined('MOODLE_INTERNAL') || die();

/**
 * renderer: builds the Aufgabenbot launcher/chat widget HTML.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends plugin_renderer_base {

    /**
     * Render the Aufgabenbot widget for the given activity and profile.
     *
     * @param int $cmid The course module id.
     * @param aufgabenprofil $profile The active Aufgabenprofil providing display identity (title/icon/hint).
     * @return string The rendered HTML.
     */
    public function render_aufgabenbot(int $cmid, aufgabenprofil $profile): string {
        $widget = new aufgabenbot_widget($cmid, $profile);

        return $this->render_from_template('local_ai_task_guide/aufgabenbot', $widget->export_for_template($this));
    }
}

/**
 * aufgabenbot_widget: exportable template data for the Aufgabenbot launcher/chat widget.
 *
 * Eigene visuelle Identitaet aus dem Aufgabenprofil (Titel/Icon/Hinweiszeile),
 * "visuell unterscheidbar von block_ai_chat" — Issue #3 acceptance criteria and
 * PRD user story 12. Falls back to plugin defaults when the teacher left
 * title/opener empty, since both fields are optional even on an active profile.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aufgabenbot_widget implements renderable, templatable {

    /**
     * Create the widget.
     *
     * @param int $cmid The course module id.
     * @param aufgabenprofil $profile The active Aufgabenprofil.
     */
    public function __construct(
        /** @var int The course module id this widget belongs to. */
        private readonly int $cmid,
        /** @var aufgabenprofil The active Aufgabenprofil providing display identity. */
        private readonly aufgabenprofil $profile
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): stdClass {
        $title = trim((string) $this->profile->get('title'));
        $hint = trim((string) $this->profile->get('opener'));
        $icon = trim((string) $this->profile->get('icon'));
        $uploadmode = (string) $this->profile->get('uploadmode');

        $data = new stdClass();
        $data->cmid = $this->cmid;
        $data->title = $title !== '' ? $title : get_string('aufgabenbot_defaulttitle', 'local_ai_task_guide');
        $data->hint = $hint !== '' ? $hint : get_string('aufgabenbot_defaulthint', 'local_ai_task_guide');
        $data->icon = $icon !== '' ? $icon : null;
        $data->opentitle = get_string('aufgabenbot_opentitle', 'local_ai_task_guide');
        $data->closetitle = get_string('aufgabenbot_close', 'local_ai_task_guide');
        $data->sendtitle = get_string('aufgabenbot_send', 'local_ai_task_guide');
        $data->messageplaceholder = get_string('aufgabenbot_messageplaceholder', 'local_ai_task_guide');
        $data->uploadmode = $uploadmode;
        $data->showupload = $uploadmode !== aufgabenprofil::UPLOADMODE_OFF;
        $data->uploadaccept = $uploadmode === aufgabenprofil::UPLOADMODE_FILES ? 'image/*,application/pdf' : 'image/*';
        $data->uploadtitle = $uploadmode === aufgabenprofil::UPLOADMODE_FILES
            ? get_string('aufgabenbot_upload_title_files', 'local_ai_task_guide')
            : get_string('aufgabenbot_upload_title_images', 'local_ai_task_guide');
        $data->uploadallowspdf = $uploadmode === aufgabenprofil::UPLOADMODE_FILES;
        $data->attachmentremovetitle = get_string('aufgabenbot_attachment_remove', 'local_ai_task_guide');

        return $data;
    }
}
