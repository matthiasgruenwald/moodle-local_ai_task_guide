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
 * Builds the system prompt (Aufgabenbot context) sent alongside the chat purpose.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;

defined('MOODLE_INTERNAL') || die();

/**
 * prompt_builder: assembles the Aufgabenbot system prompt from profile and activity.
 *
 * Deliberately a small, deep, pure module (PRD Testing Decisions: "prefer deep,
 * testable modules such as [...] AI-Manager adapter") so the prompt assembly can
 * be unit-tested without an AI-Manager round trip. V1 scope per Issue #3 is
 * text-only: Aufgabenprompt + activity title + Math-Modus hint. Full
 * Aktivitaetskontext-Extraktion (Beschreibung, eingebettete Bilder) is later
 * Aufgabenbot work (#4/#5), not part of this slice's "anzeigen + textbasierter
 * Chat" scope.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class prompt_builder {

    /**
     * Build the system prompt for the Aufgabenbot conversation context.
     *
     * The result is meant to be sent as the leading 'system' entry of the
     * `conversationcontext` option for the `chat` purpose of local_ai_manager,
     * mirroring how block_ai_chat prepends its persona prompt as a system
     * message (see block_ai_chat\manager::request_ai).
     *
     * @param aufgabenprofil $profile The active Aufgabenprofil providing the Aufgabenprompt and Math-Modus.
     * @param string $activitytitle The display title of the activity (PRD: "knows the current task description").
     * @return string The assembled system prompt text.
     */
    public static function build_system_prompt(aufgabenprofil $profile, string $activitytitle): string {
        $parts = [
            get_string('aufgabenbot_systemprompt_intro', 'local_ai_task_guide'),
            get_string('aufgabenbot_systemprompt_title', 'local_ai_task_guide', $activitytitle),
            (string) $profile->get('prompt'),
        ];

        if ((bool) $profile->get('mathmode')) {
            $parts[] = get_string('aufgabenbot_systemprompt_mathmode', 'local_ai_task_guide');
        }

        $parts = array_filter($parts, fn($part) => trim($part) !== '');

        return implode("\n\n", $parts);
    }

    /**
     * Build the conversationcontext array for local_ai_manager's chat purpose.
     *
     * Format mirrors aipurpose_chat\purpose::get_additional_request_options():
     * a list of {sender, message} pairs, with the system prompt prepended as
     * the first entry — analogous to how block_ai_chat\manager::request_ai
     * prepends the active persona prompt as a 'system' sender entry.
     *
     * @param aufgabenprofil $profile The active Aufgabenprofil.
     * @param string $activitytitle The display title of the activity.
     * @param array $history Prior messages as [['sender' => ..., 'message' => ...], ...], oldest first.
     * @return array The conversationcontext array ready to be passed as a request option.
     */
    public static function build_conversation_context(aufgabenprofil $profile, string $activitytitle, array $history): array {
        $systemprompt = self::build_system_prompt($profile, $activitytitle);

        $context = [];
        if (trim($systemprompt) !== '') {
            $context[] = ['sender' => 'system', 'message' => $systemprompt];
        }

        return array_merge($context, $history);
    }
}
