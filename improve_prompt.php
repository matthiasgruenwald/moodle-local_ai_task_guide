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
 * Prompt-Werkzeug: AI-generated prompt improvement for an Aufgabenprofil.
 *
 * GET  improve_prompt.php?cmid=X          → render the comparison shell; the
 *                                           generation runs client-side through the
 *                                           generate_prompt_improvement external function
 *                                           (Issue #155), so a mere view causes no AI cost.
 * POST improve_prompt.php?cmid=X          → accept the improved prompt, redirect back
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\local\cm_resolver;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- see resolve_for_page() (issue #208).
require_once(__DIR__ . '/../../config.php');

$cmid   = required_param('cmid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

[$cm, $context] = cm_resolver::resolve_for_page($cmid, 'local/ai_task_guide:manageprofile');

$manageurl = new moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $cmid]);

$profile = aufgabenprofil::get_for_cmid($cmid);

if (!$profile || trim((string) $profile->get('prompt')) === '') {
    redirect(
        $manageurl,
        get_string('improve_prompt_error_noprompt', 'local_ai_task_guide'),
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

if ($action === 'accept') {
    require_sesskey();

    $improvedprompt = required_param('improvedprompt', PARAM_RAW);
    $improvedprompt = trim($improvedprompt);

    if ($improvedprompt !== '') {
        $profile->set('prompt', $improvedprompt);
        $profile->save();
    }

    redirect(
        $manageurl,
        get_string('improve_prompt_accepted', 'local_ai_task_guide'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// The generation runs client-side through the generate_prompt_improvement external
// function (Issue #155): a mere GET no longer triggers AI cost. The AMD module calls
// the webservice via the callExternalFunction adapter, renders the side-by-side
// comparison inline and keeps the sesskey-guarded accept flow on this script.
$pageurl = new moodle_url('/local/ai_task_guide/improve_prompt.php', ['cmid' => $cmid]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('improve_prompt_title', 'local_ai_task_guide'));
$PAGE->set_heading($cm->name);

$accepturl = new moodle_url($pageurl, ['action' => 'accept', 'sesskey' => sesskey()]);

$PAGE->requires->js_call_amd('local_ai_task_guide/improvement_comparison', 'init', [[
    'cmid' => $cmid,
    'accepturl' => $accepturl->out(false),
    'cancelurl' => $manageurl->out(false),
    'sesskey' => sesskey(),
]]);

echo $OUTPUT->header();
echo html_writer::tag(
    'p',
    get_string('improve_prompt_loading', 'local_ai_task_guide'),
    ['data-region' => 'prompt-improvement-result']
);
echo $OUTPUT->footer();
