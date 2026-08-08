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
 * Einziger CM-/Kontext-Aufloeser der External-Funktionen (Issue #160, Spec #157 Slice S3).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use context_module;
use core_external\external_api;

/**
 * cm_resolver: resolves a cmid to its cm_info plus module context.
 *
 * Two entry points for two caller types (Issue #177):
 * - {@see resolve()} for External Functions (Webservice): validates context via
 *   {@see external_api::validate_context()}, then optionally checks a capability.
 * - {@see resolve_for_page()} for Seiten-Controller: calls require_login for the
 *   course module, then checks the given capability.
 *
 * Extrahiert aus den fünf External-Funktionen, die denselben Auflösungsblock
 * kopierten (Issue #160 / Spec #157 Slice S3). Verhalten und Fehlerverhalten
 * bleiben identisch: eine unbekannte cmid wirft {@see \dml_missing_record_exception},
 * fehlender Zugang {@see \require_login_exception}.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cm_resolver {
    /**
     * Resolve a cmid for an External Function (Webservice).
     *
     * Fixed order: instantiate the module context, validate it via
     * {@see external_api::validate_context()} (which rejects unknown/inaccessible/
     * hidden activities via require_login — "keine zweite Zugangsschiene"), optionally
     * check a capability, and only then build the modinfo/cm_info.
     *
     * @param int    $cmid       The course module id.
     * @param string $capability Optional capability to check after context validation;
     *                           empty string skips the check.
     * @return array{0: \cm_info, 1: context_module} The user-scoped cm_info and the validated context.
     * @throws \dml_missing_record_exception   When the cmid does not exist.
     * @throws \require_login_exception        When the current user may not access the activity.
     * @throws \required_capability_exception  When $capability is non-empty and the user lacks it.
     */
    public static function resolve(int $cmid, string $capability = ''): array {
        global $USER;

        $context = context_module::instance($cmid);
        external_api::validate_context($context);

        if ($capability !== '') {
            require_capability($capability, $context);
        }

        $cmrecord = self::get_cm_record($cmid);
        $cm = get_fast_modinfo($cmrecord->course, (int) $USER->id)->get_cm($cmid);

        return [$cm, $context];
    }

    /**
     * Resolve a cmid for a Seiten-Controller (page script).
     *
     * Fixed order: instantiate the module context, require_login for the course module
     * (which handles course/module availability, hidden activities, and Moodle's login
     * redirect — distinct from the Webservice validate_context path), then check the
     * given capability. Only then builds modinfo/cm_info.
     *
     * @param int    $cmid       The course module id.
     * @param string $capability Capability to check after login (e.g. 'local/ai_task_guide:viewstudentchats').
     * @return array{0: \cm_info, 1: context_module} The user-scoped cm_info and the validated context.
     * @throws \dml_missing_record_exception   When the cmid does not exist.
     * @throws \require_login_exception        When the current user may not access the activity or course.
     * @throws \required_capability_exception  When the user lacks the required capability.
     */
    public static function resolve_for_page(int $cmid, string $capability): array {
        global $USER;

        $cmstdclass = get_coursemodule_from_id(null, $cmid, 0, false, MUST_EXIST);
        $context = context_module::instance($cmid);
        require_login($cmstdclass->course, false, $cmstdclass);
        require_capability($capability, $context);

        $cm = get_fast_modinfo($cmstdclass->course, (int) $USER->id)->get_cm($cmid);

        return [$cm, $context];
    }

    /**
     * Fetch the course module's own record (id, course) — the Kurs-Record-Lookup
     * that the previous per-function resolution blocks all started from.
     *
     * @param int $cmid The course module id.
     * @return \stdClass The course_modules record (id, course).
     * @throws \dml_missing_record_exception When the cmid does not exist.
     */
    private static function get_cm_record(int $cmid): \stdClass {
        global $DB;

        return $DB->get_record('course_modules', ['id' => $cmid], 'id, course', MUST_EXIST);
    }
}
