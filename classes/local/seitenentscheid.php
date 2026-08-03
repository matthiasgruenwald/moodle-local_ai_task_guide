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
 * Seitenentscheid: one visibility decision per page build, cached request-static.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use cm_info;
use context_module;
use local_ai_task_guide\aufgabenbot;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\kurseinstellung;

/**
 * seitenentscheid: answers "which surfaces appear for this person on this page?" exactly once.
 *
 * Request-static cache keyed by (cmid, userid). No MUC, no cross-request persistence.
 * Footer hook and both navigation callbacks read the same result.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class seitenentscheid {
    /** @var array<string, self> */
    private static array $cache = [];

    /** @var array<int, bool> */
    private static array $coursecache = [];

    /** @var bool Whether the Aufgabenbot widget appears. */
    public readonly bool $showaufgabenbot;

    /** @var bool Whether the Zahnrad-Einstieg (config icon) appears. */
    public readonly bool $showconfigicon;

    /** @var bool Whether the Plenumsphase-Shortcut appears. */
    public readonly bool $showplenumsphase;

    /** @var aufgabenprofil|null The loaded Aufgabenprofil for this activity. */
    public readonly ?aufgabenprofil $profile;

    /**
     * Constructor.
     *
     * @param bool $showaufgabenbot Whether the Aufgabenbot widget appears.
     * @param bool $showconfigicon Whether the Zahnrad-Einstieg appears.
     * @param bool $showplenumsphase Whether the Plenumsphase-Shortcut appears.
     * @param aufgabenprofil|null $profile The loaded Aufgabenprofil.
     */
    private function __construct(
        bool $showaufgabenbot,
        bool $showconfigicon,
        bool $showplenumsphase,
        ?aufgabenprofil $profile
    ) {
        $this->showaufgabenbot = $showaufgabenbot;
        $this->showconfigicon = $showconfigicon;
        $this->showplenumsphase = $showplenumsphase;
        $this->profile = $profile;
    }

    /**
     * Compute or retrieve the visibility decision for a course module and user.
     *
     * @param cm_info $cm The course module.
     * @param int $userid The user id.
     * @return self
     */
    public static function for_page(cm_info $cm, int $userid): self {
        $key = $cm->id . ':' . $userid;
        if (!isset(self::$cache[$key])) {
            self::$cache[$key] = self::compute($cm, $userid);
        }

        return self::$cache[$key];
    }

    /**
     * Whether the Aufgabenchatbot is enabled for the given course (request-static cached).
     *
     * @param int $courseid The course id.
     * @return bool
     */
    public static function is_course_enabled(int $courseid): bool {
        if (!isset(self::$coursecache[$courseid])) {
            self::$coursecache[$courseid] = kurseinstellung::is_enabled_for_course($courseid);
        }

        return self::$coursecache[$courseid];
    }

    /**
     * Clear all request-static caches.
     */
    public static function reset(): void {
        self::$cache = [];
        self::$coursecache = [];
    }

    /**
     * Compute the visibility decision for a course module and user.
     *
     * @param cm_info $cm The course module.
     * @param int $userid The user id.
     * @return self
     */
    private static function compute(cm_info $cm, int $userid): self {
        if (!self::is_course_enabled((int) $cm->course)) {
            return new self(false, false, false, null);
        }

        $context = context_module::instance($cm->id);

        // The single "Aufgabenbot nutzbar?" gate (issue #149) decides showaufgabenbot
        // and hands over the active profile. A denial (missing capability, missing/draft
        // profile or inaccessible activity) surfaces as an exception and simply means
        // "do not show the bot" for the page decision — the other surfaces are computed
        // independently below. Anything that is not one of the gate's two denial
        // exceptions is a real error and is rethrown so the Fehlerschott reports it.
        try {
            $profile = aufgabenbot::gate($cm, $userid);
            $showaufgabenbot = true;
        } catch (\moodle_exception $e) {
            if (!$e instanceof \required_capability_exception && $e->errorcode !== 'aufgabenbot_error_noaccess') {
                throw $e;
            }
            $profile = aufgabenprofil::get_for_cmid((int) $cm->id);
            $showaufgabenbot = false;
        }

        $showconfigicon = has_capability('local/ai_task_guide:manageprofile', $context, $userid);

        $showplenumsphase = has_capability('local/ai_task_guide:manageplenumsphase', $context, $userid)
            && $profile !== null
            && $profile->is_active();

        return new self($showaufgabenbot, $showconfigicon, $showplenumsphase, $profile);
    }
}
