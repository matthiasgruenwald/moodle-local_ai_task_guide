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
 * Value object: a single embedded activity image, either readable or not.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

/**
 * activity_context_image: an embedded image, resolved to a usable data URI or marked
 * as unreadable with an explicit, documented reason (PRD/Issue #4 acceptance criterion:
 * "nicht-extrahierbare Inhalte gelten als (teilweise) nicht unterstuetzt — explizit
 * dokumentiert, nicht stillschweigend ignoriert").
 *
 * Deliberately immutable and constructed only via the two named factories below, so
 * callers cannot accidentally combine a data URI with an error reason.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_context_image {
    /**
     * Create an activity context image value.
     *
     * @param string|null $datauri A `data:<mimetype>;base64,...` URI, or null if unreadable.
     * @param string|null $errorlangstring A lang string key (component local_ai_task_guide) describing why
     *                                     the image could not be read, or null if it is readable.
     */
    private function __construct(
        /** @var string|null The image data URI. */
        public readonly ?string $datauri,
        /** @var string|null The language string key for an unreadable image. */
        public readonly ?string $errorlangstring,
    ) {
    }

    /**
     * Build a readable image, ready to be sent as the `image` option of the `itt` purpose
     * (data URI format proven by the multimodal spike, see
     * {@see \local_ai_task_guide\fixtures\multimodal_spike_image::render_data_uri()}).
     *
     * @param string $datauri A `data:<mimetype>;base64,...` URI.
     * @return self
     */
    public static function readable(string $datauri): self {
        return new self($datauri, null);
    }

    /**
     * Build an unreadable image, carrying an explicit reason instead of being silently dropped.
     *
     * @param string $errorlangstring A lang string key (component local_ai_task_guide).
     * @return self
     */
    public static function unreadable(string $errorlangstring): self {
        return new self(null, $errorlangstring);
    }

    /**
     * Whether this image could be resolved to a usable data URI.
     *
     * @return bool
     */
    public function is_readable(): bool {
        return $this->datauri !== null;
    }
}
