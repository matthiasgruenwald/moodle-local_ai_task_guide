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
 * Aufgabenprofil editor: shared entry point for creating, editing, activating
 * and deactivating an Aufgabenprofil for one activity (cmid).
 *
 * Reachable from the activity page and, later, the Kurs-Cockpit (issue #8) —
 * "ein gemeinsamer Editor unabhaengig vom Einstiegspunkt" (PRD story 15).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\form\aufgabenprofil_form;
use local_ai_task_guide\local\activity_context_extractor;
use local_ai_task_guide\local\context_diagnosis;
use local_ai_task_guide\local\profile_transition;

require_once(__DIR__ . '/../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$cm = get_coursemodule_from_id(null, $cmid, 0, false, MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($cm->course, false, $cm);
require_capability('local/ai_task_guide:manageprofile', $context);

$pageurl = new moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $cmid]);
$returnurl = new moodle_url('/mod/' . $cm->modname . '/view.php', ['id' => $cm->id]);

$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('profile_editortitle', 'local_ai_task_guide'));
$PAGE->set_heading($cm->name);
$PAGE->requires->js_call_amd('local_ai_task_guide/promptimprove', 'init');

// The context preview below the form already shows the task text and images.
$PAGE->activityheader->disable();

$profile = aufgabenprofil::get_for_cmid($cmid);

// Activate/deactivate are explicit state-machine transitions, never implied by
// posting arbitrary form data — this keeps "no activation without Aufgabenprompt"
// enforceable in one place (PRD story 17, CONTEXT.md "Profilstatus").
if ($action === 'activate' || $action === 'deactivate') {
    require_sesskey();

    if (!$profile) {
        throw new moodle_exception('error_noprofile', 'local_ai_task_guide', $returnurl);
    }

    $result = profile_transition::apply($profile, $action);
    redirect($pageurl, $result->get_message(), null, $result->get_notificationtype());
}

$form = new aufgabenprofil_form($pageurl, ['persistent' => $profile]);
$form->set_data((object) ['cmid' => $cmid]);

if ($form->is_cancelled()) {
    redirect($returnurl);
} else if ($data = $form->get_data()) {
    $data->cmid = $cmid;

    if ($profile) {
        $profile->from_record($data);
        $profile->save();
    } else {
        $profile = new aufgabenprofil(0, $data);
        $profile->save();
    }

    if (!empty($data->improveprompt)) {
        redirect(new moodle_url('/local/ai_task_guide/improve_prompt.php', ['cmid' => $cmid]));
    }

    redirect(
        $pageurl,
        get_string('profile_saved', 'local_ai_task_guide'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();

if ($profile) {
    $statusstring = $profile->is_active()
        ? get_string('profile_status_active', 'local_ai_task_guide')
        : get_string('profile_status_draft', 'local_ai_task_guide');
    echo $OUTPUT->notification(
        get_string('profile_currentstatus', 'local_ai_task_guide', $statusstring),
        \core\output\notification::NOTIFY_INFO
    );

    $toggleurl = new moodle_url($pageurl, [
        'action' => $profile->is_active() ? 'deactivate' : 'activate',
        'sesskey' => sesskey(),
    ]);
    $togglelabel = $profile->is_active()
        ? get_string('profile_deactivate', 'local_ai_task_guide')
        : get_string('profile_activate', 'local_ai_task_guide');

    $togglebuttonoptions = [];
    if (!$profile->is_active() && !$profile->can_activate()) {
        // Disable the "Aktivieren" button up front instead of letting the user
        // hit the error_activatewithoutprompt error after submitting (issue #28).
        $togglebuttonoptions['disabled'] = true;
        $togglebuttonoptions['tooltip'] = get_string('error_activatewithoutprompt', 'local_ai_task_guide');
    }

    echo $OUTPUT->single_button($toggleurl, $togglelabel, 'post', $togglebuttonoptions);
}

$form->display();

$cminfo = get_fast_modinfo($cm->course)->get_cm($cmid);
$activitycontext = activity_context_extractor::extract($cminfo);
$activityavailable = trim($activitycontext->title) !== '' || trim($activitycontext->description) !== '';
$prompt = $profile !== null ? (string) $profile->get('prompt') : null;
$bottitle = $profile !== null ? (string) $profile->get('title') : null;
$botopener = $profile !== null ? (string) $profile->get('opener') : null;
$boticon = $profile !== null ? (string) $profile->get('icon') : null;
$diagnosis = context_diagnosis::build($activitycontext, $prompt, $activityavailable, $bottitle, $botopener, $boticon);

/** @var \local_ai_task_guide\output\renderer $renderer */
$renderer = $PAGE->get_renderer('local_ai_task_guide');
echo $renderer->render_context_preview($activitycontext, $diagnosis);

echo $OUTPUT->heading(get_string('imagecheck_title', 'local_ai_task_guide'), 3);
$existingcheck = \local_ai_task_guide\image_check::get_for_cmid($cmid);
echo html_writer::start_div('local-ai-task-guide-imagecheck', ['data-region' => 'imagecheck', 'data-cmid' => $cmid]);
echo html_writer::tag('button', get_string('imagecheck_button', 'local_ai_task_guide'), [
    'type' => 'button',
    'class' => 'btn btn-secondary',
    'data-action' => 'imagecheck-run',
]);
echo html_writer::div('', 'imagecheck-result mt-2', ['data-region' => 'imagecheck-result']);
if ($existingcheck !== null) {
    $suggestions = json_decode((string) $existingcheck->get('suggestions'), true) ?? [];
    echo html_writer::div(
        format_text($existingcheck->get('diagnosis'), FORMAT_MOODLE),
        'imagecheck-diagnosis alert alert-info mt-2'
    );
    if (!empty($suggestions)) {
        echo html_writer::tag('p', get_string('imagecheck_suggestions', 'local_ai_task_guide'), ['class' => 'fw-bold']);
        foreach ($suggestions as $i => $suggestion) {
            $checkboxid = 'imagecheck-suggestion-' . $i;
            echo html_writer::start_div('form-check');
            echo html_writer::empty_tag('input', [
                'type' => 'checkbox',
                'class' => 'form-check-input',
                'id' => $checkboxid,
                'data-region' => 'imagecheck-suggestion',
                'value' => s($suggestion),
            ]);
            echo html_writer::tag('label', s($suggestion), ['class' => 'form-check-label', 'for' => $checkboxid]);
            echo html_writer::end_div();
        }
        echo html_writer::tag('button', get_string('imagecheck_apply', 'local_ai_task_guide'), [
            'type' => 'button',
            'class' => 'btn btn-primary mt-2',
            'data-action' => 'imagecheck-apply',
        ]);
    }
    if ($existingcheck->get('status') === \local_ai_task_guide\image_check::STATUS_STALE) {
        echo html_writer::div(
            get_string('imagecheck_stale_warning', 'local_ai_task_guide'),
            'alert alert-warning mt-2'
        );
    }
}
echo html_writer::end_div();
$PAGE->requires->js_call_amd('local_ai_task_guide/image_check', 'init');

echo $OUTPUT->footer();
