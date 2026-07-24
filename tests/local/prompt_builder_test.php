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
 * Unit tests for the Aufgabenbot system prompt assembly.
 *
 * Covers acceptance criterion "Textnachricht an den Bot wird ueber
 * local_ai_manager mit dem Aufgabenprompt als Kontext beantwortet" from issue #3,
 * and — extending it for issue #4 ("Aktivitaetskontext-Extraktion") — that the
 * extracted description and embedded images are folded into the request "analog
 * zum im Spike (#1) bewiesenen multimodalen Payload-Format". Verifies the *shape*
 * of the request payload handed to local_ai_manager, without performing a real AI request.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\local;

use local_ai_task_guide\aufgabenprofil;


/**
 * Tests for {@see prompt_builder}.
 *
 * @covers \local_ai_task_guide\local\prompt_builder
 */
final class prompt_builder_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Build an active Aufgabenprofil persistent (in-memory, not persisted) for the given options.
     *
     * @param array $overrides Property overrides.
     * @return aufgabenprofil
     */
    private function profile(array $overrides = []): aufgabenprofil {
        return new aufgabenprofil(0, (object) array_merge([
            'cmid' => 1,
            'prompt' => 'Hilf den Schuelerinnen und Schuelern beim Bruchrechnen.',
            'mathmode' => false,
        ], $overrides));
    }

    /**
     * Build an activity_context value object directly (in-memory, no extraction).
     *
     * @param string $title The activity title.
     * @param string $description The extracted description (may be empty).
     * @param activity_context_image[] $images Embedded images.
     * @return activity_context
     */
    private function context(string $title, string $description = '', array $images = []): activity_context {
        return new activity_context($title, $description, $images);
    }

    /**
     * The system prompt must contain the Aufgabenprompt and the activity title — the bot
     * "knows the current task description" (PRD user story 2).
     */
    public function test_system_prompt_contains_aufgabenprompt_and_activity_title(): void {
        $profile = $this->profile(['prompt' => 'Erklaere nur, gib keine Loesungen vor.']);

        $systemprompt = prompt_builder::build_system_prompt($profile, $this->context('Bruchrechnen Übung 3'));

        $this->assertStringContainsString('Erklaere nur, gib keine Loesungen vor.', $systemprompt);
        $this->assertStringContainsString('Bruchrechnen Übung 3', $systemprompt);
    }

    /**
     * Math-Modus adds a LaTeX formatting instruction to the system prompt.
     */
    public function test_system_prompt_includes_mathmode_hint_when_enabled(): void {
        $withmath = prompt_builder::build_system_prompt($this->profile(['mathmode' => true]), $this->context('Aufgabe'));
        $withoutmath = prompt_builder::build_system_prompt($this->profile(['mathmode' => false]), $this->context('Aufgabe'));

        $this->assertStringContainsString('LaTeX', $withmath);
        $this->assertStringNotContainsString('LaTeX', $withoutmath);
    }

    /**
     * Issue #4: a non-empty extracted description is folded into the system prompt, so the
     * bot "knows" the activity's instruction, not just its title (acceptance criterion:
     * "Extraktionsergebnis (Text + Bilder) wird in den AI-Manager-Request eingebunden").
     */
    public function test_system_prompt_includes_extracted_description_when_present(): void {
        $context = $this->context('Aufgabe 1', 'Loese die Aufgaben auf Seite 12 und begruende deinen Loesungsweg.');

        $systemprompt = prompt_builder::build_system_prompt($this->profile(), $context);

        $this->assertStringContainsString('Loese die Aufgaben auf Seite 12 und begruende deinen Loesungsweg.', $systemprompt);
    }

    /**
     * Issue #4 fixture "fehlende Instruktion": an empty description must not leave a stray
     * empty section in the prompt — handled explicitly, not as a formatting artifact.
     */
    public function test_system_prompt_omits_description_section_when_description_is_empty(): void {
        $withdescription = prompt_builder::build_system_prompt($this->profile(), $this->context('Aufgabe', 'Eine Beschreibung.'));
        $withoutdescription = prompt_builder::build_system_prompt($this->profile(), $this->context('Aufgabe', ''));

        $this->assertStringContainsString('Eine Beschreibung.', $withdescription);
        $this->assertGreaterThan(strlen($withoutdescription), strlen($withdescription));
    }

    /**
     * The conversation context prepends the system prompt and normalizes bot turns
     * to local_ai_manager's 'ai' sender value. The ChatGPT connector rejects the
     * OpenAI-style 'assistant' sender in conversationcontext.
     */
    public function test_conversation_context_prepends_system_prompt(): void {
        $profile = $this->profile();
        $history = [
            ['sender' => 'user', 'message' => 'Wie geht das?'],
            ['sender' => 'assistant', 'message' => 'Schauen wir uns das gemeinsam an.'],
        ];

        $context = prompt_builder::build_conversation_context($profile, $this->context('Aufgabe 1'), $history);

        $this->assertCount(3, $context);
        $this->assertSame('system', $context[0]['sender']);
        $this->assertStringContainsString('Hilf den Schuelerinnen und Schuelern beim Bruchrechnen.', $context[0]['message']);
        $this->assertSame($history[0], $context[1]);
        $this->assertSame(['sender' => 'ai', 'message' => $history[1]['message']], $context[2]);
    }

    /**
     * The context-length setting keeps the newest messages and drops older ones.
     */
    public function test_context_length_keeps_only_latest_messages(): void {
        $history = [
            ['sender' => 'user', 'message' => 'alt'],
            ['sender' => 'assistant', 'message' => 'alte Antwort'],
            ['sender' => 'user', 'message' => 'neu'],
            ['sender' => 'assistant', 'message' => 'neue Antwort'],
        ];

        $this->assertSame(
            [$history[2], $history[3]],
            prompt_builder::limit_history($history, 2)
        );
        $this->assertSame($history, prompt_builder::limit_history($history, 8));
    }

    /**
     * An empty Aufgabenprompt and disabled Math-Modus still yield a usable system prompt
     * (intro + activity title), so the bot always knows which activity it belongs to.
     */
    public function test_conversation_context_still_includes_system_entry_with_minimal_profile(): void {
        $profile = $this->profile(['prompt' => 'x']);

        $context = prompt_builder::build_conversation_context($profile, $this->context('Aufgabe 1'), []);

        $this->assertNotEmpty($context);
        $this->assertSame('system', $context[0]['sender']);
        $this->assertStringContainsString('Aufgabe 1', $context[0]['message']);
    }

    /**
     * Issue #24 ("exception_badmessageformat bei 2. Chatnachricht"): the conversationcontext
     * array built for a non-empty history must be accepted by
     * `aitool_chatgpt\connector::get_prompt_data()` — its sender vocabulary ('user'/'ai'/'system')
     * is exactly what {@see prompt_builder::build_conversation_context()} produces. Reproduces
     * the request_text_reply() flow for a 2nd message whose history contains a student message
     * (which originally carried an image attachment — irrelevant here, conversationcontext only
     * forwards sender/message) and a bot reply.
     */
    public function test_conversation_context_is_accepted_by_chatgpt_connector_with_nonempty_history(): void {
        $profile = $this->profile();
        $history = [
            ['sender' => 'user', 'message' => 'Hier ist mein Bild. Was zeigt es?'],
            ['sender' => 'assistant', 'message' => 'Ich beschreibe es dir gleich.'],
        ];

        $conversationcontext = prompt_builder::build_conversation_context($profile, $this->context('Aufgabe 1'), $history);

        $instance = $this->getMockBuilder(\aitool_chatgpt\instance::class)
            ->disableOriginalConstructor()
            ->getMock();
        $instance->method('get_model')->willReturn('gpt-4o');
        $instance->method('azure_enabled')->willReturn(false);
        $instance->method('get_temperature')->willReturn(0.7);
        $connector = new \aitool_chatgpt\connector($instance);

        $requestoptions = new \local_ai_manager\request_options(
            new \aipurpose_chat\purpose(),
            \context_system::instance(),
            'local_ai_task_guide',
            ['conversationcontext' => $conversationcontext]
        );

        $promptdata = $connector->get_prompt_data('Und jetzt?', $requestoptions);

        $this->assertSame(
            ['system', 'user', 'assistant', 'user'],
            array_column($promptdata['messages'], 'role')
        );
    }

    /**
     * Issue #4: when the activity has readable images, the bot must be routed through the
     * `itt` purpose instead, whose connector understands neither `conversationcontext` nor
     * multiple messages (see Issue #4 comment "Erkenntnisse aus Spike #1": only `prompttext`
     * + a single `image`). The combined prompt therefore folds the system prompt and every
     * conversation turn — history and the current message — into one text block, in order.
     */
    public function test_image_aware_prompt_combines_system_prompt_history_and_current_message_in_order(): void {
        $profile = $this->profile(['prompt' => 'Hilf bei dieser Aufgabe.']);
        $context = $this->context('Aufgabe mit Bild', 'Schau dir die Skizze an.');
        $history = [
            ['sender' => 'user', 'message' => 'Was zeigt die Skizze?'],
            ['sender' => 'assistant', 'message' => 'Ich beschreibe sie dir gleich.'],
        ];

        $prompt = prompt_builder::build_image_aware_prompt($profile, $context, $history, 'Welche Beschriftung steht oben links?');

        $this->assertStringContainsString('Hilf bei dieser Aufgabe.', $prompt);
        $this->assertStringContainsString('Schau dir die Skizze an.', $prompt);

        $systemprompt = prompt_builder::build_system_prompt($profile, $context);
        $positionsystem = strpos($prompt, $systemprompt);
        $positionfirstturn = strpos($prompt, 'Was zeigt die Skizze?');
        $positionsecondturn = strpos($prompt, 'Ich beschreibe sie dir gleich.');
        $positioncurrent = strpos($prompt, 'Welche Beschriftung steht oben links?');

        $this->assertNotFalse($positionsystem);
        $this->assertNotFalse($positionfirstturn);
        $this->assertNotFalse($positionsecondturn);
        $this->assertNotFalse($positioncurrent);
        $this->assertTrue($positionsystem < $positionfirstturn);
        $this->assertTrue($positionfirstturn < $positionsecondturn);
        $this->assertTrue($positionsecondturn < $positioncurrent);
    }

    /**
     * Without any history, the combined prompt still contains system prompt and current message.
     */
    public function test_image_aware_prompt_works_without_history(): void {
        $profile = $this->profile();
        $context = $this->context('Aufgabe mit Bild');

        $prompt = prompt_builder::build_image_aware_prompt($profile, $context, [], 'Was siehst du auf dem Bild?');

        $this->assertStringContainsString('Was siehst du auf dem Bild?', $prompt);
    }

    /**
     * Issue #19 UAT: das Prompt-Werkzeug muss der KI klarmachen, dass der überarbeitete Text
     * der System-Prompt eines Aufgabenbot-Chatbots für genau diese Aktivität ist, und welche
     * Abschnitte er enthalten muss — der bisherige Prompt nannte weder Bot noch Struktur und
     * lieferte daher unbrauchbare Vorschläge.
     */
    public function test_improvement_prompt_describes_aufgabenbot_context_and_required_sections(): void {
        $context = $this->context('Bruchrechnen Übung 3', 'Loese die Aufgaben auf Seite 12.');

        $prompt = prompt_builder::build_improvement_prompt($context, 'Hilf bei Bruchrechnen.');

        $this->assertStringContainsString('Aufgabenbot', $prompt);
        $this->assertStringContainsString('Rolle', $prompt);
        $this->assertStringContainsString('Ziel', $prompt);
        $this->assertStringContainsString('Antwortstil', $prompt);
        $this->assertStringContainsString('Didaktisches Verhalten', $prompt);
        $this->assertStringContainsString('Verbote', $prompt);
        $this->assertStringContainsString('Beispiele', $prompt);
    }

    /**
     * The activity title, description and current prompt are all forwarded to the AI.
     */
    public function test_improvement_prompt_contains_context_and_current_prompt(): void {
        $context = $this->context('Bruchrechnen Übung 3', 'Loese die Aufgaben auf Seite 12.');

        $prompt = prompt_builder::build_improvement_prompt($context, 'Hilf bei Bruchrechnen.');

        $this->assertStringContainsString('Bruchrechnen Übung 3', $prompt);
        $this->assertStringContainsString('Loese die Aufgaben auf Seite 12.', $prompt);
        $this->assertStringContainsString('Hilf bei Bruchrechnen.', $prompt);
    }

    /**
     * The AI must not wrap the suggestion in HTML/Markdown — the teacher-facing comparison
     * view shows the result as plain text (issue #19 UAT: raw HTML tags were visible).
     */
    public function test_improvement_prompt_forbids_html_and_markdown_output(): void {
        $context = $this->context('Aufgabe');

        $prompt = prompt_builder::build_improvement_prompt($context, 'Hilf bei Bruchrechnen.');

        $this->assertStringContainsString('ohne Markdown', $prompt);
        $this->assertStringContainsString('HTML', $prompt);
    }

    /**
     * Issue #4: when the activity has a readable embedded image, the AI is told to make the
     * bot refer to the visible image content literally instead of guessing.
     */
    public function test_improvement_prompt_adds_image_hint_only_when_readable_images_present(): void {
        $withoutimage = prompt_builder::build_improvement_prompt($this->context('Aufgabe'), 'Prompt.');
        $withimage = prompt_builder::build_improvement_prompt(
            new activity_context('Aufgabe', '', [activity_context_image::readable('data:image/png;base64,abc')]),
            'Prompt.'
        );

        $this->assertStringContainsString('Bild', $withimage);
        $this->assertStringNotContainsString('Bild', $withoutimage);
    }
}
