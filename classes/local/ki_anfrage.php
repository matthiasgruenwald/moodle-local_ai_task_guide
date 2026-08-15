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
 * The single seam to the local_ai_manager AI subsystem (Issue #189, Spec #188).
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

/**
 * ki_anfrage: the only module that talks to local_ai_manager (Issue #189, Spec #188).
 *
 * Analogous to {@see \block_ai_chat\manager::request_ai()}, which is block_ai_chat's
 * single AI seam. Offers three operations in domain language — a reply in an ongoing
 * conversation, a reply about an image, a one-off reply without history — each
 * returning finished text, never a raw `prompt_response`. Purpose selection
 * (`chat` / `itt` / `singleprompt`), the options array, and success checking all live
 * behind this seam; the caller supplies the Fehlerkennzeichen (error string identifier)
 * so today's per-endpoint messages are preserved.
 *
 * Resolved through `\core\di::get(ki_anfrage::class)` rather than instantiated
 * directly, so a test can replace it with one line via `\core\di::set()` — see
 * {@see \local_ai_task_guide\fixtures\ki_anfrage_fake} for the test double.
 *
 * This is the Expand step (Spec #188): the seam exists alongside the direct
 * `local_ai_manager` calls that still remain in the five callers it will
 * eventually replace. No existing caller is switched over here.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ki_anfrage {
    /**
     * Reply within an ongoing conversation (`chat` purpose).
     *
     * The conversation-context array is built by {@see prompt_builder} — this seam
     * only translates it into the `chat` purpose's options format.
     *
     * @param string $message The student's message text.
     * @param array $conversationcontext Conversation history, already in
     *  {@see prompt_builder::build_conversation_context()}'s shape.
     * @param int $contextid The Moodle context id of the activity.
     * @param string $erroridentifier The caller's localized error string identifier for failure.
     * @return string The AI's finished reply text.
     * @throws \moodle_exception When the AI request fails, identified by $erroridentifier.
     */
    public function antwort_im_gespraech(
        string $message,
        array $conversationcontext,
        int $contextid,
        string $erroridentifier
    ): string {
        return $this->request('chat', $message, ['conversationcontext' => $conversationcontext], $contextid, $erroridentifier);
    }

    /**
     * Reply about a single image (`itt` purpose).
     *
     * @param string $prompt The prompt text (may already combine instruction and question).
     * @param string $imagedatauri The image as a `data:` URI.
     * @param int $contextid The Moodle context id of the activity.
     * @param string $erroridentifier The caller's localized error string identifier for failure.
     * @return string The AI's finished reply text.
     * @throws \moodle_exception When the AI request fails, identified by $erroridentifier.
     */
    public function antwort_zu_bild(
        string $prompt,
        string $imagedatauri,
        int $contextid,
        string $erroridentifier
    ): string {
        return $this->request('itt', $prompt, ['image' => $imagedatauri], $contextid, $erroridentifier);
    }

    /**
     * A single reply without conversation history (`singleprompt` purpose).
     *
     * @param string $prompt The prompt text.
     * @param int $contextid The Moodle context id of the activity.
     * @param string $erroridentifier The caller's localized error string identifier for failure.
     * @return string The AI's finished reply text.
     * @throws \moodle_exception When the AI request fails, identified by $erroridentifier.
     */
    public function einzelantwort(
        string $prompt,
        int $contextid,
        string $erroridentifier
    ): string {
        return $this->request('singleprompt', $prompt, [], $contextid, $erroridentifier);
    }

    /**
     * Send a request through local_ai_manager for the given purpose and options,
     * enforce success, and return the finished text.
     *
     * @param string $purpose The local_ai_manager purpose (`chat` / `itt` / `singleprompt`).
     * @param string $prompt The prompt text.
     * @param array $options Purpose-specific options (e.g. `conversationcontext`, `image`).
     * @param int $contextid The Moodle context id of the activity.
     * @param string $erroridentifier The caller's localized error string identifier for failure.
     * @return string The AI's finished reply text.
     * @throws \moodle_exception When the AI request fails, identified by $erroridentifier.
     */
    private function request(
        string $purpose,
        string $prompt,
        array $options,
        int $contextid,
        string $erroridentifier
    ): string {
        $aimanager = new \local_ai_manager\manager($purpose);
        $result = $aimanager->perform_request($prompt, 'local_ai_task_guide', $contextid, $options);
        if ($result->get_code() !== 200) {
            throw new \moodle_exception($erroridentifier, 'local_ai_task_guide', '', null, $result->get_errormessage());
        }

        return $result->get_content();
    }
}
