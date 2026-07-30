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

/**
 * Serve plugin files: administrator-managed Aufgabenbot avatars (system context)
 * and Aufgabenchat attachments from the Anhangablage (module context, Issue #114).
 *
 * Attachment access uses the very same rule as the chat display — the person the
 * conversation belongs to, or a teacher holding `viewstudentchats` — so there is
 * no second access channel; anything else is refused.
 *
 * @param stdClass|null $course Course object.
 * @param stdClass|null $cm Course module object.
 * @param context $context File context.
 * @param string $filearea File area.
 * @param array $args Item id and filename.
 * @param bool $forcedownload Whether to force a download.
 * @param array $options File serving options.
 * @return bool
 */
function local_ai_task_guide_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []): bool {
    global $USER;

    require_login();

    if (
        $context->contextlevel === CONTEXT_SYSTEM
            && in_array($filearea, \local_ai_task_guide\local\avatar_library::get_admin_fileareas(), true)
            && count($args) === 2
            && (int) $args[0] === 0
    ) {
        $filename = clean_param($args[1], PARAM_FILE);
        $configured = ltrim((string) get_config('local_ai_task_guide', $filearea), '/');
        if ($filename === '' || $filename !== $configured) {
            return false;
        }

        $file = get_file_storage()->get_file($context->id, 'local_ai_task_guide', $filearea, 0, '/', $filename);
        if (!$file || $file->is_directory()) {
            send_file_not_found();
            return false;
        }

        send_stored_file($file, 0, 0, $forcedownload, $options + ['cacheability' => 'public']);

        return true;
    }

    if (
        $context->contextlevel === CONTEXT_MODULE
            && $filearea === \local_ai_task_guide\local\anhangablage::FILEAREA
            && count($args) === 2
    ) {
        $itemid = (int) $args[0];
        $filename = clean_param($args[1], PARAM_FILE);
        if (
            $filename === ''
                || !\local_ai_task_guide\local\anhangablage::can_access_message($itemid, $context, (int) $USER->id)
        ) {
            return false;
        }

        $file = get_file_storage()->get_file(
            $context->id,
            \local_ai_task_guide\local\anhangablage::COMPONENT,
            $filearea,
            $itemid,
            '/',
            $filename
        );
        if (!$file || $file->is_directory()) {
            send_file_not_found();
            return false;
        }

        send_stored_file($file, 0, 0, $forcedownload, $options + ['cacheability' => 'private']);

        return true;
    }

    return false;
}

/**
 * Add local_ai_task_guide shortcuts to the activity settings navigation.
 *
 * @param settings_navigation $nav The settings navigation instance.
 * @param context $context The context the settings navigation is being built for.
 */
function local_ai_task_guide_extend_settings_navigation(settings_navigation $nav, context $context): void {
    try {
        global $PAGE;

        if ($context->contextlevel !== CONTEXT_MODULE || $PAGE->cm === null) {
            return;
        }

        if (!\local_ai_task_guide\local\seitenentscheid::is_course_enabled((int) $PAGE->cm->course)) {
            return;
        }

        $modulesettings = $nav->find('modulesettings', navigation_node::TYPE_SETTING);
        if (!$modulesettings) {
            return;
        }

        if (
            has_capability('local/ai_task_guide:manageprofile', $context)
                && !$modulesettings->get('local_ai_task_guide_profile_editor')
        ) {
            $modulesettings->add(
                get_string('profile_nav', 'local_ai_task_guide'),
                new moodle_url('/local/ai_task_guide/manage_profile.php', ['cmid' => $PAGE->cm->id]),
                navigation_node::TYPE_SETTING,
                null,
                'local_ai_task_guide_profile_editor'
            );
        }

        if (
            has_capability('local/ai_task_guide:viewstudentchats', $context)
                && !$modulesettings->get('local_ai_task_guide_dashboard')
        ) {
            $modulesettings->add(
                get_string('dashboard_nav', 'local_ai_task_guide'),
                new moodle_url('/local/ai_task_guide/dashboard.php', ['cmid' => $PAGE->cm->id]),
                navigation_node::TYPE_SETTING,
                null,
                'local_ai_task_guide_dashboard'
            );
        }
    } catch (\Throwable $e) {
        debugging('local_ai_task_guide extend_settings_navigation: ' . $e->getMessage(), DEBUG_DEVELOPER);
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
    try {
        if (!has_capability('local/ai_task_guide:viewstudentchats', $context)) {
            return;
        }

        if (!\local_ai_task_guide\local\seitenentscheid::is_course_enabled((int) $course->id)) {
            return;
        }

        $coursenode->add(
            get_string('cockpit_nav', 'local_ai_task_guide'),
            new moodle_url('/local/ai_task_guide/course_cockpit.php', ['courseid' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_ai_task_guide_course_cockpit'
        );
    } catch (\Throwable $e) {
        debugging('local_ai_task_guide extend_navigation_course: ' . $e->getMessage(), DEBUG_DEVELOPER);
    }
}
