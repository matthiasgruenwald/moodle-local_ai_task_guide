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
 * Navigation callbacks for local_ai_task_guide.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Add local_ai_task_guide shortcuts to the activity settings navigation.
 *
 * @param settings_navigation $nav The settings navigation instance.
 * @param context $context The context the settings navigation is being built for.
 */
function local_ai_task_guide_extend_settings_navigation(settings_navigation $nav, context $context): void {
    global $PAGE;

    if ($context->contextlevel !== CONTEXT_MODULE || $PAGE->cm === null) {
        return;
    }

    if (!\local_ai_task_guide\kurseinstellung::is_enabled_for_course((int) $PAGE->cm->course)) {
        return;
    }

    $modulesettings = $nav->find('modulesettings', navigation_node::TYPE_SETTING);
    if (!$modulesettings) {
        return;
    }

    if (has_capability('local/ai_task_guide:viewstudentchats', $context)
            && !$modulesettings->get('local_ai_task_guide_teacher_view')) {
        $modulesettings->add(
            get_string('teacherview_nav', 'local_ai_task_guide'),
            new moodle_url('/local/ai_task_guide/teacher_view.php', ['cmid' => $PAGE->cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_ai_task_guide_teacher_view'
        );
    }

    if (has_capability('local/ai_task_guide:manageprofile', $context)
            && !$modulesettings->get('local_ai_task_guide_profile_editor')) {
        $modulesettings->add(
            get_string('profile_editor_shortcut', 'local_ai_task_guide'),
            new moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $PAGE->cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_ai_task_guide_profile_editor'
        );
    }
}

/**
 * Add a Kurs-Cockpit shortcut to the course administration ("Mehr") menu.
 *
 * @param navigation_node $coursenode The course administration navigation node.
 * @param stdClass $course The course.
 * @param context $context The course context.
 */
function local_ai_task_guide_extend_navigation_course(navigation_node $coursenode, stdClass $course, context $context): void {
    if (!has_capability('local/ai_task_guide:viewstudentchats', $context)) {
        return;
    }

    if (!\local_ai_task_guide\kurseinstellung::is_enabled_for_course((int) $course->id)) {
        return;
    }

    $coursenode->add(
        get_string('cockpit_nav', 'local_ai_task_guide'),
        new moodle_url('/local/ai_task_guide/course_cockpit.php', ['courseid' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_ai_task_guide_course_cockpit'
    );
}
