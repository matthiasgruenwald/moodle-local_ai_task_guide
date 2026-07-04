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
 * Builds the prompt sent to the AI to generate the Unterrichts-Zusammenfassung.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\message;

/**
 * summary_builder: assembles the Unterrichts-Zusammenfassung generation prompt.
 *
 * Deliberately a small, deep, pure module (PRD Testing Decisions: "prefer deep,
 * testable modules such as ... Summary store and AI-Manager adapter"), mirroring
 * {@see prompt_builder}, so the assembly can be unit-tested without an AI round
 * trip. Mirrors moo-gpt's "Live-Unterrichts-Ueberblick" framing — "thematisch,
 * nicht woertlich" (CONTEXT.md) — but, unlike that feature, is generated
 * manually on demand (Issue #6: "kein Auto-Refresh").
 *
 * Student identities are deliberately anonymized as "Schueler:in N": the
 * `generatesummary` capability carries `RISK_PERSONAL`, and there is no
 * didactic need to expose real names to an external AI service for a
 * thematic-only overview.
 *
 * @copyright 2026 Matthias Grünwald
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class summary_builder {

    /**
     * Build the Zusammenfassung generation prompt from the activity title and grouped Schuelerchats.
     *
     * @param string $activitytitle The activity's display title.
     * @param \stdClass[] $groups Schuelerchat groups as returned by {@see schuelerchat_overview::for_cmid()}
     *                            (`{user, conversation, messages}`); only `messages` is used here —
     *                            the group order determines the anonymized student numbering.
     * @param string $summaryfocus Optional Zusammenfassungs-Schwerpunkt: a weighting hint added after
     *                              the fixed instruction, additive rather than a replacement for it
     *                              (Issue #62). Empty by default — produces the unchanged prompt.
     * @return string The combined prompt text, ready to send as a single-shot request.
     */
    public static function build_prompt(string $activitytitle, array $groups, string $summaryfocus = ''): string {
        $parts = [
            get_string('summary_prompt_instruction', 'local_ai_task_guide'),
            get_string('summary_prompt_activitytitle', 'local_ai_task_guide', $activitytitle),
        ];

        if (trim($summaryfocus) !== '') {
            $parts[] = get_string('summary_prompt_focus', 'local_ai_task_guide', $summaryfocus);
        }

        if (empty($groups)) {
            $parts[] = get_string('summary_prompt_nochats', 'local_ai_task_guide');
        } else {
            foreach (array_values($groups) as $index => $group) {
                $parts[] = self::build_student_section($index + 1, $group->messages);
            }
        }

        return implode("\n\n", $parts);
    }

    /**
     * Render one anonymized student's chat as a labelled section.
     *
     * @param int $studentnumber The 1-based anonymized student number ("Schueler:in N").
     * @param message[] $messages The student's conversation messages, oldest first.
     * @return string The labelled section.
     */
    private static function build_student_section(int $studentnumber, array $messages): string {
        $lines = array_map([self::class, 'format_message'], $messages);

        return get_string('summary_prompt_studentlabel', 'local_ai_task_guide', $studentnumber)
            . ":\n" . implode("\n", $lines);
    }

    /**
     * Render a single message as a labelled line, noting any attachment by kind.
     *
     * Attachment payloads (base64 data URIs) are deliberately never embedded —
     * they would bloat a text-only thematic summary prompt with irrelevant data.
     *
     * @param message $message The message to render.
     * @return string The labelled line, e.g. "Schueler:in: Hier mein Foto: [Anhang: Bild]".
     */
    private static function format_message(message $message): string {
        $label = $message->get('sender') === message::SENDER_BOT
            ? get_string('aufgabenbot_turnlabel_bot', 'local_ai_task_guide')
            : get_string('aufgabenbot_turnlabel_student', 'local_ai_task_guide');

        $line = $label . ': ' . $message->get('message');

        $attachmenttype = (string) $message->get('attachmenttype');
        if ($attachmenttype !== '') {
            $attachmentlabel = $attachmenttype === message::ATTACHMENTTYPE_PDF
                ? get_string('aufgabenbot_attachment_label_pdf', 'local_ai_task_guide')
                : get_string('aufgabenbot_attachment_label_image', 'local_ai_task_guide');
            $line .= ' [' . get_string('summary_prompt_attachment', 'local_ai_task_guide') . ': ' . $attachmentlabel . ']';
        }

        return $line;
    }
}
