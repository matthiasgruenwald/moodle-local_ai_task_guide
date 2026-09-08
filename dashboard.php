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
use local_ai_task_guide\local\cm_resolver;
use local_ai_task_guide\local\lesevertrag;
use local_ai_task_guide\local\profile_transition;
use local_ai_task_guide\local\schuelerchat_overview;
use local_ai_task_guide\local\zusammenfassung_erzeugen;
use local_ai_task_guide\summary;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- see resolve_for_page() (issue #208).
require_once(__DIR__ . '/../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$tab = optional_param('tab', 'chats', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);
$studentid = optional_param('studentid', null, PARAM_INT);

// Schuelerchats sidebar sort controls (#56): an invalid/unknown value falls
// back to Issue #55's original default ("letzte Aktivitaet absteigend")
// rather than erroring — defense in depth against a stale/tampered URL.
// Sortier-Politik (valid keys, fallback) lives in schuelerchat_overview (#59).
[$sortby, $sortdir] = schuelerchat_overview::resolve_sort(
    optional_param('sortby', null, PARAM_ALPHA),
    optional_param('sortdir', null, PARAM_ALPHA)
);

[$cm, $context] = cm_resolver::resolve_for_page($cmid, 'local/ai_task_guide:viewstudentchats');

$canmanageprofile = has_capability('local/ai_task_guide:manageprofile', $context);
$cangeneratesummary = has_capability('local/ai_task_guide:generatesummary', $context);
$canmanageplenumsphase = has_capability('local/ai_task_guide:manageplenumsphase', $context);

$pageurl = new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => $cmid]);

$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('dashboard_title', 'local_ai_task_guide', $cm->name));
$PAGE->set_heading($cm->name);

// The activity description is useful here, but should not push the dashboard
// content down on every visit. Keep Moodle's own rendered intro (including
// embedded files) behind a native disclosure widget.
if (!empty($PAGE->activityrecord->intro)) {
    $description = format_module_intro($cm->modname, $PAGE->activityrecord, $cm->id);
    $PAGE->activityheader->set_description(
        html_writer::tag(
            'details',
            html_writer::tag('summary', get_string('dashboard_tasktext_show', 'local_ai_task_guide')) . $description,
            ['class' => 'local-ai-task-guide-dashboard-tasktext']
        )
    );
}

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

    $result = profile_transition::apply($profile, $action);
    redirect($pageurl, $result->get_message(), null, $result->get_notificationtype());
}

$summarytaburl = new moodle_url($pageurl, ['tab' => 'summary']);
if ($action === 'generatesummary' && $cangeneratesummary) {
    require_sesskey();

    // WYSIWYG one-time override (Issue #63): whatever the teacher submitted in the
    // textarea, including an emptied field, is passed through as-is — no silent
    // fallback to the profile default inside the operation.
    $summaryfocusoverride = optional_param('summaryfocusoverride', '', PARAM_RAW);

    try {
        zusammenfassung_erzeugen::execute($cmid, $cm->name, $context, $summaryfocusoverride);
        redirect(
            $summarytaburl,
            get_string('dashboard_summary_generated', 'local_ai_task_guide'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    } catch (moodle_exception $e) {
        redirect($summarytaburl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

$tabs = [
    new tabobject(
        'chats',
        new moodle_url($pageurl, ['tab' => 'chats']),
        get_string('dashboard_tab_chats', 'local_ai_task_guide')
    ),
];
if ($cangeneratesummary) {
    $tabs[] = new tabobject('summary', $summarytaburl, get_string('dashboard_tab_summary', 'local_ai_task_guide'));
}
if ($canmanageprofile) {
    $tabs[] = new tabobject(
        'profile',
        new moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $cmid]),
        get_string('dashboard_tab_profile', 'local_ai_task_guide')
    );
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
echo \html_writer::tag(
    'p',
    get_string('profile_currentstatus', 'local_ai_task_guide', $statusstring),
    ['class' => 'dashboard-status']
);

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
    echo $renderer->render_teacher_summary($summary, $context);

    if (empty($groups)) {
        echo $OUTPUT->notification(
            get_string('dashboard_summary_error_nochats', 'local_ai_task_guide'),
            \core\output\notification::NOTIFY_INFO
        );
    } else {
        $generateurl = new moodle_url($summarytaburl, ['action' => 'generatesummary', 'sesskey' => sesskey()]);
        $generatelabel = $summary === null
            ? get_string('dashboard_summary_generate', 'local_ai_task_guide')
            : get_string('dashboard_summary_refresh', 'local_ai_task_guide');

        // One-time Schwerpunkt override (Issue #63): prefilled with the profile
        // default, but submitted WYSIWYG — clearing it means "no Schwerpunkt for
        // this run", not a silent fallback to the default.
        $summaryfocusdefault = $profile !== null ? (string) $profile->get('summaryfocus') : '';

        echo \html_writer::start_tag('form', ['method' => 'post', 'action' => $generateurl->out_omit_querystring()]);
        foreach ($generateurl->params() as $paramname => $paramvalue) {
            echo \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $paramname, 'value' => $paramvalue]);
        }
        echo \html_writer::start_div('form-group');
        echo \html_writer::tag(
            'label',
            get_string('profile_summaryfocus', 'local_ai_task_guide'),
            ['for' => 'id_summaryfocusoverride', 'class' => 'form-label']
        );
        echo $OUTPUT->help_icon('profile_summaryfocus', 'local_ai_task_guide');
        echo \html_writer::tag('textarea', s($summaryfocusdefault), [
            'name' => 'summaryfocusoverride',
            'id' => 'id_summaryfocusoverride',
            'rows' => 3,
            'class' => 'form-control',
        ]);
        echo \html_writer::end_div();
        echo \html_writer::empty_tag('input', [
            'type' => 'submit',
            'value' => $generatelabel,
            'class' => 'btn btn-primary',
        ]);
        echo \html_writer::end_tag('form');
    }
} else {
    // The $chatstaburl carries the active sortby/sortdir (Issue #56) so every link
    // the dashboard_chats widget builds from it — student selection and the
    // back-to-list link alike — preserves the active sort across a reload.
    // The widget's own sort-control links override sortby/sortdir on top of it.
    $chatstaburl = new moodle_url($pageurl, ['tab' => 'chats', 'sortby' => $sortby, 'sortdir' => $sortdir]);

    // Issue #178: messages for the selected student are authorised and sourced
    // through the Lesevertrag, making it the single read path for both adapters.
    // The effective selection mirrors dashboard_chats::resolve_selected_group():
    // explicit studentid wins; otherwise the topmost group (already sorted) is used.
    $effectivestudentid = $studentid ?? (empty($groups) ? null : (int) $groups[0]->user->id);
    if ($effectivestudentid !== null) {
        foreach ($groups as &$group) {
            if ((int) $group->user->id === $effectivestudentid) {
                $group->messages = lesevertrag::get_message_records(
                    $cmid,
                    $effectivestudentid,
                    (int) $USER->id,
                    $context
                );
                break;
            }
        }
        unset($group);
    }

    echo $renderer->render_teacher_chats($groups, $studentid, $chatstaburl, $context, $sortby, $sortdir);
}

echo $OUTPUT->footer();
