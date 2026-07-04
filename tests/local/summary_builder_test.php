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
 * Unit tests for the Unterrichts-Zusammenfassung prompt builder.
 *
 * Covers how the manual Zusammenfassung-generation request (issue #6, capability
 * `generatesummary`) is assembled from the grouped Schuelerchats — a small, deep,
 * pure module so prompt assembly is unit-testable without an AI round trip
 * (PRD Testing Decisions: "prefer deep, testable modules ... AI-Manager adapter"),
 * mirroring {@see \local_ai_task_guide\local\prompt_builder}.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\message;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for {@see summary_builder}.
 *
 * @covers \local_ai_task_guide\local\summary_builder
 */
final class summary_builder_test extends \advanced_testcase {

    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Build a fake Schuelerchat group as {@see schuelerchat_overview::for_cmid()} would return it,
     * without touching the database — keeps this a pure unit test of the builder.
     *
     * @param string $fullname A fake student full name (only used to assert it is NOT leaked).
     * @param array $messages List of [sender, text, attachmenttype] tuples.
     * @return \stdClass
     */
    private function fake_group(string $fullname, array $messages): \stdClass {
        $user = new \stdClass();
        $user->id = 0;
        $user->firstname = explode(' ', $fullname)[0];
        $user->lastname = explode(' ', $fullname)[1] ?? '';

        $messageobjects = array_map(function (array $entry) {
            [$sender, $text, $attachmenttype] = array_pad($entry, 3, '');

            return new message(0, (object) [
                'conversationid' => 1,
                'sender' => $sender,
                'message' => $text,
                'attachment' => $attachmenttype !== '' ? 'data:image/png;base64,iVBORw0KGgo=' : '',
                'attachmenttype' => $attachmenttype,
            ]);
        }, $messages);

        return (object) [
            'user' => $user,
            'conversation' => null,
            'messages' => $messageobjects,
        ];
    }

    /**
     * The prompt opens with the summary instruction and names the activity, so the
     * AI knows what to summarize and in which didactic framing (PRD: "thematisch,
     * nicht woertlich" — mirrors moo-gpt's Live-Unterrichts-Ueberblick framing).
     */
    public function test_prompt_includes_instruction_and_activity_title(): void {
        $prompt = summary_builder::build_prompt('Bruchrechnung: Übungsblatt 3', []);

        $this->assertStringContainsString(
            get_string('summary_prompt_instruction', 'local_ai_task_guide'),
            $prompt
        );
        $this->assertStringContainsString('Bruchrechnung: Übungsblatt 3', $prompt);
    }

    /**
     * Students are anonymized as "Schueler:in 1", "Schueler:in 2", ... — real names must
     * never be sent to an external AI service (capability risk RISK_PERSONAL); the prompt
     * must still let the AI distinguish between different students' chats thematically.
     */
    public function test_prompt_anonymizes_students_and_preserves_message_order(): void {
        $groups = [
            $this->fake_group('Alice Adler', [
                [message::SENDER_STUDENT, 'Wie kuerze ich einen Bruch?'],
                [message::SENDER_BOT, 'Teile Zaehler und Nenner durch denselben Faktor.'],
            ]),
            $this->fake_group('Bob Bauer', [
                [message::SENDER_STUDENT, 'Was ist der Hauptnenner?'],
            ]),
        ];

        $prompt = summary_builder::build_prompt('Bruchrechnung', $groups);

        $this->assertStringNotContainsString('Alice', $prompt);
        $this->assertStringNotContainsString('Adler', $prompt);
        $this->assertStringNotContainsString('Bob', $prompt);
        $this->assertStringNotContainsString('Bauer', $prompt);

        $this->assertStringContainsString(
            get_string('summary_prompt_studentlabel', 'local_ai_task_guide', 1),
            $prompt
        );
        $this->assertStringContainsString(
            get_string('summary_prompt_studentlabel', 'local_ai_task_guide', 2),
            $prompt
        );

        $studentoneposition = strpos($prompt, get_string('summary_prompt_studentlabel', 'local_ai_task_guide', 1));
        $questiononeposition = strpos($prompt, 'Wie kuerze ich einen Bruch?');
        $replyposition = strpos($prompt, 'Teile Zaehler und Nenner');
        $studenttwoposition = strpos($prompt, get_string('summary_prompt_studentlabel', 'local_ai_task_guide', 2));
        $questiontwoposition = strpos($prompt, 'Was ist der Hauptnenner?');

        $this->assertLessThan($questiononeposition, $studentoneposition);
        $this->assertLessThan($replyposition, $questiononeposition);
        $this->assertLessThan($studenttwoposition, $replyposition);
        $this->assertLessThan($questiontwoposition, $studenttwoposition);
    }

