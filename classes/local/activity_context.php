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
 * Value object: the extracted Aktivitaetskontext (title, description, embedded images).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

defined('MOODLE_INTERNAL') || die();

/**
 * activity_context: immutable result of {@see activity_context_extractor::extract()}.
 *
 * Deliberately a plain, pure value object (PRD Testing Decisions: "prefer deep,
 * testable modules") so {@see prompt_builder} and the chat endpoint can be tested
 * against fixed contexts without touching the Moodle DB/File API.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_context {

    /**
     * @param string $title The activity's display title.
     * @param string $description The extracted instruction/description as plain text (may be empty).
     * @param activity_context_image[] $images Embedded images, in encounter order, readable or not.
     */
    public function __construct(
        public readonly string $title,
        public readonly string $description,
        public readonly array $images,
    ) {
    }

    /**
     * Readable images only, in encounter order — the ones that can actually be sent to the AI Manager.
     *
     * @return activity_context_image[]
     */
    public function readable_images(): array {
        return array_values(array_filter($this->images, fn(activity_context_image $image) => $image->is_readable()));
    }

    /**
     * Whether at least one embedded image could be resolved to a usable data URI.
     *
     * @return bool
     */
    public function has_readable_images(): bool {
        return $this->readable_images() !== [];
    }
}
