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
 * Kurs-Cockpit: kursweite Übersicht aller unterstützten Aktivitäten und deren Profilstatus.
 *
 * Lehrkräfte sehen alle unterstützten Aktivitäten des Kurses (alle außer `label`
 * und Blöcken) mit dem jeweiligen Profilstatus. Editing-Lehrkräfte erhalten
 * zusätzlich einen Direktlink zum gemeinsamen Aufgabenprofil-Editor (issue #8,
 * "derselbe Editor wie auf der Aktivitätsseite").
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_ai_task_guide\aufgabenprofil;

require_once(__DIR__ . '/../../config.php');

$courseid = required_param('courseid', PARAM_INT);

$course = get_course($courseid);
$context = context_course::instance($courseid);

require_login($course);
require_capability('local/ai_task_guide:viewstudentchats', $context);

$canmanageprofile = has_capability('local/ai_task_guide:manageprofile', $context);

$pageurl = new moodle_url('/local/ai_task_guide/course_cockpit.php', ['courseid' => $courseid]);

$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('cockpit_title', 'local_ai_task_guide', $course->fullname));
$PAGE->set_heading($course->fullname);

$modinfo = get_fast_modinfo($course);
$items = [];
foreach ($modinfo->cms as $cm) {
    if ($cm->modname === 'label') {
        continue;
    }

    $profile = aufgabenprofil::get_for_cmid((int) $cm->id);
    $profilestatus = $profile !== null ? $profile->get('status') : null;

    $items[] = [
        'cmid' => (int) $cm->id,
        'name' => $cm->name,
        'modname' => $cm->modname,
        'profilestatus' => $profilestatus,
        'visible' => (bool) $cm->visible,
    ];
}

$renderer = $PAGE->get_renderer('local_ai_task_guide');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('cockpit_title', 'local_ai_task_guide', $course->fullname));
echo $renderer->render_course_cockpit($courseid, $items, $canmanageprofile);
echo $OUTPUT->footer();
