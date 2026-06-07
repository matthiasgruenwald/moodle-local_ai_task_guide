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

use core\persistent;
use lang_string;

defined('MOODLE_INTERNAL') || die();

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
            'uploadmode' => [
                'type' => PARAM_ALPHA,
                'default' => self::UPLOADMODE_OFF,
            ],
            'mathmode' => [
                'type' => PARAM_BOOL,
                'default' => false,
            ],
        ];
    }

    /**
     * Validate the Profilstatus.
     *
     * Activation requires a non-empty Aufgabenprompt — a draft profile may be
     * incomplete (PRD story 16/17, CONTEXT.md "Profilstatus").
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
     * and summaries intact (PRD story 18, CONTEXT.md "Profilstatus": "loescht aber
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
     * Find the Aufgabenprofil for a given course module, if one exists.
     *
     * @param int $cmid The course module id.
     * @return self|null The Aufgabenprofil, or null if none exists yet.
     */
    public static function get_for_cmid(int $cmid): ?self {
        $profile = self::get_record(['cmid' => $cmid]);

        return $profile === false ? null : $profile;
    }
}
