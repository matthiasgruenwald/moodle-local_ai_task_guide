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

namespace local_ai_task_guide\fixtures;

use local_ai_task_guide\local\ki_anfrage;
use moodle_exception;

/**
 * Test double for {@see ki_anfrage}: no local_ai_manager stack, no database.
 *
 * Set via `\core\di::set(ki_anfrage::class, new ki_anfrage_fake([...]))` so a test
 * of any of the five callers can exercise a KI-berührende Fähigkeit without the
 * ~70-line connector_factory/config_manager/aitool_chatgpt mock stack (Spec #188).
 * Returns queued responses in order; optionally raises the caller's own
 * Fehlerkennzeichen as a `moodle_exception`, mirroring what a real AI failure does.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ki_anfrage_fake extends ki_anfrage {
    /** @var string[] Queued responses, returned in order. */
    private array $responses;

    /** @var bool Whether every call should raise instead of returning a response. */
    private bool $shouldfail;

    /**
     * Construct the fake.
     *
     * @param string[] $responses Responses to return in order, one per call.
     * @param bool $shouldfail When true, every operation throws instead of returning.
     */
    public function __construct(array $responses = [], bool $shouldfail = false) {
        $this->responses = $responses;
        $this->shouldfail = $shouldfail;
    }

    #[\Override]
    public function antwort_im_gespraech(
        string $message,
        array $conversationcontext,
        int $contextid,
        string $erroridentifier
    ): string {
        return $this->next($erroridentifier);
    }

    #[\Override]
    public function antwort_zu_bild(
        string $prompt,
        string $imagedatauri,
        int $contextid,
        string $erroridentifier
    ): string {
        return $this->next($erroridentifier);
    }

    #[\Override]
    public function einzelantwort(
        string $prompt,
        int $contextid,
        string $erroridentifier
    ): string {
        return $this->next($erroridentifier);
    }

    /**
     * Return the next queued response, or raise the caller's Fehlerkennzeichen.
     *
     * @param string $erroridentifier The caller's localized error string identifier for failure.
     * @return string The next queued response.
     * @throws moodle_exception When constructed with $shouldfail, identified by $erroridentifier.
     */
    private function next(string $erroridentifier): string {
        if ($this->shouldfail) {
            throw new moodle_exception($erroridentifier, 'local_ai_task_guide');
        }

        return array_shift($this->responses) ?? '';
    }
}
