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
 * cm_resolver: resolves a cmid to its cm_info plus module context for external functions.
 *
 * Extrahiert aus den fünf External-Funktionen, die denselben Auflösungsblock
 * kopierten (Issue #160 / Spec #157 Slice S3, "Ein einziger CM-Auflöser"):
 * Kurs-Record-Lookup, Kontext-Instanziierung und Kontext-Validierung in fester
 * Reihenfolge — erst Kontext + Validierung ({@see external_api::validate_context()},
 * "keine zweite Zugangsschiene"), dann Modinfo/cm_info. Verhalten und
 * Fehlerverhalten bleiben identisch zu den bisherigen Blöcken: eine unbekannte
 * cmid wirft weiterhin {@see \dml_missing_record_exception}, fehlender Zugang
 * weiterhin {@see \require_login_exception}.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cm_resolver {
    /**
     * Resolve a cmid into the user-scoped cm_info and the validated module context.
     *
     * Fixed order: instantiate the module context, validate it (which rejects
     * unknown/inaccessible/hidden activities via require_login), and only then
     * build the modinfo/cm_info — the access decision consistently happens
     * before any Modinfo work (Spec #157 S3, user story 8).
     *
     * @param int $cmid The course module id.
     * @return array{0: \cm_info, 1: context_module} The user-scoped cm_info and the validated context.
     * @throws \dml_missing_record_exception When the cmid does not exist.
     * @throws \require_login_exception When the current user may not access the activity.
     */
    public static function resolve(int $cmid): array {
        global $USER;

        $context = context_module::instance($cmid);
        external_api::validate_context($context);

        $cmrecord = self::get_cm_record($cmid);
        $cm = get_fast_modinfo($cmrecord->course, (int) $USER->id)->get_cm($cmid);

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
