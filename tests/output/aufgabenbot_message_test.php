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
 * Tests for the local Aufgabenchat UI seam (issue #102).
 *
 * The chat surface uses one message projection — the template
 * local_ai_task_guide/aufgabenbot_message — for persisted (server-rendered
 * reload) and live (AMD-rendered) messages alike. Launcher, header and
 * Aufgabenprofil identity stay in the owning widget template; the projection
 * carries the GPL provenance for its block_ai_chat 3.3-informed source and the
 * plugin has no runtime import or call to block_ai_chat.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use context_module;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\local\anhangablage;
use local_ai_task_guide\message;

/**
 * Tests for the Aufgabenchat message projection and UI seam boundaries.
 *
 * @covers \local_ai_task_guide\output\aufgabenbot_widget
 */
final class aufgabenbot_message_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a student conversation with one student and one bot message for the given cmid.
     *
     * @param int $cmid The course module id.
     * @param int $userid The owning student user id.
     * @return conversation The created conversation.
     */
    private function create_conversation_with_messages(int $cmid, int $userid): conversation {
        $conversation = new conversation(0, (object) ['cmid' => $cmid, 'userid' => $userid]);
        $conversation->create();
        $studentmessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Wie loese ich 2x + 3 = 7?',
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);
        $studentmessage->create();
        anhangablage::store(
            'data:image/png;base64,iVBORw0KGgo=',
            context_module::instance($cmid),
            (int) $studentmessage->get('id')
        );
        (new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_BOT,
            'message' => '<p>Ziehe zuerst <strong>3</strong> ab.</p>',
        ]))->create();

        return $conversation;
    }

    /**
     * Collapse whitespace runs so two renderings of the same projection can be
     * compared regardless of Mustache partial indentation.
     *
     * @param string $html The rendered HTML.
     * @return string The whitespace-normalized HTML.
     */
    private function normalize_whitespace(string $html): string {
        return preg_replace('/\s+/', ' ', trim($html));
    }

    /**
     * Persisted messages in the reloaded widget and the message projection render
     * identically: one visual projection for reload and live display (issue #102).
     */
    public function test_persisted_messages_render_through_the_single_message_projection(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);
        $this->create_conversation_with_messages($cmid, (int) $student->id);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $widget = new aufgabenbot_widget($cmid, $profile);
        $renderer = $PAGE->get_renderer('core');
        $data = $widget->export_for_template($renderer);
        $widgethtml = $this->normalize_whitespace($renderer->render_from_template('local_ai_task_guide/aufgabenbot', $data));

        $this->assertCount(2, $data->messages);
        foreach ($data->messages as $message) {
            // The exact context shape the AMD live projection uses for arriving messages.
            $context = (array) $message + ['copytitle' => get_string('aufgabenbot_copy', 'local_ai_task_guide')];
            $projectionhtml = $this->normalize_whitespace(
                $renderer->render_from_template('local_ai_task_guide/aufgabenbot_message', (object) $context)
            );
            $this->assertStringContainsString($projectionhtml, $widgethtml);
        }
    }

    /**
     * The exported message data carries everything the live (AMD) projection needs,
     * so live messages and reloaded messages can share one template context shape.
     */
    public function test_exported_messages_carry_the_live_projection_context(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);
        $this->create_conversation_with_messages($cmid, (int) $student->id);

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $widget = new aufgabenbot_widget($cmid, $profile);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        foreach ($data->messages as $message) {
            foreach (['id', 'sender', 'message', 'attachment', 'hasattachment', 'isstudent', 'isbot'] as $property) {
                $this->assertTrue(isset($message->$property), "Missing projection property: {$property}");
            }
        }
        $this->assertTrue($data->messages[0]->isstudent);
        $this->assertTrue($data->messages[0]->hasattachment);
        $this->assertTrue($data->messages[1]->isbot);
    }

    /**
     * The message projection owns only a single message — launcher, header and
     * Aufgabenprofil identity remain with the owning widget template (issue #102).
     */
    public function test_message_projection_owns_only_the_chat_surface_message(): void {
        global $PAGE;

        $context = (object) [
            'id' => 1,
            'sender' => 'bot',
            'message' => '<p>Hallo</p>',
            'attachment' => '',
            'hasattachment' => false,
            'isstudent' => false,
            'isbot' => true,
            'copytitle' => get_string('aufgabenbot_copy', 'local_ai_task_guide'),
        ];
        $html = $PAGE->get_renderer('core')->render_from_template('local_ai_task_guide/aufgabenbot_message', $context);

        $this->assertStringContainsString('aufgabenbot-message', $html);
        $this->assertStringNotContainsString('aufgabenbot-launcher', $html);
        $this->assertStringNotContainsString('aufgabenbot-header', $html);
        $this->assertStringNotContainsString('modal', $html);
    }

    /**
     * An empty Aufgabenchat reloads with an empty message list but keeps its
     * Opener hint and the input form ready for the first message (issue #102).
     */
    public function test_empty_aufgabenchat_stays_ready_for_its_opener(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $profile = new aufgabenprofil(0, (object) [
            'cmid' => $cmid,
            'prompt' => 'Hilf bei Bruchrechnen.',
            'opener' => 'Frag mich, wenn du nicht weiterkommst!',
        ]);
        $widget = new aufgabenbot_widget($cmid, $profile);
        $renderer = $PAGE->get_renderer('core');
        $data = $widget->export_for_template($renderer);
        $html = $renderer->render_from_template('local_ai_task_guide/aufgabenbot', $data);

        $this->assertCount(0, $data->messages);
        $this->assertStringContainsString('data-region="aufgabenbot-messages"', $html);
        $this->assertStringContainsString('Frag mich, wenn du nicht weiterkommst!', $html);
        $this->assertStringContainsString('data-region="aufgabenbot-form"', $html);
        $this->assertStringNotContainsString('aufgabenbot-message-text', $html);
    }

    /**
     * The AMD chat surface renders arriving messages through the same local message
     * projection template and never imports, requires or calls block_ai_chat.
     */
    public function test_amd_chat_surface_uses_the_local_projection_without_block_ai_chat_runtime(): void {
        global $CFG;

        $src = file_get_contents($CFG->dirroot . '/local/ai_task_guide/amd/src/components/message.js');
        $this->assertStringContainsString('local_ai_task_guide/aufgabenbot_message', $src);
        $this->assertDoesNotMatchRegularExpression('/block_ai_chat[\/_]/', $src);

        foreach (glob($CFG->dirroot . '/local/ai_task_guide/amd/build/*.min.js') as $file) {
            $this->assertStringNotContainsString('block_ai_chat', file_get_contents($file), 'Reference in ' . $file);
        }
    }

    /**
     * No plugin class imports or instantiates block_ai_chat — the Aufgabenbot keeps
     * its own store, endpoints and domain rules (issue #102).
     */
    public function test_php_classes_have_no_block_ai_chat_runtime_dependency(): void {
        global $CFG;

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($CFG->dirroot . '/local/ai_task_guide/classes')
        );
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $contents = file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression(
                '/^\s*(use\s+block_ai_chat|.*new\s+\\\\?block_ai_chat)/m',
                $contents,
                'Runtime block_ai_chat reference in ' . $file->getPathname()
            );
        }
    }

    /**
     * The local message projection carries the required GPL provenance for its
     * block_ai_chat 3.3-informed source (issue #102).
     */
    public function test_message_projection_carries_gpl_provenance_for_block_ai_chat_33(): void {
        global $CFG;

        $template = file_get_contents($CFG->dirroot . '/local/ai_task_guide/templates/aufgabenbot_message.mustache');

        $this->assertStringContainsString('block_ai_chat', $template);
        $this->assertStringContainsString('3.3', $template);
        $this->assertStringContainsString('ISB Bayern', $template);
        $this->assertMatchesRegularExpression('/GNU (General Public License|GPL)/', $template);
    }

    /**
     * The message projection renders a student attachment as an `<img>` with the
     * stored data URI, and the copy action is present alongside it (issue #104:
     * attachments render correctly through the single projection).
     */
    public function test_message_projection_renders_student_attachment_with_copy_action(): void {
        global $PAGE;

        $datauri = 'data:image/png;base64,iVBORw0KGgo=';
        $context = (object) [
            'id' => 7,
            'sender' => 'student',
            'message' => 'Hier mein Foto.',
            'attachment' => $datauri,
            'hasattachment' => true,
            'isstudent' => true,
            'isbot' => false,
            'copytitle' => get_string('aufgabenbot_copy', 'local_ai_task_guide'),
        ];
        $html = $PAGE->get_renderer('core')->render_from_template('local_ai_task_guide/aufgabenbot_message', $context);

        $this->assertStringContainsString('aufgabenbot-message-attachment', $html);
        $this->assertStringContainsString('src="' . $datauri . '"', $html);
        $this->assertStringContainsString('data-action="copytoclipboard"', $html);
        $this->assertStringContainsString('Hier mein Foto.', $html);
    }

    /**
     * A message without an attachment does not render the `<img>` element — the
     * projection only shows the attachment region when hasattachment is true
     * (issue #104: no spurious attachment markup).
     */
    public function test_message_projection_omits_attachment_img_when_no_attachment(): void {
        global $PAGE;

        $context = (object) [
            'id' => 8,
            'sender' => 'bot',
            'message' => '<p>Kein Anhang hier.</p>',
            'attachment' => '',
            'hasattachment' => false,
            'isstudent' => false,
            'isbot' => true,
            'copytitle' => get_string('aufgabenbot_copy', 'local_ai_task_guide'),
        ];
        $html = $PAGE->get_renderer('core')->render_from_template('local_ai_task_guide/aufgabenbot_message', $context);

        $this->assertStringNotContainsString('aufgabenbot-message-attachment', $html);
        $this->assertStringContainsString('Kein Anhang hier.', $html);
    }

    /**
     * A PDF attachment (rendered to an image client-side) is stored with
     * attachmenttype 'pdf' and renders through the same projection as an image
     * attachment — the projection does not distinguish between the two kinds
     * (issue #104: PDF-as-image renders correctly after reload).
     */
    public function test_message_projection_renders_pdf_as_image_attachment(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);

        $conversation = new conversation(0, (object) ['cmid' => $cmid, 'userid' => $student->id]);
        $conversation->create();
        $pdfmessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Mein PDF.',
            'attachmenttype' => message::ATTACHMENTTYPE_PDF,
        ]);
        $pdfmessage->create();
        anhangablage::store(
            'data:image/jpeg;base64,/9j/4AAQSkZJRg==',
            context_module::instance($cmid),
            (int) $pdfmessage->get('id')
        );

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei der Aufgabe.']);
        $widget = new aufgabenbot_widget($cmid, $profile);
        $renderer = $PAGE->get_renderer('core');
        $data = $widget->export_for_template($renderer);

        $this->assertTrue($data->messages[0]->hasattachment);
        $html = $renderer->render_from_template('local_ai_task_guide/aufgabenbot', $data);
        $this->assertStringContainsString('src="data:image/jpeg;base64,/9j/4AAQSkZJRg=="', $html);
        $this->assertStringContainsString('aufgabenbot-message-attachment', $html);
    }
}
