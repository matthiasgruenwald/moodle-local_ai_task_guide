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
 * local_ai_task_guide/aufgabenbot_message — for reloaded (start-state) and live
 * messages alike, both rendered client-side by the message component (issue
 * #151). Launcher, header and Aufgabenprofil identity stay in the owning widget
 * template; the projection carries the GPL provenance for its block_ai_chat
 * 3.3-informed source and the plugin has no runtime import or call to
 * block_ai_chat.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide\output;

use context_module;
use local_ai_task_guide\aufgabenprofil;
use local_ai_task_guide\conversation;
use local_ai_task_guide\external\get_initial_state;
use local_ai_task_guide\local\anhangablage;
use local_ai_task_guide\message;

/**
 * Tests for the Aufgabenchat message projection and UI seam boundaries.
 *
 * Since issue #151 the widget renders static chrome only; the messages come from
 * the start-state webservice and are rendered client-side through the single
 * projection template local_ai_task_guide/aufgabenbot_message.
 *
 * @covers \local_ai_task_guide\external\get_initial_state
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
     * Activate an Aufgabenprofil for the given activity and enrol/log in a fresh
     * student, so the start-state webservice gate passes (issue #151).
     *
     * @param int $cmid The course module id.
     * @param int $courseid The course id.
     * @return \stdClass the student user.
     */
    private function activate_profile_and_login_student(int $cmid, int $courseid): \stdClass {
        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $profile->create();
        $profile->activate();

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $courseid, 'student');
        $this->setUser($student);

        return $student;
    }

    /**
     * Build the message projection context exactly the way the AMD message
     * component derives it from a start-state message (issue #151).
     *
     * @param array $message A start-state message ({@see message::export()}).
     * @return object The projection template context.
     */
    private function projection_context_from_start_state(array $message): object {
        return (object) [
            'id' => $message['id'],
            'sender' => $message['sender'],
            'message' => $message['message'],
            'attachment' => $message['attachment'],
            'hasattachment' => $message['attachment'] !== '',
            'isstudent' => $message['sender'] === message::SENDER_STUDENT,
            'isbot' => $message['sender'] === message::SENDER_BOT,
            'copytitle' => get_string('aufgabenbot_copy', 'local_ai_task_guide'),
        ];
    }

    /**
     * The messages the start-state webservice delivers render through the single
     * projection template (issue #102/#151): reload and live display share one
     * visual projection, fed by the start state.
     */
    public function test_start_state_messages_render_through_the_single_message_projection(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->activate_profile_and_login_student($cmid, (int) $course->id);
        $this->create_conversation_with_messages($cmid, (int) $student->id);

        $state = get_initial_state::execute($cmid);
        $this->assertCount(2, $state['messages']);

        $renderer = $PAGE->get_renderer('core');
        foreach ($state['messages'] as $message) {
            $html = $renderer->render_from_template(
                'local_ai_task_guide/aufgabenbot_message',
                $this->projection_context_from_start_state($message)
            );
            $this->assertStringContainsString('aufgabenbot-message', $html);
            $this->assertStringContainsString($message['sender'] === message::SENDER_STUDENT ? 'student' : 'bot', $html);
        }
        // The student message text and the stored attachment are visible through the projection.
        $studenthtml = $renderer->render_from_template(
            'local_ai_task_guide/aufgabenbot_message',
            $this->projection_context_from_start_state($state['messages'][0])
        );
        $this->assertStringContainsString('Wie loese ich 2x + 3 = 7?', $studenthtml);
        $this->assertStringContainsString('src="data:image/png;base64,iVBORw0KGgo="', $studenthtml);
    }

    /**
     * The start-state messages carry everything the live (AMD) projection needs,
     * so live messages and reloaded messages share one template context shape.
     */
    public function test_start_state_messages_carry_the_live_projection_context(): void {
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->activate_profile_and_login_student($cmid, (int) $course->id);
        $this->create_conversation_with_messages($cmid, (int) $student->id);

        $state = get_initial_state::execute($cmid);

        foreach ($state['messages'] as $message) {
            foreach (['id', 'sender', 'message', 'attachment'] as $key) {
                $this->assertArrayHasKey($key, $message, "Missing projection field: {$key}");
            }
        }
        $this->assertSame(message::SENDER_STUDENT, $state['messages'][0]['sender']);
        $this->assertNotSame('', $state['messages'][0]['attachment']);
        $this->assertSame(message::SENDER_BOT, $state['messages'][1]['sender']);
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
     * An empty Aufgabenchat renders the message region empty but keeps its Opener
     * hint and the input form ready for the first message (issue #102). The widget
     * exports no messages; the start state fills the region client-side (issue #151).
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

        $this->assertFalse(isset($data->messages));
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
     * (issue #104: PDF-as-image renders correctly after reload). The attachment
     * is resolved by the start-state export (issue #151).
     */
    public function test_message_projection_renders_pdf_as_image_attachment(): void {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cmid = (int) $page->cmid;
        $student = $this->activate_profile_and_login_student($cmid, (int) $course->id);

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

        $state = get_initial_state::execute($cmid);
        $context = $this->projection_context_from_start_state($state['messages'][0]);
        $this->assertTrue($context->hasattachment);

        $html = $PAGE->get_renderer('core')->render_from_template('local_ai_task_guide/aufgabenbot_message', $context);
        $this->assertStringContainsString('src="data:image/jpeg;base64,/9j/4AAQSkZJRg=="', $html);
        $this->assertStringContainsString('aufgabenbot-message-attachment', $html);
    }
}
