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
 * Hook listener callback registrations.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook' => \core\hook\output\before_footer_html_generation::class,
        'callback' => \local_ai_task_guide\local\hook_callbacks::class . '::handle_before_footer_html_generation',
    ],
    [
        'hook' => \core_course\hook\after_form_definition::class,
        'callback' => \local_ai_task_guide\local\hook_callbacks::class . '::handle_after_form_definition',
    ],
    [
        'hook' => \core_course\hook\after_form_definition_after_data::class,
        'callback' => \local_ai_task_guide\local\hook_callbacks::class . '::handle_after_form_definition_after_data',
    ],
    [
        'hook' => \core_course\hook\after_form_submission::class,
        'callback' => \local_ai_task_guide\local\hook_callbacks::class . '::handle_after_form_submission',
    ],
    [
        'hook' => \core_course\hook\before_course_deleted::class,
        'callback' => \local_ai_task_guide\local\observers::class . '::before_course_deleted',
    ],
    [
        'hook' => \local_ai_manager\hook\purpose_usage::class,
        'callback' => \local_ai_task_guide\local\hook_callbacks::class . '::handle_purpose_usage',
    ],
];
