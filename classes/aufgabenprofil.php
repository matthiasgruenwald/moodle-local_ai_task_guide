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
 * Aufgabenprofil persistent: per-activity configuration of the Aufgabenbot.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

use context_module;
use core\persistent;
use core_external\external_single_structure;
use core_external\external_value;
use lang_string;

/**
 * Aufgabenprofil: the configuration of the Aufgabenbot for one Moodle activity (cmid).
 *
 * Eigenstaendiges Profil pro Aktivitaet — kein Vererbungsmodell wie moo-gpts
 * "Widget-Konfiguration" (System -> Lehrer -> Aktivitaet). State machine has exactly
 * two states: draft (may be incomplete) and active (requires a non-empty Aufgabenprompt).
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aufgabenprofil extends persistent {
    /** Table name for the persistent. */
    const TABLE = 'local_ai_task_guide_profile';

    /** Profilstatus: incomplete configuration allowed, Aufgabenbot hidden from students. */
    const STATUS_DRAFT = 'draft';

    /** Profilstatus: Aufgabenbot visible to students, requires a non-empty Aufgabenprompt. */
    const STATUS_ACTIVE = 'active';

    /** Upload-Modus: students may not attach anything. */
    const UPLOADMODE_OFF = 'off';

    /** Upload-Modus: students may attach images. */
    const UPLOADMODE_IMAGES = 'images';

    /** Upload-Modus: students may attach images and single-page PDFs (rendered to image client-side). */
    const UPLOADMODE_FILES = 'files';

    /**
     * Return the list of valid Profilstatus values.
     *
     * @return string[]
     */
    public static function get_status_options(): array {
        return [self::STATUS_DRAFT, self::STATUS_ACTIVE];
    }

    /**
     * Return the list of valid Upload-Modus values.
     *
     * @return string[]
     */
    public static function get_uploadmode_options(): array {
        return [self::UPLOADMODE_OFF, self::UPLOADMODE_IMAGES, self::UPLOADMODE_FILES];
    }

    /**
     * Return the definition of the properties of this model.
     *
     * @return array
     */
    protected static function define_properties() {
        return [
            'cmid' => [
                'type' => PARAM_INT,
            ],
            'status' => [
                'type' => PARAM_ALPHA,
                'default' => self::STATUS_DRAFT,
            ],
            'prompt' => [
                'type' => PARAM_RAW,
                'default' => '',
                'null' => NULL_ALLOWED,
            ],
            'title' => [
                'type' => PARAM_TEXT,
                'default' => '',
                'null' => NULL_ALLOWED,
            ],
            'icon' => [
                'type' => PARAM_ALPHANUMEXT,
                'default' => '',
                'null' => NULL_ALLOWED,
            ],
            'opener' => [
                'type' => PARAM_RAW,
                'default' => '',
                'null' => NULL_ALLOWED,
            ],
            'summaryfocus' => [
                'type' => PARAM_RAW,
                'default' => '',
                'null' => NULL_ALLOWED,
            ],
            'uploadmode' => [
                'type' => PARAM_ALPHA,
                'default' => self::UPLOADMODE_OFF,
            ],
            'locked' => [
                'type' => PARAM_BOOL,
                'default' => false,
            ],
            'lockeduntil' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
        ];
    }

    /**
     * Validate the Profilstatus.
     *
     * Activation requires a non-empty Aufgabenprompt — a draft profile may be
     * incomplete (PRD story 16/17, GLOSSARY.md "Profilstatus").
     *
     * @param string $value The status value to validate.
     * @return bool|lang_string True if valid, a lang_string describing the problem otherwise.
     */
    protected function validate_status($value) {
        if (!in_array($value, self::get_status_options(), true)) {
            return new lang_string('error_invalidstatus', 'local_ai_task_guide');
        }

        if ($value === self::STATUS_ACTIVE && trim((string) $this->raw_get('prompt')) === '') {
            return new lang_string('error_activatewithoutprompt', 'local_ai_task_guide');
        }

        return true;
    }

    /**
     * Validate the Upload-Modus.
     *
     * @param string $value The upload mode value to validate.
     * @return bool|lang_string True if valid, a lang_string describing the problem otherwise.
     */
    protected function validate_uploadmode($value) {
        if (!in_array($value, self::get_uploadmode_options(), true)) {
            return new lang_string('error_invaliduploadmode', 'local_ai_task_guide');
        }

        return true;
    }

    /**
     * Validate the course module id.
     *
     * Each Aufgabenprofil belongs to exactly one course module — eigenstaendiges
     * Profil pro Aktivitaet, enforced additionally by a unique key in install.xml.
     *
     * @param int $value The course module id.
     * @return bool|lang_string True if valid, a lang_string describing the problem otherwise.
     */
    protected function validate_cmid($value) {
        if ((int) $value <= 0) {
            return new lang_string('error_invalidcmid', 'local_ai_task_guide');
        }

        return true;
    }

    /**
     * Whether this Aufgabenprofil is currently active (Aufgabenbot visible to students).
     *
     * @return bool
     */
    public function is_active(): bool {
        return $this->get('status') === self::STATUS_ACTIVE;
    }

    /**
     * Whether this Aufgabenprofil currently has a non-empty Aufgabenprompt and
     * could therefore be activated.
     *
     * Used to disable the "Aktivieren" button up front (issue #28) instead of
     * letting the user hit the {@see error_activatewithoutprompt} error after
     * submitting.
     *
     * @return bool
     */
    public function can_activate(): bool {
        return trim((string) $this->get('prompt')) !== '';
    }

    /**
     * Activate this Aufgabenprofil, making the Aufgabenbot visible to students.
     *
     * Blocked when the Aufgabenprompt is empty (PRD story 17, acceptance criterion
     * "Aktivierung ohne Aufgabenprompt wird blockiert"). Persists the new status.
     *
     * @return $this
     * @throws \moodle_exception When the Aufgabenprompt is empty.
     */
    public function activate(): self {
        if (trim((string) $this->get('prompt')) === '') {
            throw new \moodle_exception('error_activatewithoutprompt', 'local_ai_task_guide');
        }

        $this->set('status', self::STATUS_ACTIVE);
        $this->save();

        return $this;
    }

    /**
     * Deactivate this Aufgabenprofil, returning it to draft.
     *
     * Hides/stops the Aufgabenbot for students but keeps all profile data, chats
     * and summaries intact (PRD story 18, GLOSSARY.md "Profilstatus": "loescht aber
     * keine Chats, Zusammenfassungen oder Profildaten").
     *
     * @return $this
     */
    public function deactivate(): self {
        $this->set('status', self::STATUS_DRAFT);
        $this->save();

        return $this;
    }

    /**
     * Maximum auto-unlock duration in minutes (mirrors moo-gpt's LockManager bound).
     */
    const MAX_AUTOUNLOCK_MINUTES = 120;

    /**
     * Lock the Aufgabenbot for students (Plenumsphase), optionally with an auto-unlock timer.
     *
     * 1:1 aus moo-gpt uebernommen (lock-manager.js): Sperrt sofort und merkt sich
     * optional einen Ablaufzeitpunkt, gegen den is_locked() als pures Lese-Praedikat
     * prueft und sweep_expired_lock() in den Schreibpfaden persistiert — kein
     * Hintergrundprozess noetig (PRD: "kein Verlangsamen, sondern 1:1-Uebernahme
     * bestehenden Verhaltens"). Re-locking (z. B. um die Dauer zu verlaengern)
     * ersetzt einen vorherigen Ablaufzeitpunkt komplett.
     *
     * @param int $autounlockminutes Minutes until auto-unlock, or 0 for an unbounded lock.
     * @return $this
     */
    public function lock(int $autounlockminutes = 0): self {
        $minutes = min(self::MAX_AUTOUNLOCK_MINUTES, max(0, $autounlockminutes));
        $now = \core\di::get(\core\clock::class)->time();

        $this->set('locked', true);
        $this->set('lockeduntil', $minutes > 0 ? $now + $minutes * MINSECS : 0);
        $this->save();

        return $this;
    }

    /**
     * Unlock the Aufgabenbot for students, ending the Plenumsphase early or on schedule.
     *
     * Always available manually, "jederzeit auch manuell vorzeitig entsperrbar"
     * (issue #7 acceptance criteria) — independent of any configured auto-unlock.
     *
     * @return $this
     */
    public function unlock(): self {
        $this->set('locked', false);
        $this->set('lockeduntil', 0);
        $this->save();

        return $this;
    }

    /**
     * Whether the Plenumsphase is currently active for this Aufgabenprofil.
     *
     * Pure read predicate (issue #140): evaluates the configured auto-unlock
     * against the current time WITHOUT persisting anything, so every read path
     * (start state, status poll, render paths) is side-effect free and reports
     * the identical effective state. Persisting an elapsed auto-unlock is the
     * explicit {@see sweep_expired_lock()} operation, called from the write
     * paths. "Auto-Entsperrung greift zuverlaessig nach Ablauf der
     * konfigurierten Zeit" (issue #7 acceptance criteria). The comparison
     * reads the injected Moodle clock ({@see \core\clock}), so the expiry is
     * deterministic in tests (issue #147).
     *
     * @return bool True if students are currently locked out of the Aufgabenbot.
     */
    public function is_locked(): bool {
        if (!(bool) $this->get('locked')) {
            return false;
        }

        $lockeduntil = (int) $this->get('lockeduntil');
        $now = \core\di::get(\core\clock::class)->time();

        return !($lockeduntil > 0 && $now >= $lockeduntil);
    }

    /**
     * Persist the auto-unlock once its configured expiry has elapsed.
     *
     * Explicit clean-up operation (issue #140): is_locked() is a pure read, so
     * an elapsed auto-unlock lingers in the DB until a write path calls this.
     * Called from the existing write paths — {@see \local_ai_task_guide\external\send_message}
     * and the `plenumsphase.php` lock/unlock controller — so the Datenbestand
     * stays consistent without a scheduled task. A no-op while a lock is still
     * effective (unbounded or before its expiry) or nothing is locked.
     *
     * @return $this
     */
    public function sweep_expired_lock(): self {
        if ((bool) $this->get('locked') && !$this->is_locked()) {
            $this->unlock();
        }

        return $this;
    }

    /**
     * Find the Aufgabenprofil for a given course module, if one exists.
     *
     * @param int $cmid The course module id.
     * @return self|null The Aufgabenprofil, or null if none exists yet.
     */
    public static function get_for_cmid(int $cmid): ?self {
        $profile = self::get_record(['cmid' => $cmid]);

        return $profile === false ? null : $profile;
    }

    /**
     * Report whether the Plenumsphase currently locks the Aufgabenbot (Issue #200, Spec #188).
     *
     * Short-circuits a missing or inactive Aufgabenprofil as "not locked" (issue #162,
     * spec #157 S13) — exactly the deliberate deviation from the full gate that
     * {@see \local_ai_task_guide\external\get_plenumsphase_status} needs. Takes the
     * already-resolved module context instead of re-resolving the course module id.
     *
     * @param context_module $context The validated module context of the activity.
     * @return array{locked: bool, lockeduntil: int}
     */
    public static function plenumsphase_status(context_module $context): array {
        $profile = self::get_for_cmid((int) $context->instanceid);

        if ($profile === null || !$profile->is_active()) {
            return ['locked' => false, 'lockeduntil' => 0];
        }

        return [
            'locked'      => $profile->is_locked(),
            'lockeduntil' => (int) $profile->get('lockeduntil'),
        ];
    }

    /**
     * Describe the return structure of {@see plenumsphase_status()} (Issue #195, Issue #200).
     *
     * @return external_single_structure
     */
    public static function plenumsphase_status_returns(): external_single_structure {
        return new external_single_structure([
            'locked'      => new external_value(PARAM_BOOL, 'Whether the Plenumsphase currently locks the Aufgabenbot'),
            'lockeduntil' => new external_value(PARAM_INT, 'Unix timestamp of the auto-unlock, or 0 for none'),
        ]);
    }
}