    /**
     * Attachments are noted by kind, never embedded as raw payload — the data URI
     * would bloat the prompt with base64 image data irrelevant to a thematic text
     * summary (Acceptance criterion scope: chats "inkl. aller Nachrichtentypen" must
     * be representable, not necessarily visually reproduced in the Zusammenfassung).
     */
    public function test_prompt_notes_attachments_without_embedding_payload(): void {
        $groups = [
            $this->fake_group('Alice Adler', [
                [message::SENDER_STUDENT, 'Hier mein Foto:', message::ATTACHMENTTYPE_IMAGE],
                [message::SENDER_STUDENT, 'Und die Aufgabe als PDF:', message::ATTACHMENTTYPE_PDF],
            ]),
        ];

        $prompt = summary_builder::build_prompt('Bruchrechnung', $groups);

        $this->assertStringNotContainsString('base64', $prompt);
        $this->assertStringContainsString(get_string('aufgabenbot_attachment_label_image', 'local_ai_task_guide'), $prompt);
        $this->assertStringContainsString(get_string('aufgabenbot_attachment_label_pdf', 'local_ai_task_guide'), $prompt);
    }

    /**
     * With no Schuelerchats at all, the builder still produces a coherent prompt
     * noting the absence — the external function is responsible for blocking the
     * AI call earlier to avoid wasted cost ({@see \local_ai_task_guide\external\generate_summary}).
     */
    public function test_prompt_notes_absence_of_chats_when_no_groups_given(): void {
        $prompt = summary_builder::build_prompt('Bruchrechnung', []);

        $this->assertStringContainsString(get_string('summary_prompt_nochats', 'local_ai_task_guide'), $prompt);
    }

    /**
     * An empty Zusammenfassungs-Schwerpunkt must not change the generated prompt at
     * all (byte-identical) — no regression for activities without a configured
     * Schwerpunkt (Issue #62 acceptance criterion).
     */
    public function test_empty_summaryfocus_produces_byte_identical_prompt(): void {
        $withoutparam = summary_builder::build_prompt('Bruchrechnung', []);
        $withemptyfocus = summary_builder::build_prompt('Bruchrechnung', [], '');

        $this->assertSame($withoutparam, $withemptyfocus);
    }

    /**
     * A non-empty Zusammenfassungs-Schwerpunkt adds a weighting block in addition
     * to, not instead of, the fixed summary instruction (Issue #62 acceptance
     * criterion — "ergaenzt die feste Instruktion, ersetzt sie nicht").
     */
    public function test_nonempty_summaryfocus_adds_block_without_replacing_instruction(): void {
        $prompt = summary_builder::build_prompt('Bruchrechnung', [], 'Schüleräußerungen stärker gewichten');

        $this->assertStringContainsString(
            get_string('summary_prompt_instruction', 'local_ai_task_guide'),
            $prompt
        );
        $this->assertStringContainsString(
            get_string('summary_prompt_focus', 'local_ai_task_guide', 'Schüleräußerungen stärker gewichten'),
            $prompt
        );
    }
}
