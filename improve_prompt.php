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
 * GET  improve_prompt.php?cmid=X          → call AI, render side-by-side comparison
 * POST improve_prompt.php?cmid=X          → accept the improved prompt, redirect back
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\local\activity_context_extractor;
use local_ai_task_guide\output\prompt_improvement;

require_once(__DIR__ . '/../../config.php');

$cmid   = required_param('cmid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$cm = get_coursemodule_from_id(null, $cmid, 0, false, MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($cm->course, false, $cm);
require_capability('local/ai_task_guide:manageprofile', $context);

$manageurl = new moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $cmid]);

$profile = aufgabenprofil::get_for_cmid($cmid);

if (!$profile || trim((string) $profile->get('prompt')) === '') {
    redirect($manageurl, get_string('improve_prompt_error_noprompt', 'local_ai_task_guide'), null,
        \core\output\notification::NOTIFY_ERROR);
}

if ($action === 'accept') {
    require_sesskey();

    $improvedprompt = required_param('improvedprompt', PARAM_RAW);
    $improvedprompt = trim($improvedprompt);

    if ($improvedprompt !== '') {
        $profile->set('prompt', $improvedprompt);
        $profile->save();
    }

    redirect($manageurl, get_string('improve_prompt_accepted', 'local_ai_task_guide'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

// Build improvement request and call the AI.
$cminfo          = get_fast_modinfo($cm->course)->get_cm($cmid);
$activitycontext = activity_context_extractor::extract($cminfo);
$currentprompt   = (string) $profile->get('prompt');

$improvementprompt = build_improvement_prompt($activitycontext->title, $activitycontext->description, $currentprompt);

$aimanager = new \local_ai_manager\manager('singleprompt');
$result    = $aimanager->perform_request($improvementprompt, 'local_ai_task_guide', $context->id);

if ($result->get_code() !== 200) {
    redirect($manageurl, get_string('improve_prompt_error_generic', 'local_ai_task_guide'), null,
        \core\output\notification::NOTIFY_ERROR);
}

$improvedprompt = trim($result->get_content());

$pageurl = new moodle_url('/local/ai_task_guide/improve_prompt.php', ['cmid' => $cmid]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('improve_prompt_title', 'local_ai_task_guide'));
$PAGE->set_heading($cm->name);

/** @var \local_ai_task_guide\output\renderer $renderer */
$renderer = $PAGE->get_renderer('local_ai_task_guide');

echo $OUTPUT->header();
echo $renderer->render_prompt_improvement(new prompt_improvement($currentprompt, $improvedprompt, $cmid));
echo $OUTPUT->footer();

/**
 * Build the single-shot prompt asking the AI to improve the given Aufgabenprompt.
 *
 * @param string $title       Activity title.
 * @param string $description Activity description/instruction.
 * @param string $prompt      Current Aufgabenprompt to improve.
 * @return string The assembled prompt string.
 */
function build_improvement_prompt(string $title, string $description, string $prompt): string {
    $parts = [];
    $parts[] = 'Du bist ein Didaktik-Assistent. Verbessere den folgenden Aufgabenprompt anhand des Aktivitätskontexts.'
        . ' Gib NUR den verbesserten Prompt zurück, ohne Erklärung oder Präambel.';
    $parts[] = '';
    $parts[] = 'Aktivitätskontext:';
    $parts[] = 'Titel: ' . $title;
    $parts[] = 'Beschreibung: ' . $description;
    $parts[] = '';
    $parts[] = 'Aktueller Prompt:';
    $parts[] = $prompt;

    return implode("\n", $parts);
}
