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
 * Plugin uninstallation (Issue #203).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Remove the plugin's settings from the config table on uninstall.
 *
 * Moodle drops the plugin's own data tables automatically (install.xml) but
 * leaves plugin settings in mdl_config_plugins behind — this is the missing
 * clean-up step (Issue #203).
 *
 * @return bool
 */
function xmldb_local_ai_task_guide_uninstall() {
    unset_all_config_for_plugin('local_ai_task_guide');

    return true;
}
