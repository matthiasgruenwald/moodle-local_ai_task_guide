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
use local_ai_task_guide\image_check;
use local_ai_task_guide\local\activity_context;
use local_ai_task_guide\local\context_diagnosis;
use local_ai_task_guide\summary;
use plugin_renderer_base;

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

    /**
     * Render the Aufgabenbot Gear-Icon entry point to the Aufgabenprofil-Editor.
     *
     * @param int $cmid The course module id.
     * @return string The rendered HTML.
     */
    public function render_aufgabenbot_config_icon(int $cmid): string {
        $widget = new aufgabenbot_config_icon($cmid);

        return $this->render_from_template('local_ai_task_guide/aufgabenbot_config_icon', $widget->export_for_template($this));
    }

    /**
     * Render the Aufgabenchatbot-Dashboard's "Schülerchats" master-detail tab content.
     *
     * Bot messages are server-rendered pre-formatted HTML (Issue #136) carrying the
     * `filter_mathjaxloader_equation` container class, but {@see message::format_for_display()}
     * runs with `'filter' => false`, so the MathJax PHP filter never sees the equations
     * and never schedules its own typeset call — this method issues the same
     * `filter_mathjaxloader/loader` typeset call the filter itself would
     * (filter/mathjaxloader text_filter.php), so \(...\) still renders as math.
     *
     * @param \stdClass[] $groups Schuelerchat groups, see {@see schuelerchat_overview::for_cmid()},
     *                            already sorted by `$sortby`/`$sortdir`.
     * @param int|null $selectedstudentid The `studentid` URL parameter, or null if absent.
     * @param \moodle_url $baseurl The Schuelerchats tab's base URL (carries `cmid` and `tab`).
     * @param \context $context The activity's Moodle context (drives bot-message display
     *                          formatting, Issue #136).
     * @param string $sortby The active sort key, see {@see schuelerchat_overview::SORTBY_*}.
     * @param string $sortdir The active sort direction, see {@see schuelerchat_overview::SORTDIR_*}.
     * @return string The rendered HTML.
     */
    public function render_teacher_chats(
        array $groups,
        ?int $selectedstudentid,
        \moodle_url $baseurl,
        \context $context,
        string $sortby,
        string $sortdir
    ): string {
        $this->page->requires->js_call_amd('filter_mathjaxloader/loader', 'typeset');

        $widget = new dashboard_chats($groups, $selectedstudentid, $baseurl, $context, $sortby, $sortdir);

        return $this->render_from_template('local_ai_task_guide/dashboard_chats', $widget->export_for_template($this));
    }

    /**
     * Render the Aufgabenchatbot-Dashboard's "Zusammenfassung" tab content.
     *
     * The content is exported pre-formatted through {@see message::format_for_display()}
     * with `'filter' => false` (same contract as {@see render_teacher_chats()}), so this
     * method issues the MathJax typeset call the PHP filter never schedules.
     *
     * @param summary|null $summary The stored Zusammenfassung, or null if none exists yet.
     * @param \context $context The activity context driving the display formatting.
     * @return string The rendered HTML.
     */
    public function render_teacher_summary(?summary $summary, \context $context): string {
        $this->page->requires->js_call_amd('filter_mathjaxloader/loader', 'typeset');

        $widget = new dashboard_summary($summary, $context);

        return $this->render_from_template('local_ai_task_guide/dashboard_summary', $widget->export_for_template($this));
    }

    /**
     * Render the Plenumsphase lock/unlock control.
     *
     * @param int $cmid The course module id.
     * @param aufgabenprofil $profile The Aufgabenprofil whose lock state is controlled.
     * @param \moodle_url $returnurl Where to redirect back to after toggling the lock.
     * @return string The rendered HTML.
     */
    public function render_plenumsphase_control(int $cmid, aufgabenprofil $profile, \moodle_url $returnurl): string {
        $widget = new plenumsphase_control($cmid, $profile, $returnurl);

        return $this->render_from_template('local_ai_task_guide/plenumsphase_control', $widget->export_for_template($this));
    }

    /**
     * Render the Plenumsphase activity-page shortcut (floating button + collapsible panel).
     *
     * @param int $cmid The course module id.
     * @param aufgabenprofil $profile The Aufgabenprofil whose lock state is controlled.
     * @param \moodle_url $returnurl Where to redirect back to after toggling the lock.
     * @return string The rendered HTML.
     */
    public function render_plenumsphase_shortcut(int $cmid, aufgabenprofil $profile, \moodle_url $returnurl): string {
        $widget = new plenumsphase_shortcut($cmid, $profile, $returnurl);

        return $this->render_from_template('local_ai_task_guide/plenumsphase_shortcut', $widget->export_for_template($this));
    }

    /**
     * Render the Kontext-Vorschau + Kontextdiagnose widget.
     *
     * @param activity_context  $context   The extracted activity context.
     * @param context_diagnosis $diagnosis The traffic-light diagnosis for this context.
     * @return string The rendered HTML.
     */
    public function render_context_preview(activity_context $context, context_diagnosis $diagnosis): string {
        $widget = new context_preview($context, $diagnosis);

        return $this->render_from_template('local_ai_task_guide/context_preview', $widget->export_for_template($this));
    }

    /**
     * Render the Bildverstaendnis-Check panel.
     *
     * The panel renders from a template (issue #147); the fresh-run result is
     * added client-side by the image_check AMD module through the
     * image_check_result template. The stored diagnosis carries pre-formatted
     * HTML with `'filter' => false` (Issue #136 path), so this method issues the
     * MathJax typeset call the PHP filter never schedules.
     *
     * @param int $cmid The course module id.
     * @param image_check|null $check The stored check, or null if none exists yet.
     * @return string The rendered HTML.
     */
    public function render_image_check_panel(int $cmid, ?image_check $check): string {
        $this->page->requires->js_call_amd('filter_mathjaxloader/loader', 'typeset');

        $widget = new image_check_panel($cmid, $check);

        return $this->render_from_template('local_ai_task_guide/image_check', $widget->export_for_template($this));
    }

    /**
     * Render the Kurs-Cockpit activity/profile overview.
     *
     * @param int $courseid The course id.
     * @param array $items Activity items, each ['cmid', 'name', 'modname', 'profilestatus'].
     * @param bool $canmanageprofile Whether the current user may edit Aufgabenprofile.
     * @return string The rendered HTML.
     */
    public function render_course_cockpit(int $courseid, array $items, bool $canmanageprofile): string {
        $widget = new course_cockpit($courseid, $items, $canmanageprofile);

        return $this->render_from_template('local_ai_task_guide/course_cockpit', $widget->export_for_template($this));
    }
}
