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
 * Aufgabenchatbot-Dashboard: Schülerchats and Unterrichts-Zusammenfassung for one activity.
 *
 * Header (title, Profilstatus, activate/deactivate, Plenumsphase entry point —
 * the Plenumsphase itself is issue #7, this only wires up the button) plus
 * server-side tabs for Schülerchats, Zusammenfassung and (if permitted)
 * Aufgabenprofil — deliberately page-reload navigation via `tabobject`/
 * `$OUTPUT->tabtree()` rather than a new AMD module, to keep the V1 scope of
 * issue #6 free of the documented AMD-build complexity.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\external\generate_summary;
use local_ai_task_guide\local\schuelerchat_overview;
use local_ai_task_guide\summary;

require_once(__DIR__ . '/../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$tab = optional_param('tab', 'chats', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);
$studentid = optional_param('studentid', null, PARAM_INT);

// Schuelerchats sidebar sort controls (#56): an invalid/unknown value falls
// back to Issue #55's original default ("letzte Aktivitaet absteigend")
// rather than erroring — defense in depth against a stale/tampered URL.
$validsortby = [
    schuelerchat_overview::SORTBY_FIRSTNAME,
    schuelerchat_overview::SORTBY_LASTNAME,
    schuelerchat_overview::SORTBY_LASTACTIVITY,
];
$sortby = optional_param('sortby', schuelerchat_overview::SORTBY_LASTACTIVITY, PARAM_ALPHA);
if (!in_array($sortby, $validsortby, true)) {
    $sortby = schuelerchat_overview::SORTBY_LASTACTIVITY;
}
$sortdir = optional_param('sortdir', schuelerchat_overview::SORTDIR_DESC, PARAM_ALPHA);
if ($sortdir !== schuelerchat_overview::SORTDIR_ASC) {
    $sortdir = schuelerchat_overview::SORTDIR_DESC;
}

$cm = get_coursemodule_from_id(null, $cmid, 0, false, MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($cm->course, false, $cm);
require_capability('local/ai_task_guide:viewstudentchats', $context);

$canmanageprofile = has_capability('local/ai_task_guide:manageprofile', $context);
$cangeneratesummary = has_capability('local/ai_task_guide:generatesummary', $context);
$canmanageplenumsphase = has_capability('local/ai_task_guide:manageplenumsphase', $context);

$pageurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => $cmid]);

$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('dashboard_title', 'local_ai_task_guide', $cm->name));
$PAGE->set_heading($cm->name);

$profile = aufgabenprofil::get_for_cmid($cmid);

// Activate/deactivate mirrors manage_profile.php's state-machine transitions —
// offered here too so teachers needn't leave the Aufgabenchatbot-Dashboard, but
// still gated by manageprofile (PRD story 15: manage_profile.php remains "der
// gemeinsame Editor", this merely triggers the same persistent methods).
if (($action === 'activate' || $action === 'deactivate') && $canmanageprofile) {
    require_sesskey();

    if (!$profile) {
        throw new moodle_exception('error_noprofile', 'local_ai_task_guide', $pageurl);
    }

    if ($action === 'activate') {
        try {
            $profile->activate();
            redirect($pageurl, get_string('profile_activated', 'local_ai_task_guide'), null,
                \core\output\notification::NOTIFY_SUCCESS);
        } catch (moodle_exception $e) {
            redirect($pageurl, get_string('error_activatewithoutprompt', 'local_ai_task_guide'), null,
                \core\output\notification::NOTIFY_ERROR);
        }
    } else {
        $profile->deactivate();
        redirect($pageurl, get_string('profile_deactivated', 'local_ai_task_guide'), null,
            \core\output\notification::NOTIFY_SUCCESS);
    }
}

