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
 * Value object: outcome of an Aufgabenprofil activate/deactivate transition.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;

/**
 * profile_transition: single source of truth for the Aufgabenprofil
 * activate/deactivate transition, shared by dashboard.php and manage_profile.php.
 *
 * Both entry points offered the same transition with duplicated try/catch and
 * status-message logic (PRD story 15: "ein gemeinsamer Editor unabhaengig vom
 * Einstiegspunkt" — the same principle now applies to the transition itself).
 * Callers still own the redirect (a Moodle page-flow side effect that would
 * make this module untestable), they only ask it what happened.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class profile_transition {
    /** The requested transition succeeded. */
    const OUTCOME_SUCCESS = 'success';

    /** The requested transition was rejected (e.g. activation without Aufgabenprompt). */
    const OUTCOME_ERROR = 'error';

    /**
     * Create a transition result.
     *
     * @param string $outcome One of the OUTCOME_* constants.
     * @param string $langkey Lang string key (component local_ai_task_guide) describing the outcome.
     */
    private function __construct(
        /** @var string The transition outcome. */
        private readonly string $outcome,
        /** @var string The language string key describing the outcome. */
        private readonly string $langkey,
    ) {
    }

    /**
     * Apply an activate/deactivate transition to an Aufgabenprofil.
     *
     * Mirrors the Profilstatus state machine (GLOSSARY.md "Profilstatus"):
     * activation is blocked when the Aufgabenprompt is empty; deactivation
     * always succeeds and keeps all profile data, chats and summaries intact.
     *
     * @param aufgabenprofil $profile The profile to transition.
     * @param string $action Either 'activate' or anything else is treated as 'deactivate',
     *                       matching the callers' existing `$action === 'activate' ? ... : ...` branching.
     * @return self
     */
    public static function apply(aufgabenprofil $profile, string $action): self {
        if ($action === 'activate') {
            try {
                $profile->activate();

                return new self(self::OUTCOME_SUCCESS, 'profile_activated');
            } catch (\moodle_exception $e) {
                return new self(self::OUTCOME_ERROR, 'error_activatewithoutprompt');
            }
        }

        $profile->deactivate();

        return new self(self::OUTCOME_SUCCESS, 'profile_deactivated');
    }

    /**
     * Whether the transition succeeded.
     *
     * @return bool
     */
    public function is_success(): bool {
        return $this->outcome === self::OUTCOME_SUCCESS;
    }

    /**
     * The status message to show the user, resolved from the lang key.
     *
     * @return string
     */
    public function get_message(): string {
        return get_string($this->langkey, 'local_ai_task_guide');
    }

    /**
     * The notification type to use when displaying {@see get_message()}.
     *
     * @return string One of \core\output\notification::NOTIFY_*.
     */
    public function get_notificationtype(): string {
        return $this->is_success()
            ? \core\output\notification::NOTIFY_SUCCESS
            : \core\output\notification::NOTIFY_ERROR;
    }
}
