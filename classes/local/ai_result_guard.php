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
 * Einheitliches KI-Fehler-Mapping der External-Funktionen (Issue #164, Spec #157 Slice S4).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_manager\local\prompt_response;
use moodle_exception;

/**
 * ai_result_guard: maps an unsuccessful AI response to the localized endpoint exception.
 *
 * Extrahiert aus den vier AI-Endpunkten, die denselben Fehler-Guard kopierten
 * (Issue #164 / Spec #157 Slice S4, „Einheitliches KI-Fehler-Mapping"):
 * Nachricht senden, Unterrichts-Zusammenfassung, Bildverständnis-Check und
 * „Prüfen & verbessern". Prüft den Antwort-Code der KI-Antwort und wirft bei
 * Misserfolg die lokalisierte Ausnahme mit der KI-Fehlermeldung als debuginfo —
 * jeder Endpunkt übergibt sein eigenes Fehlerkennzeichen. Verhalten und
 * Fehlerverhalten bleiben identisch zu den bisherigen Blöcken: dieselbe
 * {@see moodle_exception} mit derselben lokalisierten Meldung und derselben
 * debuginfo-Weitergabe.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ai_result_guard {
    /**
     * Require a successful AI response, otherwise throw the endpoint's localized exception.
     *
     * Checks the response code of the AI response; any code other than 200 is a
     * failure and raises the localized exception identified by the endpoint's
     * Fehlerkennzeichen, passing the AI error message through as debuginfo —
     * exactly as the four previously duplicated guards did.
     *
     * @param prompt_response $result The AI manager's response.
     * @param string $erroridentifier The endpoint's localized error string identifier.
     * @throws moodle_exception When the AI response code is not 200.
     */
    public static function require_success(prompt_response $result, string $erroridentifier): void {
        if ($result->get_code() !== 200) {
            throw new moodle_exception($erroridentifier, 'local_ai_task_guide', '', null, $result->get_errormessage());
        }
    }
}
