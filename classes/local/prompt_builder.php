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

/**
 * prompt_builder: assembles the Aufgabenbot system prompt from profile and Aktivitaetskontext.
 *
 * Deliberately a small, deep, pure module (PRD Testing Decisions: "prefer deep,
 * testable modules such as [...] AI-Manager adapter") so the prompt assembly can
 * be unit-tested without an AI-Manager round trip.
 *
 * Issue #3 scope was text-only (Aufgabenprompt + activity title).
 * Issue #4 ("Aktivitaetskontext-Extraktion") extends this with the extracted activity
 * description and, where present, embedded images — folded into the
 * `local_ai_manager` request "analog zum im Spike (#1) bewiesenen multimodalen
 * Payload-Format" (Issue #4).
 *
 * Two request shapes are produced, mirroring two mutually-exclusive purpose option
 * sets the connector understands (see Issue #4 comment "Erkenntnisse aus Spike #1"
 * and `\aitool_chatgpt\connector::get_prompt_data()`):
 *
 * - {@see build_conversation_context()}: a `{sender, message}` history list for the
 *   `chat` purpose's `conversationcontext` option — text-only, used whenever the
 *   activity has no readable embedded images.
 * - {@see build_image_aware_prompt()}: a single combined text prompt for the `itt`
 *   purpose, which only accepts one `prompttext` plus one `image` data URI and does
 *   *not* understand `conversationcontext` — used whenever the activity has at least
 *   one readable embedded image, so the bot can "see" it (Issue #4 acceptance
 *   criterion: "Bot beantwortet eine Testfrage zu einem eingebetteten Aufgabenbild
 *   korrekt"). The conversation history is serialized as plain text turns instead.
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
     * message (see block_ai_chat\manager::request_ai), or — when the activity
     * has readable images — as the leading section of the combined `itt` prompt
     * text built by {@see build_image_aware_prompt()}.
     *
     * @param aufgabenprofil $profile The active Aufgabenprofil providing the Aufgabenprompt.
     * @param activity_context $activitycontext The extracted Aktivitaetskontext (title + description).
     * @return string The assembled system prompt text.
     */
    public static function build_system_prompt(aufgabenprofil $profile, activity_context $activitycontext): string {
        $parts = [
            get_string('aufgabenbot_systemprompt_intro', 'local_ai_task_guide'),
            get_string('aufgabenbot_systemprompt_title', 'local_ai_task_guide', $activitycontext->title),
            self::build_description_section($activitycontext),
            (string) $profile->get('prompt'),
        ];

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
     * Only used when the activity has no readable embedded images — the `chat`
     * purpose's connector payload is text-only (see class docblock); activities
     * with images are routed through {@see build_image_aware_prompt()} instead.
     *
     * @param aufgabenprofil $profile The active Aufgabenprofil.
     * @param activity_context $activitycontext The extracted Aktivitaetskontext (title + description).
     * @param array $history Prior messages as [['sender' => ..., 'message' => ...], ...], oldest first.
     * @return array The conversationcontext array ready to be passed as a request option.
     */
    public static function build_conversation_context(
        aufgabenprofil $profile,
        activity_context $activitycontext,
        array $history
    ): array {
        $systemprompt = self::build_system_prompt($profile, $activitycontext);

        $context = [];
        if (trim($systemprompt) !== '') {
            $context[] = ['sender' => 'system', 'message' => $systemprompt];
        }

        $history = array_map(
            fn(array $entry) => [
                'sender' => self::format_conversation_context_sender((string) $entry['sender']),
                'message' => $entry['message'],
            ],
            $history
        );

        return array_merge($context, $history);
    }

    /**
     * Build a single combined text prompt for the `itt` purpose's `prompttext` argument.
     *
     * The `itt` purpose only accepts one `prompttext` plus one `image` option (see
     * `aipurpose_itt\purpose::get_additional_purpose_options()`); it does not understand
     * `conversationcontext`. To still let the bot answer "im Kontext" of the ongoing
     * conversation (Issue #3 acceptance: textbasierter Chat with history) while looking
     * at an embedded image, the system prompt, prior turns and the current student
     * message are serialized into one text block — the connector then wraps it together
     * with the (single) image into one OpenAI-style multimodal user message, exactly the
     * shape proven by the spike (#1, `\local_ai_task_guide\fixtures\multimodal_spike_image::render_data_uri()` +
     * `options['image']`).
     *
     * @param aufgabenprofil $profile The active Aufgabenprofil.
     * @param activity_context $activitycontext The extracted Aktivitaetskontext (title + description).
     * @param array $history Prior messages as [['sender' => ..., 'message' => ...], ...], oldest first.
     * @param string $currentmessage The student's current message, appended as the final turn.
     * @return string The combined prompt text to send as `itt`'s prompttext, alongside one image.
     */
    public static function build_image_aware_prompt(
        aufgabenprofil $profile,
        activity_context $activitycontext,
        array $history,
        string $currentmessage
    ): string {
        $turns = array_map(
            fn(array $entry) => self::format_turn($entry['sender'], $entry['message']),
            $history
        );
        $turns[] = self::format_turn('user', $currentmessage);

        $parts = array_merge([self::build_system_prompt($profile, $activitycontext)], $turns);
        $parts = array_filter($parts, fn($part) => trim($part) !== '');

        return implode("\n\n", $parts);
    }

    /**
     * Render a single conversation turn as a labelled text line for the combined `itt` prompt.
     *
     * @param string $sender The turn's sender, as stored/served ('user'/'student', 'assistant'/'bot', 'system').
     * @param string $message The turn's message text.
     * @return string The labelled turn, e.g. "Schueler:in: Wie geht das?".
     */
    private static function format_turn(string $sender, string $message): string {
        $label = match ($sender) {
            'assistant', 'bot' => get_string('aufgabenbot_turnlabel_bot', 'local_ai_task_guide'),
            'system' => get_string('aufgabenbot_turnlabel_system', 'local_ai_task_guide'),
            default => get_string('aufgabenbot_turnlabel_student', 'local_ai_task_guide'),
        };

        return $label . ': ' . $message;
    }

    /**
     * Convert local/OpenAI-style sender names to local_ai_manager's chat connector format.
     *
     * @param string $sender The stored or intermediate sender name.
     * @return string The sender value accepted by local_ai_manager's conversationcontext.
     */
    private static function format_conversation_context_sender(string $sender): string {
        return match ($sender) {
            'assistant', 'bot' => 'ai',
            'system' => 'system',
            default => 'user',
        };
    }

    /**
     * Build the single-shot prompt asking the AI to improve the given Aufgabenprompt.
     *
     * Issue #19 UAT found the previous version produced unusable suggestions: it never told
     * the AI that the result is the system prompt of an "Aufgabenbot" chatbot for this Moodle
     * activity, nor which sections a good Aufgabenprompt needs. Mirrors the structure of the
     * "Prompt-Check" system prompt from the legacy moo-gpt reference
     * (`routes/prompt-assist.js::buildPromptCheckSystem`).
     *
     * @param activity_context $activitycontext The extracted Aktivitaetskontext (title + description + images).
     * @param string $prompt The current Aufgabenprompt to improve.
     * @return string The assembled prompt text to send to the AI.
     */
    public static function build_improvement_prompt(activity_context $activitycontext, string $prompt): string {
        $sections = 'Rolle | Ziel | Antwortstil | Didaktisches Verhalten | Verbote | '
            . 'Beispiele (Schüler: … / Gut: … / Schlecht: …)';

        $parts = [];
        $parts[] = 'Du bist Experte für System-Prompts für KI-Lernassistenten ("Aufgabenbots") im Schulkontext.';
        $parts[] = 'Der folgende Aufgabenprompt einer Lehrkraft ist Teil des System-Prompts für den Aufgabenbot'
            . ' der unten beschriebenen Moodle-Aktivität. Erstelle daraus einen vollständigen, expliziten,'
            . ' strukturierten Aufgabenprompt für diesen Aufgabenbot.';
        $parts[] = '';
        $parts[] = 'Wichtige Prinzipien:';
        $parts[] = '- Übernimm alle konkreten Anforderungen der Lehrkraft möglichst wörtlich.';
        $parts[] = '- Der Prompt darf lang und explizit sein – kurze Prompts führen zu schlechten Bot-Antworten.';
        $parts[] = '- Genau eine Rückfrage oder ein Hinweis pro Bot-Antwort.';

        if (!empty($activitycontext->readable_images())) {
            $parts[] = '- Die Aufgabe enthält ein Bild: Der Aufgabenbot soll sich auf sichtbare Inhalte des Bildes'
                . ' beziehen und sie wörtlich zitieren, keine Vermutungen anstellen.';
        }

        $parts[] = '';
        $parts[] = 'Der Prompt MUSS diese Abschnitte enthalten: ' . $sections;
        $parts[] = '';
        $parts[] = 'Aktivitätskontext:';
        $parts[] = 'Titel: ' . $activitycontext->title;
        $parts[] = 'Beschreibung: ' . $activitycontext->description;
        $parts[] = '';
        $parts[] = 'Aktueller Aufgabenprompt der Lehrkraft:';
        $parts[] = $prompt;
        $parts[] = '';
        $parts[] = 'Gib AUSSCHLIESSLICH den verbesserten Aufgabenprompt als Fließtext zurück – ohne Erklärung,'
            . ' ohne Einleitung, ohne Anführungszeichen, ohne Markdown und ohne HTML-Tags.';

        return implode("\n", $parts);
    }

    /**
     * Strip any markup from the AI's improvement suggestion so the comparison view shows
     * plain text and an accepted suggestion is stored as a plain-text Aufgabenprompt.
     *
     * The AI sometimes wraps its answer in HTML/Markdown despite being told not to (issue #19
     * UAT: raw <p> tags were visible in the comparison view); local_ai_manager additionally
     * formats the response content as HTML ({@see \local_ai_manager\base_purpose::format_output()}).
     *
     * @param string $rawcontent The raw AI response content of the improvement generation.
     * @return string The plain-text improvement suggestion.
     */
    public static function sanitize_improvement_response(string $rawcontent): string {
        return trim(html_entity_decode(strip_tags($rawcontent), ENT_QUOTES));
    }

    /**
     * Render the extracted activity description as a labelled section, or '' if there is none
     * (Issue #4 fixture "fehlende Instruktion" — handled explicitly, the section is simply omitted).
     *
     * @param activity_context $activitycontext The extracted Aktivitaetskontext.
     * @return string The labelled description section, or '' when the description is empty.
     */
    private static function build_description_section(activity_context $activitycontext): string {
        if (trim($activitycontext->description) === '') {
            return '';
        }

        return get_string('aufgabenbot_systemprompt_description', 'local_ai_task_guide', $activitycontext->description);
    }
}
