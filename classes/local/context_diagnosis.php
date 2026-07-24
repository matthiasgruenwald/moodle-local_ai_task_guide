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
 * Value object: Kontextdiagnose (Grün/Gelb/Rot) für ein Aufgabenprofil.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

/**
 * context_diagnosis: immutable result of {@see context_diagnosis::build()}.
 *
 * Pure value object — no DB access. Receives an activity_context and the raw
 * prompt string from the Aufgabenprofil (or null if no profile exists yet),
 * plus a boolean indicating whether the underlying activity record was found.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class context_diagnosis {
    /** @var string All required context is present. */
    const LEVEL_GREEN  = 'green';

    /** @var string Context is incomplete but usable. */
    const LEVEL_YELLOW = 'yellow';

    /** @var string Context is not usable (activation will fail). */
    const LEVEL_RED    = 'red';

    /** Priority order for determining the worst level. */
    private const LEVEL_PRIORITY = [
        self::LEVEL_GREEN  => 0,
        self::LEVEL_YELLOW => 1,
        self::LEVEL_RED    => 2,
    ];

    /**
     * Create a diagnosis result.
     *
     * @param string $overalllevel The worst level across all findings (LEVEL_* constant).
     * @param array  $findings     Each entry: ['level' => string, 'langkey' => string].
     */
    private function __construct(
        /** @var string The worst diagnosis level. */
        private readonly string $overalllevel,
        /** @var array The diagnosis findings. */
        private readonly array $findings,
    ) {
    }

    /**
     * Build a diagnosis from the given context, prompt, and availability flag.
     *
     * Diagnose rules (Issue #9):
     * - activity unavailable (empty title when activityavailable=false) → RED  diagnosis_unavailable
     * - empty/null prompt                                               → RED  diagnosis_noprompt
     * - empty description                                               → YELLOW diagnosis_noinstruction
     * - ≥1 unreadable image                                             → YELLOW diagnosis_unreadableimage
     * - no images at all                                                → no finding (text-only is fine)
     * - title, opener and icon all empty                                → YELLOW diagnosis_noidentity
     *
     * @param activity_context $context          The extracted activity context.
     * @param string|null      $prompt           aufgabenprofil->get('prompt'), or null if no profile.
     * @param bool             $activityavailable Whether the DB record for the activity was found.
     * @param string|null      $title             aufgabenprofil->get('title'), or null if no profile.
     * @param string|null      $opener            aufgabenprofil->get('opener'), or null if no profile.
     * @param string|null      $icon              aufgabenprofil->get('icon'), or null if no profile.
     * @return self
     */
    public static function build(
        activity_context $context,
        ?string $prompt,
        bool $activityavailable,
        ?string $title,
        ?string $opener,
        ?string $icon,
    ): self {
        $findings = [];

        if (!$activityavailable) {
            $findings[] = ['level' => self::LEVEL_RED, 'langkey' => 'diagnosis_unavailable'];
        }

        if (trim($prompt ?? '') === '') {
            $findings[] = ['level' => self::LEVEL_RED, 'langkey' => 'diagnosis_noprompt'];
        }

        if (trim($context->description) === '') {
            $findings[] = ['level' => self::LEVEL_YELLOW, 'langkey' => 'diagnosis_noinstruction'];
        }

        $hasunreadable = false;
        foreach ($context->images as $image) {
            if (!$image->is_readable()) {
                $hasunreadable = true;
                break;
            }
        }
        if ($hasunreadable) {
            $findings[] = ['level' => self::LEVEL_YELLOW, 'langkey' => 'diagnosis_unreadableimage'];
        }

        if (trim($title ?? '') === '' && trim($opener ?? '') === '' && trim($icon ?? '') === '') {
            $findings[] = ['level' => self::LEVEL_YELLOW, 'langkey' => 'diagnosis_noidentity'];
        }

        $overalllevel = self::LEVEL_GREEN;
        foreach ($findings as $finding) {
            if (self::LEVEL_PRIORITY[$finding['level']] > self::LEVEL_PRIORITY[$overalllevel]) {
                $overalllevel = $finding['level'];
            }
        }

        return new self($overalllevel, $findings);
    }

    /**
     * The worst level across all findings.
     *
     * @return string One of the LEVEL_* constants.
     */
    public function overall_level(): string {
        return $this->overalllevel;
    }

    /**
     * All individual findings, each ['level' => string, 'langkey' => string].
     *
     * @return array
     */
    public function findings(): array {
        return $this->findings;
    }

    /**
     * Whether the overall level is green (no problems found).
     *
     * @return bool
     */
    public function is_green(): bool {
        return $this->overalllevel === self::LEVEL_GREEN;
    }
}
