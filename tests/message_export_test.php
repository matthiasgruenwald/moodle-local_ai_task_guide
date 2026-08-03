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
 * Unit tests for the canonical Aufgabenchat message export (issue #142, spec #138 Slice C).
 *
 * Exactly one place defines how a message of the Aufgabenchats looks for the
 * outside world: the return structure for the webservices plus the conversion
 * (bot text through the existing display formatting, attachment through the
 * existing Anhangablage resolution). Send webservice, start-state webservice
 * and the Aufgabenbot widget consume this single exporter.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ai_task_guide;

use context_module;
use core_external\external_single_structure;
use local_ai_task_guide\external\get_initial_state;
use local_ai_task_guide\external\send_message;
use local_ai_task_guide\local\anhangablage;
use local_ai_task_guide\output\aufgabenbot_widget;

/**
 * Tests for the canonical message exporter on {@see message} and its three consumers.
 *
 * @covers \local_ai_task_guide\message
 */
final class message_export_test extends \advanced_testcase {
    /**
     * Set up before every test.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create a course with a visible page activity, returning the cmid.
     *
     * @return int The course module id.
     */
    private function create_activity(): int {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);

        return (int) $page->cmid;
    }

    /**
     * Create a conversation for the given activity and user.
     *
     * @param int $cmid The course module id.
     * @param int $userid The owning user id.
     * @return conversation The created conversation.
     */
    private function create_conversation(int $cmid, int $userid): conversation {
        $conversation = new conversation(0, (object) ['cmid' => $cmid, 'userid' => $userid]);
        $conversation->create();

        return $conversation;
    }

    /**
     * A minimal valid PNG image data URI, usable as a stand-in attachment payload.
     *
     * @return string
     */
    private function image_data_uri(): string {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgAAIAAAUAAen63NgAAAAASUVORK5CYII=';
    }

    /**
     * The export of a student message carries the canonical external shape:
     * raw text, the Anhangablage-resolved attachment data URI and type (issue #142).
     */
    public function test_export_returns_the_canonical_shape_for_a_student_message(): void {
        $cmid = $this->create_activity();
        $conversation = $this->create_conversation($cmid, 2);
        $datauri = $this->image_data_uri();
        $studentmessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Hier mein Bild.',
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);
        $studentmessage->create();
        anhangablage::store($datauri, context_module::instance($cmid), (int) $studentmessage->get('id'));

        $external = $studentmessage->export();

        $this->assertSame(
            ['id', 'sender', 'message', 'attachment', 'attachmenttype', 'timecreated'],
            array_keys($external)
        );
        $this->assertSame((int) $studentmessage->get('id'), $external['id']);
        $this->assertSame('student', $external['sender']);
        $this->assertSame('Hier mein Bild.', $external['message']);
        $this->assertSame($datauri, $external['attachment']);
        $this->assertSame(message::ATTACHMENTTYPE_IMAGE, $external['attachmenttype']);
        $this->assertSame((int) $studentmessage->get('timecreated'), $external['timecreated']);
    }

    /**
     * Bot text is exported through the existing display formatting when a context
     * is given — the same formatting path the live projection and reload use.
     */
    public function test_export_formats_bot_text_through_the_display_formatting(): void {
        $cmid = $this->create_activity();
        $conversation = $this->create_conversation($cmid, 2);
        $botmessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_BOT,
            'message' => 'Formel \\( f(x) = ax^2 + bx + c \\)',
        ]);
        $botmessage->create();

        $external = $botmessage->export(context_module::instance($cmid));

        // Since the block_ai_chat-aligned MathJax pattern (issue #90 follow-up) the
        // filter_mathjaxloader_equation class lives on the message projection template,
        // not in the formatted message — the formula itself must survive formatting.
        $this->assertStringContainsString('\\( f(x) = ax^2 + bx + c \\)', $external['message']);
        $this->assertStringContainsString('<p>', $external['message']);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Student messages are user input and stay raw text even when a context is
     * given — only bot text goes through the display formatting (XSS protection).
     */
    public function test_export_keeps_student_text_raw_even_with_context(): void {
        $cmid = $this->create_activity();
        $conversation = $this->create_conversation($cmid, 2);
        $studentmessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => '<b>Hallo</b>',
        ]);
        $studentmessage->create();

        $external = $studentmessage->export(context_module::instance($cmid));

        $this->assertSame('<b>Hallo</b>', $external['message']);
    }

    /**
     * A bot message without an attachment exports empty attachment fields — the
     * live projection must not show a spurious attachment region for bot replies.
     */
    public function test_export_reports_empty_attachment_fields_for_a_bot_message(): void {
        $cmid = $this->create_activity();
        $conversation = $this->create_conversation($cmid, 2);
        $botmessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_BOT,
            'message' => '<p>Antwort ohne Anhang.</p>',
        ]);
        $botmessage->create();

        $external = $botmessage->export(context_module::instance($cmid));

        $this->assertSame('', $external['attachment']);
        $this->assertSame('', $external['attachmenttype']);
        $this->assertSame('bot', $external['sender']);
    }

    /**
     * The export structure describes exactly the canonical message shape and is
     * the single structure definition the webservices reference (issue #142).
     */
    public function test_export_structure_describes_the_canonical_message_shape(): void {
        $structure = message::export_structure();

        $this->assertInstanceOf(external_single_structure::class, $structure);
        $this->assertSame(
            ['id', 'sender', 'message', 'attachment', 'attachmenttype', 'timecreated'],
            array_keys($structure->keys)
        );
        $this->assertSame(PARAM_INT, $structure->keys['id']->type);
        $this->assertSame(PARAM_ALPHA, $structure->keys['sender']->type);
        $this->assertSame(PARAM_RAW, $structure->keys['message']->type);
        $this->assertSame(PARAM_RAW, $structure->keys['attachment']->type);
        $this->assertSame(PARAM_ALPHA, $structure->keys['attachmenttype']->type);
        $this->assertSame(PARAM_INT, $structure->keys['timecreated']->type);
    }

    /**
     * Send webservice and start-state webservice consume the single exporter:
     * their return definitions reference the canonical structure, and neither
     * declares its own message structure or conversion anymore (issue #142 —
     * the previously byte-identical duplicates exist only once now).
     */
    public function test_the_webservices_consume_the_single_exporter(): void {
        $canonical = array_keys(message::export_structure()->keys);

        $sendreturns = send_message::execute_returns();
        $this->assertSame($canonical, array_keys($sendreturns->keys['studentmessage']->keys));
        $this->assertSame($canonical, array_keys($sendreturns->keys['botmessage']->keys));

        $initialstatereturns = get_initial_state::execute_returns();
        $this->assertSame($canonical, array_keys($initialstatereturns->keys['messages']->content->keys));

        // The duplicated structure and conversion definitions are gone from the
        // webservices — the message persistent is the only place that defines them.
        foreach ([send_message::class, get_initial_state::class] as $class) {
            $reflection = new \ReflectionClass($class);
            $this->assertFalse($reflection->hasMethod('message_structure'), "{$class} redeclares the message structure");
            $this->assertFalse($reflection->hasMethod('message_to_external'), "{$class} redeclares the conversion");
        }
        $this->assertTrue((new \ReflectionClass(message::class))->hasMethod('export'));
        $this->assertTrue((new \ReflectionClass(message::class))->hasMethod('export_structure'));
    }

    /**
     * The Aufgabenbot widget consumes the shared exporter conversion while keeping
     * its own template data shape at its boundary: the shared fields (id, sender,
     * message, attachment) are byte-identical to the exporter output, and the
     * widget-only projection flags are derived from them (issue #142).
     */
    public function test_the_widget_consumes_the_exporter_and_keeps_its_template_shape(): void {
        global $PAGE;

        $cmid = $this->create_activity();
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);
        $conversation = $this->create_conversation($cmid, (int) $student->id);

        $studentmessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_STUDENT,
            'message' => 'Wie loese ich 2x + 3 = 7?',
            'attachmenttype' => message::ATTACHMENTTYPE_IMAGE,
        ]);
        $studentmessage->create();
        anhangablage::store($this->image_data_uri(), context_module::instance($cmid), (int) $studentmessage->get('id'));
        $botmessage = new message(0, (object) [
            'conversationid' => $conversation->get('id'),
            'sender' => message::SENDER_BOT,
            'message' => 'Das ist **wichtig**.',
        ]);
        $botmessage->create();

        $profile = new aufgabenprofil(0, (object) ['cmid' => $cmid, 'prompt' => 'Hilf bei Bruchrechnen.']);
        $widget = new aufgabenbot_widget($cmid, $profile);
        $data = $widget->export_for_template($PAGE->get_renderer('core'));

        $context = context_module::instance($cmid);
        foreach ([$studentmessage, $botmessage] as $index => $message) {
            $exported = $message->export($context);
            $templatedata = $data->messages[$index];

            $this->assertSame($exported['id'], $templatedata->id);
            $this->assertSame($exported['sender'], $templatedata->sender);
            $this->assertSame($exported['message'], $templatedata->message);
            $this->assertSame($exported['attachment'], $templatedata->attachment);

            // The widget's own template shape at its boundary, derived from the export.
            $this->assertSame($exported['attachment'] !== '', $templatedata->hasattachment);
            $this->assertSame($exported['sender'] === message::SENDER_STUDENT, $templatedata->isstudent);
            $this->assertSame($exported['sender'] === message::SENDER_BOT, $templatedata->isbot);
        }
    }
}
