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
use local_ai_task_guide\image_check;
use local_ai_task_guide\local\activity_context_extractor;
use local_ai_task_guide\local\cm_resolver;
use local_ai_task_guide\local\context_diagnosis;
use local_ai_task_guide\local\profile_inactive_hint;
use local_ai_task_guide\local\profile_transition;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- see resolve_for_page() (issue #208).
require_once(__DIR__ . '/../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

[$cm, $context] = cm_resolver::resolve_for_page($cmid, 'local/ai_task_guide:manageprofile');

$pageurl = new moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $cmid]);
$returnurl = new moodle_url('/mod/' . $cm->modname . '/view.php', ['id' => $cm->id]);

$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('profile_editortitle', 'local_ai_task_guide'));
$PAGE->set_heading($cm->name);
$PAGE->requires->js_call_amd('local_ai_task_guide/improve_button_gating', 'init');

// The context preview below the form already shows the task text and images.
$PAGE->activityheader->disable();

$profile = aufgabenprofil::get_for_cmid($cmid);

// Activate/deactivate are explicit state-machine transitions, never implied by
// posting arbitrary form data — this keeps "no activation without Aufgabenprompt"
// enforceable in one place (PRD story 17, GLOSSARY.md "Profilstatus").
if ($action === 'activate' || $action === 'deactivate') {
    require_sesskey();

    if (!$profile) {
        throw new moodle_exception('error_noprofile', 'local_ai_task_guide', $returnurl);
    }

    $result = profile_transition::apply($profile, $action);
    redirect($pageurl, $result->get_message(), null, $result->get_notificationtype());
}

// Revalidating a stale Bildverständnis-Check ("weiterhin gültig", Issue #154):
// confirms the stored diagnosis without triggering new AI cost — the module adopts
// the current activity context as the new staleness reference baseline.
if ($action === 'revalidateimagecheck') {
    require_sesskey();

    $imagecheck = image_check::get_for_cmid($cmid);
    if ($imagecheck === null) {
        throw new moodle_exception('imagecheck_error_nocheck', 'local_ai_task_guide', $returnurl);
    }

    $cminfo = get_fast_modinfo($cm->course)->get_cm($cmid);
    $imagecheck->mark_revalidated(activity_context_extractor::extract($cminfo), (int) $USER->id);

    redirect(
        $pageurl,
        get_string('imagecheck_revalidated', 'local_ai_task_guide'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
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

    $inactivehint = profile_inactive_hint::for_profile($profile);
    if ($inactivehint !== null) {
        echo $OUTPUT->notification($inactivehint, \core\output\notification::NOTIFY_WARNING);
    }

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

// Showing the panel synchronizes the stored status with the current activity
// context (Issue #154): a check whose hashes diverge is marked stale before render.
$imagecheck = image_check::get_for_cmid($cmid);
if ($imagecheck !== null) {
    $imagecheck->sync_status($activitycontext);
}
echo $renderer->render_image_check_panel($cmid, $imagecheck);
$PAGE->requires->js_call_amd('local_ai_task_guide/image_check', 'init');

echo $OUTPUT->footer();
