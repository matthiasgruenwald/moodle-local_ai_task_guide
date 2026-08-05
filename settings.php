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
 * Administrator settings for local_ai_task_guide.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage(
        'local_ai_task_guide',
        get_string('settings_avatar_title', 'local_ai_task_guide')
    );

    $settings->add(new admin_setting_heading(
        'local_ai_task_guide/avatar_heading',
        get_string('settings_avatar_heading', 'local_ai_task_guide'),
        get_string('settings_avatar_heading_help', 'local_ai_task_guide')
    ));

    foreach (\local_ai_task_guide\local\avatar_library::get_admin_fileareas() as $slot => $filearea) {
        $settings->add(new admin_setting_configstoredfile(
            'local_ai_task_guide/' . $filearea,
            get_string('settings_avatar_slot', 'local_ai_task_guide', substr($slot, 4)),
            get_string('settings_avatar_slot_help', 'local_ai_task_guide'),
            $filearea,
            0,
            ['maxfiles' => 1, 'accepted_types' => ['image']]
        ));
    }

    $settings->add(new admin_setting_heading(
        'local_ai_task_guide/daily_limit_heading',
        get_string('settings_daily_limit_heading', 'local_ai_task_guide'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'local_ai_task_guide/daily_limit',
        get_string('settings_daily_limit', 'local_ai_task_guide'),
        get_string('settings_daily_limit_help', 'local_ai_task_guide'),
        10,
        PARAM_INT
    ));

    $settings->add(new admin_setting_heading(
        'local_ai_task_guide/attachment_heading',
        get_string('settings_attachment_heading', 'local_ai_task_guide'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'local_ai_task_guide/attachment_maxsize',
        get_string('settings_attachment_maxsize', 'local_ai_task_guide'),
        get_string(
            'settings_attachment_maxsize_help',
            'local_ai_task_guide',
            \local_ai_task_guide\local\attachment_policy::DEFAULT_MAX_ATTACHMENT_SIZE_MB
        ),
        \local_ai_task_guide\local\attachment_policy::DEFAULT_MAX_ATTACHMENT_SIZE_MB,
        PARAM_INT
    ));

    $ADMIN->add('localplugins', $settings);
}
