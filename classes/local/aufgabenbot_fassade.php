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
 * Aufgabenbot-Fassade: tiefes Modul für den Aufgabenbot einer Aktivität für eine Person (Issue #193, Spec #188).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use context_module;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_ai_task_guide\aufgabenbot;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\image_check;
use local_ai_task_guide\message;
use local_ai_task_guide\message_limit;
use local_ai_task_guide\summary;

/**
 * aufgabenbot_fassade: "der Aufgabenbot dieser Aktivität für diese Person".
 *
 * Analogous to {@see \block_ai_chat\manager}, which is block_ai_chat's deep
 * module owning the AI chat context for one activity and one user. Resolves
 * Course Module and module context via {@see cm_resolver::resolve()} once,
 * calls {@see aufgabenbot::gate()} — the single access decision — and holds
 * the returned Aufgabenprofil. All domain operations are methods on this
 * class; external functions become thin adapters.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aufgabenbot_fassade {
    /** @var \cm_info The course module info. */
    private \cm_info $cm;

    /** @var context_module The validated module context. */
    private context_module $context;

    /** @var aufgabenprofil The active Aufgabenprofil returned by the gate. */
    private aufgabenprofil $profile;

    /** @var int The user id. */
    private int $userid;

    /**
     * Construct the Fassade for one activity and one person.
     *
     * Resolves CM and context, then runs the access gate. Throws on any access
     * failure — same exceptions as {@see aufgabenbot::gate()}.
     *
     * @param int $cmid   The course module id of the activity.
     * @param int $userid The user id.
     * @throws \required_capability_exception When the user lacks the use capability.
     * @throws \moodle_exception              When there is no active profile or the activity is inaccessible.
     */
    public function __construct(int $cmid, int $userid) {
        [$this->cm, $this->context] = cm_resolver::resolve($cmid);
        $this->userid = $userid;
        $this->profile = aufgabenbot::gate($this->cm, $userid);
    }

    /**
     * Return the Aufgabenchat widget's full start state.
     *
     * Reads lock status, upload mode, daily usage, context-length default and
     * the existing conversation messages via the Lesevertrag. Read-only: does
     * not persist an elapsed auto-unlock.
     *
     * @return array The start state: identity, lock status, upload mode, daily
     *               limit, context-length default and the existing messages.
     */
    public function startzustand(): array {
        global $PAGE;

        $title = trim((string) $this->profile->get('title'));
        $hint = trim((string) $this->profile->get('opener'));

        $locked = $this->profile->is_locked();
        $lockeduntil = (int) $this->profile->get('lockeduntil');

        $dailyusage = message_limit::get_usage($this->userid);

        return [
            'title'         => $title !== '' ? $title : get_string('aufgabenbot_defaulttitle', 'local_ai_task_guide'),
            'iconurl'       => avatar_library::get_url(
                trim((string) $this->profile->get('icon')),
                $PAGE->get_renderer('core')
            )->out(false),
            'hint'          => $hint !== '' ? $hint : get_string('aufgabenbot_defaulthint', 'local_ai_task_guide'),
            'locked'        => $locked,
            'lockeduntil'   => $lockeduntil,
            'uploadmode'    => (string) $this->profile->get('uploadmode'),
            'dailyused'     => $dailyusage['used'],
            'dailylimit'    => $dailyusage['limit'],
            'contextlength' => conversation::DEFAULT_CONTEXT_LENGTH,
            'messages'      => lesevertrag::get_messages(
                (int) $this->cm->id,
                $this->userid,
                $this->userid,
                $this->context
            ),
        ];
    }

    /**
     * Describe the return structure of {@see startzustand()}.
     *
     * Lives here — next to the code that produces it — so the external
     * function is only a thin adapter.
     *
     * @return external_single_structure
     */
    public static function startzustand_returns(): external_single_structure {
        return new external_single_structure([
            'title'         => new external_value(PARAM_RAW, 'Display title of the Aufgabenbot'),
            'iconurl'       => new external_value(PARAM_RAW, 'URL of the resolved avatar image'),
            'hint'          => new external_value(PARAM_RAW, 'Opener/hint line shown to students'),
            'locked'        => new external_value(PARAM_BOOL, 'Whether the Plenumsphase currently locks the Aufgabenbot'),
            'lockeduntil'   => new external_value(PARAM_INT, 'Unix timestamp of the auto-unlock, or 0 for none'),
            'uploadmode'    => new external_value(PARAM_ALPHA, 'Upload mode: off, images or files'),
            'dailyused'     => new external_value(PARAM_INT, 'Number of student messages sent today'),
            'dailylimit'    => new external_value(PARAM_INT, 'Configured daily message limit'),
            'contextlength' => new external_value(PARAM_INT, 'Default number of prior messages sent as context'),
            // The reload projection extends the canonical message shape (issue #142)
            // with exactly the read-time derived orphaned note (issue #169); the live
            // send path returns the canonical structure unchanged.
            'messages'      => new external_multiple_structure(
                new external_single_structure(array_merge(
                    message::export_structure()->keys,
                    [
                        'orphanednote' => new external_value(
                            PARAM_RAW,
                            'Localized note for an orphaned student message (no bot reply followed), empty for none'
                        ),
                    ]
                )),
                'Existing conversation messages'
            ),
        ]);
    }

    /**
     * Send a student message and return the stored exchange (Issue #194, Spec #188).
     *
     * Applies the context-length rule — teachers holding `manageprofile` may
     * pass a custom contextlength, students always get the default — then
     * delegates to {@see aufgabenchat_antwort::execute()}.
     *
     * @param string $message        The student's message text (may be empty when attachment given).
     * @param string $attachment     Attachment data URI, or empty string for none.
     * @param string $attachmenttype Attachment type constant or empty string.
     * @param int    $contextlength  Requested context length (honoured for teachers only).
     * @return array{studentmessage: array, botmessage: array} Both exported messages.
     * @throws \moodle_exception On lock, empty input, message too long, invalid attachment, or AI failure.
     */
    public function nachricht_senden(
        string $message,
        string $attachment,
        string $attachmenttype,
        int $contextlength
    ): array {
        $contextlength = has_capability('local/ai_task_guide:manageprofile', $this->context)
            ? conversation::cap_context_length($contextlength)
            : conversation::DEFAULT_CONTEXT_LENGTH;

        ['studentmessage' => $studentmessage, 'botmessage' => $botmessage] = aufgabenchat_antwort::execute(
            $this->cm,
            $this->context,
            $this->profile,
            $this->userid,
            $message,
            $attachment,
            $attachmenttype,
            $contextlength
        );

        return [
            'studentmessage' => $studentmessage->export(),
            'botmessage'     => $botmessage->export($this->context),
        ];
    }

    /**
     * Describe the return structure of {@see nachricht_senden()}.
     *
     * @return external_single_structure
     */
    public static function nachricht_senden_returns(): external_single_structure {
        return new external_single_structure([
            'studentmessage' => message::export_structure(),
            'botmessage'     => message::export_structure(),
        ]);
    }

    // -------------------------------------------------------------------------
    // Static teacher operations — no Aufgabenbot gate, no user binding.
    // Webservices resolve cm+context, check their capability, then call here.
    // -------------------------------------------------------------------------

    /**
     * Report whether the Plenumsphase currently locks the Aufgabenbot (Issue #195, Spec #188).
     *
     * Short-circuits a missing or inactive Aufgabenprofil as "not locked" (issue #162,
     * spec #157 S13) — exactly the deliberate deviation from the full gate that
     * {@see \local_ai_task_guide\external\get_plenumsphase_status} needs.
     *
     * @param int $cmid The course module id.
     * @return array{locked: bool, lockeduntil: int}
     */
    public static function plenumsphase_status(int $cmid): array {
        $profile = aufgabenprofil::get_for_cmid($cmid);

        if ($profile === null || !$profile->is_active()) {
            return ['locked' => false, 'lockeduntil' => 0];
        }

        return [
            'locked'      => $profile->is_locked(),
            'lockeduntil' => (int) $profile->get('lockeduntil'),
        ];
    }

    /**
     * Describe the return structure of {@see plenumsphase_status()} (Issue #195).
     *
     * @return external_single_structure
     */
    public static function plenumsphase_status_returns(): external_single_structure {
        return new external_single_structure([
            'locked'      => new external_value(PARAM_BOOL, 'Whether the Plenumsphase currently locks the Aufgabenbot'),
            'lockeduntil' => new external_value(PARAM_INT, 'Unix timestamp of the auto-unlock, or 0 for none'),
        ]);
    }

    /**
     * Generate and return the Unterrichts-Zusammenfassung for external export (Issue #195, Spec #188).
     *
     * @param \cm_info $cm The course module info.
     * @param \context_module $context The validated module context.
     * @param string|null $override One-time Schwerpunkt override, or null for the profile default.
     * @return array External structure representation.
     * @throws \moodle_exception On no chats to summarize or AI failure.
     */
    public static function zusammenfassung(\cm_info $cm, \context_module $context, ?string $override): array {
        $stored = zusammenfassung_erzeugen::execute((int) $cm->id, $cm->name, $context, $override);
        return $stored->export();
    }

    /**
     * Generate and return the Bildverständnis-Check for external export (Issue #195, Spec #188).
     *
     * @param \cm_info $cm The course module info.
     * @param \context_module $context The validated module context.
     * @param int $userid The teacher triggering the check.
     * @return array External structure representation.
     * @throws \moodle_exception On AI failure.
     */
    public static function bildcheck(\cm_info $cm, \context_module $context, int $userid): array {
        $check = image_check::generate_for_cmid($cm, $context, $userid);
        return $check->export($context);
    }

    /**
     * Generate and return an AI improvement suggestion for the Aufgabenprompt (Issue #195, Spec #188).
     *
     * @param \cm_info $cm The course module info.
     * @param int $contextid The Moodle context id of the activity.
     * @param string $currentprompt The current Aufgabenprompt to improve.
     * @return array{originalprompt: string, improvedprompt: string}
     * @throws \moodle_exception On AI failure.
     */
    public static function prompt_verbesserung(\cm_info $cm, int $contextid, string $currentprompt): array {
        $activitycontext = activity_context_extractor::extract($cm);
        $prompt = prompt_builder::build_improvement_prompt($activitycontext, $currentprompt);
        $aitext = \core\di::get(ki_anfrage::class)->einzelantwort($prompt, $contextid, 'improve_prompt_error_generic');

        return [
            'originalprompt' => $currentprompt,
            'improvedprompt' => prompt_builder::sanitize_improvement_response($aitext),
        ];
    }

    /**
     * Describe the return structure of {@see prompt_verbesserung()} (Issue #195).
     *
     * @return external_single_structure
     */
    public static function prompt_verbesserung_returns(): external_single_structure {
        return new external_single_structure([
            'originalprompt' => new external_value(PARAM_RAW, 'The current Aufgabenprompt of the profile'),
            'improvedprompt' => new external_value(PARAM_RAW, 'The sanitized AI improvement suggestion'),
        ]);
    }
}
