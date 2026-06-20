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
 * Aufgabenbot: resolves whether the task bot is visible/usable for a user on an activity.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

use cm_info;
use context;

defined('MOODLE_INTERNAL') || die();

/**
 * Aufgabenbot: pure resolution logic deciding when the bot appears for a user.
 *
 * Deliberately a deep, narrowly-scoped module (PRD Testing Decisions: "prefer
 * deep, testable modules") so visibility rules can be unit-tested without
 * rendering or AJAX plumbing. Combines two independent gates documented in
 * Issue #3 / CONTEXT.md "Aufgabenbot":
 *
 * 1. The Aufgabenprofil for the activity must exist and be `active`
 *    (aufgabenprofil::is_active(), guarded against empty prompt by #2's
 *    activate() state machine).
 * 2. Moodle visibility/availability must allow the user to access the
 *    activity (cm_info::uservisible) — "keine zweite Zugangsschiene" (PRD
 *    Implementation Decisions: "must use Moodle visibility and availability
 *    rules. If a student cannot access the activity, they cannot access the
 *    Aufgabenbot").
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aufgabenbot {

    /**
     * Whether the Aufgabenbot is visible/usable for the given user on the given activity.
     *
     * Both gates are required: an active profile alone is not enough if the
     * activity is hidden/unavailable to the user, and a visible activity alone
     * is not enough without an active profile (Acceptance criterion: "Bot
     * erscheint nur bei aktivem Profil; verschwindet bei draft, bei nicht
     * sichtbarer/verfuegbarer Aktivitaet").
     *
     * @param cm_info $cm The course module / activity to check.
     * @param int $userid The user id to check visibility for.
     * @return bool True if the Aufgabenbot should be shown/usable for this user on this activity.
     */
    public static function is_visible_for(cm_info $cm, int $userid): bool {
        if (!self::has_active_profile((int) $cm->id)) {
            return false;
        }

        return self::is_activity_accessible_for($cm, $userid);
    }

    /**
     * Whether an active Aufgabenprofil exists for the given activity.
     *
     * @param int $cmid The course module id.
     * @return bool True if an Aufgabenprofil exists and is active.
     */
    public static function has_active_profile(int $cmid): bool {
        $profile = aufgabenprofil::get_for_cmid($cmid);

        return $profile !== null && $profile->is_active();
    }

    /**
     * Whether the activity is accessible for the user according to Moodle's own rules.
     *
     * Deliberately delegates to cm_info::uservisible — Moodle's combined
     * visibility/availability/groupmembership verdict for the *current* user
     * context of $cm — instead of re-implementing visibility logic, per PRD:
     * "local_ai_task_guide must use Moodle visibility and availability rules.
     * [...] no second access channel."
     *
     * @param cm_info $cm The course module / activity to check.
     * @param int $userid The user id to check visibility for.
     * @return bool True if the user can access the activity.
     */
    public static function is_activity_accessible_for(cm_info $cm, int $userid): bool {
        // cm_info is always resolved for a specific user (defaults to $USER); guard against
        // accidentally checking a cm_info that was resolved for a different user.
        if ((int) $cm->get_modinfo()->get_user_id() !== $userid) {
            $modinfo = get_fast_modinfo($cm->get_course(), $userid);
            $cm = $modinfo->get_cm($cm->id);
        }

        return (bool) $cm->uservisible;
    }

    /**
     * Whether the capabilities held in the given context allow using the Aufgabenbot.
     *
     * Students hold `local/ai_task_guide:use`; teachers with `manageprofile` or
     * `viewstudentchats` may also use the bot to test it in their own role
     * (issue #22). This OR-condition must be applied everywhere the bot is
     * gated, not only where the widget is displayed — issue #46 HITL finding:
     * {@see \local_ai_task_guide\external\send_message} and
     * {@see \local_ai_task_guide\external\get_plenumsphase_status} enforced
     * only `use`, so a teacher saw the widget but got "nopermissions" trying
     * to actually chat with it.
     *
     * @param context $context The activity's module context.
     * @return bool True if the capabilities allow using the Aufgabenbot.
     */
    public static function can_use(context $context): bool {
        return has_capability('local/ai_task_guide:use', $context)
            || has_capability('local/ai_task_guide:manageprofile', $context)
            || has_capability('local/ai_task_guide:viewstudentchats', $context);
    }
}