// Manual Zusammenfassung (re-)generation must run before any output is sent —
// external_api::validate_context() (called inside generate_summary::execute())
// resets $PAGE's theme/output state, exactly like the activation transitions above.
$summarytaburl = new moodle_url($pageurl, ['tab' => 'summary']);
if ($action === 'generatesummary' && $cangeneratesummary) {
    require_sesskey();

    try {
        generate_summary::execute($cmid);
        redirect($summarytaburl, get_string('dashboard_summary_generated', 'local_ai_task_guide'), null,
            \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) {
        redirect($summarytaburl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

$tabs = [
    new tabobject('chats', new moodle_url($pageurl, ['tab' => 'chats']),
        get_string('dashboard_tab_chats', 'local_ai_task_guide')),
];
if ($cangeneratesummary) {
    $tabs[] = new tabobject('summary', $summarytaburl, get_string('dashboard_tab_summary', 'local_ai_task_guide'));
}
if ($canmanageprofile) {
    $tabs[] = new tabobject('profile', new moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $cmid]),
        get_string('dashboard_tab_profile', 'local_ai_task_guide'));
}

$selectedtab = ($tab === 'summary' && $cangeneratesummary) ? 'summary' : 'chats';
$renderer = $PAGE->get_renderer('local_ai_task_guide');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('dashboard_title', 'local_ai_task_guide', $cm->name));

echo \html_writer::start_div('local-ai-task-guide-dashboard-header');

$statusstring = $profile === null
    ? get_string('dashboard_status_noprofile', 'local_ai_task_guide')
    : ($profile->is_active()
        ? get_string('profile_status_active', 'local_ai_task_guide')
        : get_string('profile_status_draft', 'local_ai_task_guide'));
echo \html_writer::tag('p', get_string('profile_currentstatus', 'local_ai_task_guide', $statusstring),
    ['class' => 'dashboard-status']);

if ($canmanageprofile && $profile !== null) {
    $toggleurl = new moodle_url($pageurl, [
        'action' => $profile->is_active() ? 'deactivate' : 'activate',
        'sesskey' => sesskey(),
    ]);
    $togglelabel = $profile->is_active()
        ? get_string('profile_deactivate', 'local_ai_task_guide')
        : get_string('profile_activate', 'local_ai_task_guide');
    echo $OUTPUT->single_button($toggleurl, $togglelabel, 'post');
}

echo \html_writer::end_div();

// Plenumsphase control (issue #7): same renderable/template as the
// activity-page shortcut (DRY) — only differs in `returnurl`, so a teacher
// staying on the Aufgabenchatbot-Dashboard is redirected back here after toggling.
if ($canmanageplenumsphase && $profile !== null) {
    echo $OUTPUT->heading(get_string('dashboard_plenumsphase', 'local_ai_task_guide'), 3);
    echo $renderer->render_plenumsphase_control($cmid, $profile, $pageurl);
}

echo $OUTPUT->tabtree($tabs, $selectedtab);

$groups = schuelerchat_overview::for_cmid($cmid, $sortby, $sortdir);

if ($selectedtab === 'summary') {
    $summary = summary::get_for_cmid($cmid);
    echo $renderer->render_teacher_summary($summary);

    if (empty($groups)) {
        echo $OUTPUT->notification(get_string('dashboard_summary_error_nochats', 'local_ai_task_guide'),
            \core\output\notification::NOTIFY_INFO);
    } else {
        $generateurl = new moodle_url($summarytaburl, ['action' => 'generatesummary', 'sesskey' => sesskey()]);
        $generatelabel = $summary === null
            ? get_string('dashboard_summary_generate', 'local_ai_task_guide')
            : get_string('dashboard_summary_refresh', 'local_ai_task_guide');
        echo $OUTPUT->single_button($generateurl, $generatelabel, 'post');
    }
} else {
    // $chatstaburl carries the active sortby/sortdir (Issue #56) so every link
    // the dashboard_chats widget builds from it — student selection and the
    // back-to-list link alike — preserves the active sort across a reload.
    // The widget's own sort-control links override sortby/sortdir on top of it.
    $chatstaburl = new moodle_url($pageurl, ['tab' => 'chats', 'sortby' => $sortby, 'sortdir' => $sortdir]);
    echo $renderer->render_teacher_chats($groups, $studentid, $chatstaburl, $sortby, $sortdir);
}

echo $OUTPUT->footer();
