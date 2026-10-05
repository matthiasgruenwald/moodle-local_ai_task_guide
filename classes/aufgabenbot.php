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

/**
 * Aufgabenbot: the single gate deciding whether the bot is usable for a user.
 *
 * Deliberately a deep, narrowly-scoped module (PRD Testing Decisions: "prefer
 * deep, testable modules") so the access rule can be unit-tested without
 * rendering or AJAX plumbing. Issue #149 consolidates the "Aufgabenbot
 * nutzbar?" decision into one public gate, {@see gate()}, combining the three
 * conditions that previously lived scattered across the page decision and the
 * webservices (Issue #3 / GLOSSARY.md "Aufgabenbot"):
 *
 * 1. The capabilities allow using the bot ({@see can_use()}).
 * 2. The Aufgabenprofil for the activity exists and is `active`
 *    (aufgabenprofil::is_active(), guarded against empty prompt by #2's
 *    activate() state machine).
 * 3. Moodle visibility/availability allows the user to access the activity
 *    (cm_info::uservisible) — "keine zweite Zugangsschiene" (PRD
 *    Implementation Decisions: "must use Moodle visibility and availability
 *    rules. If a student cannot access the activity, they cannot access the
 *    Aufgabenbot").
 *
 * The Plenumsphase lock is deliberately NOT part of this gate — it stays a
 * separate read predicate on the send/write path (issue #140), so the start
 * state can report the lock instead of denying access.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aufgabenbot {
    /**
     * The single "Aufgabenbot nutzbar?" gate (issue #149): resolves capability,
     * active profile and Moodle visibility in one decision and, on success,
     * hands back the active Aufgabenprofil.
     *
     * All consumers — the Seitenentscheid, the start-state webservice and the
     * send webservice — use exclusively this gate, so a change to the access
     * rule touches exactly this one place. Fails with the same exceptions the
     * consumers previously raised themselves: a missing capability yields a
     * {@see \required_capability_exception} (checked first, mirroring the
     * prior capability-first order), a missing/draft profile or an
     * inaccessible activity yields `aufgabenbot_error_noaccess`.
     *
     * @param cm_info $cm The course module / activity to check.
     * @param int $userid The user id to check usability for.
     * @return aufgabenprofil The active Aufgabenprofil when the bot is usable.
     * @throws \required_capability_exception When the user lacks the capabilities to use the bot.
     * @throws \moodle_exception When there is no active profile or the activity is not accessible.
     */
    public static function gate(cm_info $cm, int $userid): aufgabenprofil {
        $context = \context_module::instance($cm->id);
        if (!self::can_use($context)) {
            throw new \required_capability_exception($context, 'local/ai_task_guide:use', 'nopermissions', '');
        }

        $profile = aufgabenprofil::get_for_cmid((int) $cm->id);
        if ($profile === null || !$profile->is_active()) {
            throw new \moodle_exception('aufgabenbot_error_noaccess', 'local_ai_task_guide');
        }

        if (!self::is_activity_accessible_for($cm, $userid)) {
            throw new \moodle_exception('aufgabenbot_error_noaccess', 'local_ai_task_guide');
        }

        return $profile;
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
    private static function is_activity_accessible_for(cm_info $cm, int $userid): bool {
        // The cm_info is always resolved for a specific user (defaults to $USER); guard against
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
     * to actually chat with it. Kept public because the Plenumsphase status
     * webservice (out of scope of the #149 gate) gates on the capability alone.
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
